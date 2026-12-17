<?php

declare(strict_types=1);

namespace Omniship\Surat\Message;

use Omniship\Common\Message\AbstractSoapRequest;
use Omniship\Common\Message\ResponseInterface;

/**
 * Tracks by the OzelKargoTakipNo given at creation.
 *
 * WebSiparisKodu and the delivery summary are open to every account; the
 * KargoTakipHareket* methods, which carry the full history, answer "Bu metodu
 * kullanma yetkiniz bulunmamaktadır." unless Sürat grants them.
 */
class GetTrackingStatusRequest extends AbstractSoapRequest
{
    private const LAST_MOVEMENT_METHOD = 'WebSiparisKodundanKargoTeslimatBilgisi';

    protected function getSoapMethod(): string
    {
        return 'WebSiparisKodu';
    }

    /**
     * @return array<string, mixed>
     */
    public function getData(): array
    {
        $this->validate('cariKodu', 'webSifre', 'trackingNumber');

        return [
            'GonderenCariKodu' => $this->getParameter('cariKodu'),
            'WebSiparisKodu' => $this->getTrackingNumber(),
            'Sifre' => $this->getParameter('webSifre'),
        ];
    }

    /**
     * The parcel's row has its number and status but not when or where it last
     * moved. A second call fills that in; the answer stands without it.
     *
     * @param array<string, mixed> $data
     */
    public function sendData(array $data): ResponseInterface
    {
        $response = parent::sendData($data);

        if (!$response->isSuccessful()) {
            return $response;
        }

        try {
            $lastMovement = $this->soapClient->__soapCall(self::LAST_MOVEMENT_METHOD, [[
                'gonderenCariKodu' => $data['GonderenCariKodu'],
                'satisKodu' => $data['WebSiparisKodu'],
                'Sifre' => $data['Sifre'],
            ]]);
        } catch (\SoapFault) {
            return $response;
        }

        return $this->response = new GetTrackingStatusResponse($this, $response->getData(), $lastMovement);
    }

    protected function createResponse(mixed $data): ResponseInterface
    {
        return $this->response = new GetTrackingStatusResponse($this, $data);
    }
}
