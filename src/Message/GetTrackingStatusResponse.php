<?php

declare(strict_types=1);

namespace Omniship\Surat\Message;

use Omniship\Common\Enum\ShipmentStatus;
use Omniship\Common\Message\AbstractResponse;
use Omniship\Common\Message\RequestInterface;
use Omniship\Common\Message\TrackingResponse;
use Omniship\Common\TrackingEvent;
use Omniship\Common\TrackingInfo;

/**
 * WebSiparisKodu's answer: a DataSet holding the parcel's row, or a row with
 * only a "Mesaj" when there is no parcel.
 */
class GetTrackingStatusResponse extends AbstractResponse implements TrackingResponse
{
    /**
     * "Durum" values seen on real parcels. Matched whole: "Teslimat Hazırlık"
     * and "Teslim Edilmedi" must never read as delivered.
     *
     * @var array<string, ShipmentStatus>
     */
    private const STATUS_MAP = [
        'Aktarma Merkezinde' => ShipmentStatus::IN_TRANSIT,
        'Alici Subede' => ShipmentStatus::IN_TRANSIT,
        'Teslim Edildi' => ShipmentStatus::DELIVERED,
    ];

    /** Sürat writes these without Turkish letters. */
    private const DESCRIPTIONS = [
        'Alici Subede' => 'Alıcı Şubede',
    ];

    /** @var array<string, string>|null */
    private ?array $row = null;

    public function __construct(
        RequestInterface $request,
        mixed $data,
        private readonly mixed $lastMovement = null,
    ) {
        parent::__construct($request, $data);
    }

    public function isSuccessful(): bool
    {
        return $this->value('TakipNo') !== '';
    }

    /**
     * A booking the branch has not accepted yet is no error: no message, as
     * for the other carriers' "not found". An unknown code and a wrong
     * password get the same "Kayıt bulunamadı.", and since a booking is always
     * known, that nearly always means the password.
     */
    public function getMessage(): ?string
    {
        $message = $this->value('Mesaj');

        if ($message === '' || str_contains($message, 'kargo kabul bekleniyor')) {
            return null;
        }

        if (str_contains($message, 'Kayıt bulunamadı')) {
            return 'Kayıt bulunamadı. Web servis şifrenizi kontrol ediniz.';
        }

        return $message;
    }

    public function getCode(): ?string
    {
        return null;
    }

    /**
     * Sürat's own number, the one its site and branches know.
     */
    public function getCarrierTrackingCode(): ?string
    {
        return $this->value('TakipNo') ?: null;
    }

    public function getTrackingInfo(): TrackingInfo
    {
        $request = $this->getRequest();
        $trackingNumber = method_exists($request, 'getTrackingNumber') ? (string) $request->getTrackingNumber() : '';

        if (!$this->isSuccessful()) {
            return new TrackingInfo(trackingNumber: $trackingNumber, status: ShipmentStatus::UNKNOWN, carrier: 'Sürat Kargo');
        }

        $events = [];
        $acceptedAt = self::date($this->value('FaturaTarihi'));

        if ($acceptedAt !== null) {
            $events[] = new TrackingEvent(
                status: ShipmentStatus::PICKED_UP,
                description: 'Kargo Kabul',
                occurredAt: $acceptedAt,
                location: $this->value('GonderenSube') ?: null,
            );
        }

        $status = $this->status();
        $movedAt = $this->movedAt($status) ?? $acceptedAt;

        if ($movedAt !== null && $this->value('Durum') !== '') {
            $events[] = new TrackingEvent(
                status: $status,
                description: self::DESCRIPTIONS[$this->value('Durum')] ?? $this->value('Durum'),
                occurredAt: $movedAt,
                location: $this->lastMovementValue('SonBulunduguYer') ?: null,
            );
        }

        return new TrackingInfo(
            trackingNumber: $trackingNumber,
            status: $status,
            events: $events,
            carrier: 'Sürat Kargo',
            signedBy: $status === ShipmentStatus::DELIVERED ? ($this->value('TeslimAlan') ?: null) : null,
        );
    }

    /**
     * No returned parcel has been seen yet, so one marked as a return is left
     * unknown: "Teslim Edildi" may then mean delivered back to the sender.
     */
    private function status(): ShipmentStatus
    {
        if (!in_array($this->value('IadeDurum'), ['', 'Hayır'], true)) {
            return ShipmentStatus::UNKNOWN;
        }

        return self::STATUS_MAP[$this->value('Durum')] ?? ShipmentStatus::UNKNOWN;
    }

    /**
     * The delivery date has no time. It takes the last movement's when that is
     * the same day, else the end of the day, so that it never sorts before an
     * earlier scan of that day.
     */
    private function movedAt(ShipmentStatus $status): ?\DateTimeImmutable
    {
        $lastMovement = self::date($this->lastMovementValue('SonHareketTarihi'));

        if ($status !== ShipmentStatus::DELIVERED) {
            return $lastMovement;
        }

        $deliveredOn = self::date($this->value('TeslimTarihi'));

        if ($deliveredOn === null || $deliveredOn->format('Y-m-d') === $lastMovement?->format('Y-m-d')) {
            return $lastMovement;
        }

        return $deliveredOn->setTime(23, 59);
    }

    private function lastMovementValue(string $key): string
    {
        $details = $this->lastMovement->WebSiparisKodundanKargoTeslimatBilgisiResult->TeslimatBilgisi ?? null;
        $value = $details->{$key} ?? null;

        return is_scalar($value) ? trim((string) $value) : '';
    }

    private function value(string $key): string
    {
        return $this->row()[$key] ?? '';
    }

    /**
     * @return array<string, string>
     */
    private function row(): array
    {
        if ($this->row !== null) {
            return $this->row;
        }

        $this->row = [];

        $xml = $this->data->WebSiparisKoduResult->any ?? null;
        $xml = is_array($xml) ? end($xml) : $xml;

        if (!is_string($xml) || $xml === '') {
            return $this->row;
        }

        $previous = libxml_use_internal_errors(true);
        $document = simplexml_load_string($xml, options: LIBXML_NONET);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        $rows = $document === false ? [] : $document->xpath('//*[local-name()="Table" or local-name()="Table1"]');

        foreach (($rows ?: [])[0] ?? [] as $name => $value) {
            $this->row[(string) $name] = trim((string) $value);
        }

        return $this->row;
    }

    /**
     * "11.12.2026" or ISO; .NET writes year 1 for a date it does not have.
     */
    private static function date(string $value): ?\DateTimeImmutable
    {
        if ($value === '') {
            return null;
        }

        try {
            $date = \DateTimeImmutable::createFromFormat('!d.m.Y', $value) ?: new \DateTimeImmutable($value);
        } catch (\Exception) {
            return null;
        }

        return (int) $date->format('Y') > 1 ? $date : null;
    }
}
