<?php

declare(strict_types=1);

use Omniship\Common\Enum\ShipmentStatus;
use Omniship\Common\Exception\InvalidRequestException;
use Omniship\Surat\Message\GetTrackingStatusRequest;

use function Omniship\Surat\Tests\createMockSoapClient;
use function Omniship\Surat\Tests\lastMovementAnswer;
use function Omniship\Surat\Tests\parcelAnswer;
use function Omniship\Surat\Tests\soapClientAnswering;
use function Omniship\Surat\Tests\trackingAnswer;

function trackingRequest(\SoapClient $client, array $parameters = []): GetTrackingStatusRequest
{
    $request = new GetTrackingStatusRequest($client);
    $request->initialize($parameters + ['cariKodu' => 'TESTCARI', 'webSifre' => 'TESTWEBPASS', 'trackingNumber' => 'TRACK-001']);

    return $request;
}

it('asks by our code with the tracking password', function () {
    expect(trackingRequest(createMockSoapClient())->getData())->toBe([
        'GonderenCariKodu' => 'TESTCARI',
        'WebSiparisKodu' => 'TRACK-001',
        'Sifre' => 'TESTWEBPASS',
    ]);
});

it('throws when the tracking password is missing', function () {
    $request = new GetTrackingStatusRequest(createMockSoapClient());
    $request->initialize(['cariKodu' => 'TESTCARI', 'trackingNumber' => 'TRACK-001']);

    $request->getData();
})->throws(InvalidRequestException::class);

it('adds when and where the parcel last moved', function () {
    $client = soapClientAnswering(['WebSiparisKodu' => parcelAnswer(), 'WebSiparisKodundanKargoTeslimatBilgisi' => lastMovementAnswer()]);

    $events = trackingRequest($client)->send()->getTrackingInfo()->events;

    expect($client->calls[1])->toBe(['WebSiparisKodundanKargoTeslimatBilgisi', ['gonderenCariKodu' => 'TESTCARI', 'satisKodu' => 'TRACK-001', 'Sifre' => 'TESTWEBPASS']])
        ->and($events[1]->occurredAt->format('Y-m-d H:i:s'))->toBe('2026-12-11 21:08:03')
        ->and($events[1]->location)->toBe('MERZİFON AKTARMA');
});

it('keeps the answer when the last movement cannot be read', function () {
    $response = trackingRequest(soapClientAnswering([
        'WebSiparisKodu' => parcelAnswer(),
        'WebSiparisKodundanKargoTeslimatBilgisi' => new \SoapFault('Server', 'down'),
    ]))->send();

    expect($response->isSuccessful())->toBeTrue()
        ->and($response->getTrackingInfo()->status)->toBe(ShipmentStatus::IN_TRANSIT);
});

it('does not ask further about a parcel Sürat does not have', function () {
    $client = soapClientAnswering(['WebSiparisKodu' => trackingAnswer(['Mesaj' => 'Veri aktarımı sağlanmış olup kargo kabul bekleniyor.'])]);

    expect(trackingRequest($client)->send()->isSuccessful())->toBeFalse()
        ->and($client->calls)->toHaveCount(1);
});
