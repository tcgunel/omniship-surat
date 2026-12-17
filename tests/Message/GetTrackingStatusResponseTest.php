<?php

declare(strict_types=1);

use Omniship\Common\Enum\ShipmentStatus;
use Omniship\Surat\Message\GetTrackingStatusResponse;

use function Omniship\Surat\Tests\createMockRequest;
use function Omniship\Surat\Tests\lastMovementAnswer;
use function Omniship\Surat\Tests\parcelAnswer;
use function Omniship\Surat\Tests\trackingAnswer;

function trackingResponse(mixed $data, mixed $lastMovement = null): GetTrackingStatusResponse
{
    return new GetTrackingStatusResponse(createMockRequest(), $data, $lastMovement);
}

it('reads a parcel on its way', function () {
    $response = trackingResponse(parcelAnswer(), lastMovementAnswer());
    $info = $response->getTrackingInfo();

    expect($response->isSuccessful())->toBeTrue()
        ->and($response->getCarrierTrackingCode())->toBe('39268820624644')
        ->and($info->status)->toBe(ShipmentStatus::IN_TRANSIT)
        ->and($info->signedBy)->toBeNull()
        ->and(array_map(fn ($event) => [$event->status, $event->description, $event->occurredAt->format('Y-m-d H:i'), $event->location], $info->events))->toBe([
            [ShipmentStatus::PICKED_UP, 'Kargo Kabul', '2026-12-11 00:00', 'Merkez Şube'],
            [ShipmentStatus::IN_TRANSIT, 'Aktarma Merkezinde', '2026-12-11 21:08', 'MERZİFON AKTARMA'],
        ]);
});

it('never reads "Teslimat Hazırlık" as delivered', function (string $deliveryState) {
    $info = trackingResponse(parcelAnswer(['Durum' => 'Alici Subede', 'DurumSayi' => '4', 'TeslimatDurum' => $deliveryState]), lastMovementAnswer())->getTrackingInfo();

    expect($info->status)->toBe(ShipmentStatus::IN_TRANSIT)
        ->and($info->events[1]->description)->toBe('Alıcı Şubede');
})->with(['Teslimat Hazırlık', 'Tekrar Gidilecek']);

it('dates a delivery on its day', function (?object $lastMovement, string $expected) {
    $info = trackingResponse(parcelAnswer(['Durum' => 'Teslim Edildi', 'DurumSayi' => '6', 'TeslimatDurum' => 'Teslim Edildi', 'TeslimTarihi' => '14.12.2026', 'TeslimAlan' => 'Ayşe Yılmaz']), $lastMovement)->getTrackingInfo();

    expect($info->status)->toBe(ShipmentStatus::DELIVERED)
        ->and($info->signedBy)->toBe('Ayşe Yılmaz')
        ->and($info->events[1]->occurredAt->format('Y-m-d H:i'))->toBe($expected);
})->with([
    'with the last scan of that day' => [lastMovementAnswer('2026-12-14T15:20:00'), '2026-12-14 15:20'],
    'after an older scan'            => [lastMovementAnswer('2026-12-13T09:00:00'), '2026-12-14 23:59'],
    'without a scan'                 => [null, '2026-12-14 23:59'],
]);

it('does not call a parcel marked as a return delivered', function () {
    $info = trackingResponse(parcelAnswer(['Durum' => 'Teslim Edildi', 'IadeDurum' => 'İade']))->getTrackingInfo();

    expect($info->status)->toBe(ShipmentStatus::UNKNOWN);
});

it('keeps an unknown state readable', function () {
    $info = trackingResponse(parcelAnswer(['Durum' => 'Yeni Durum']), lastMovementAnswer('0001-01-01T00:00:00', ''))->getTrackingInfo();

    expect($info->status)->toBe(ShipmentStatus::UNKNOWN)
        ->and($info->events[1]->description)->toBe('Yeni Durum')
        ->and($info->events[1]->occurredAt->format('Y-m-d'))->toBe('2026-12-11');
});

it('treats a booking the branch has not accepted as not found, not an error', function () {
    $response = trackingResponse(trackingAnswer(['Mesaj' => 'Veri aktarımı sağlanmış olup kargo kabul bekleniyor.']));

    expect($response->isSuccessful())->toBeFalse()
        ->and($response->getMessage())->toBeNull()
        ->and($response->getCarrierTrackingCode())->toBeNull()
        ->and($response->getTrackingInfo()->events)->toBe([]);
});

it('points to the password when Sürat knows no such record', function () {
    expect(trackingResponse(trackingAnswer(['Mesaj' => 'Kayıt bulunamadı.']))->getMessage())->toContain('şifrenizi kontrol');
});

it('survives an empty or broken answer', function (mixed $data) {
    $response = trackingResponse($data);

    expect($response->isSuccessful())->toBeFalse()
        ->and($response->getTrackingInfo()->status)->toBe(ShipmentStatus::UNKNOWN);
})->with([
    'no result'  => [new \stdClass()],
    'broken xml' => [(object) ['WebSiparisKoduResult' => (object) ['any' => '<NewDataSet><Table>']]],
]);
