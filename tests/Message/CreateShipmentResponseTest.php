<?php

declare(strict_types=1);

use Omniship\Surat\Message\CreateShipmentResponse;

use function Omniship\Surat\Tests\createMockRequest;

it('parses successful response', function () {
    $response = new CreateShipmentResponse(createMockRequest(), (object) [
        'GonderiyiKargoyaGonderYeniSiparisBarkodOlusturResult' => (object) [
            'isError' => false,
            'Message' => 'Islem basarili',
            'Barcode' => '12345678901234',
        ],
    ]);

    expect($response->isSuccessful())->toBeTrue()
        ->and($response->getBarcode())->toBe('12345678901234')
        ->and($response->getMessage())->toBe('Islem basarili')
        ->and($response->getLabel())->toBeNull()
        ->and($response->getTotalCharge())->toBeNull()
        ->and($response->getCurrency())->toBeNull();
});

it('parses flat successful response', function () {
    $response = new CreateShipmentResponse(createMockRequest(), (object) [
        'isError' => false,
        'Message' => 'Basarili',
        'Barcode' => '98765432109876',
    ]);

    expect($response->isSuccessful())->toBeTrue()
        ->and($response->getBarcode())->toBe('98765432109876')
        ->and($response->getMessage())->toBe('Basarili');
});

it('parses error response', function () {
    $response = new CreateShipmentResponse(createMockRequest(), (object) [
        'GonderiyiKargoyaGonderYeniSiparisBarkodOlusturResult' => (object) [
            'isError' => true,
            'Message' => 'Alici adresi bos olamaz',
            'Barcode' => '',
        ],
    ]);

    expect($response->isSuccessful())->toBeFalse()
        ->and($response->getMessage())->toBe('Alici adresi bos olamaz')
        ->and($response->getBarcode())->toBeNull();
});

it('returns null barcode when empty', function () {
    $response = new CreateShipmentResponse(createMockRequest(), (object) [
        'isError' => false,
        'Message' => 'OK',
        'Barcode' => '',
    ]);

    expect($response->getBarcode())->toBeNull();
});

it('returns shipment id as null (Surat does not return a separate shipment ID)', function () {
    $response = new CreateShipmentResponse(createMockRequest(), (object) [
        'isError' => false,
        'Message' => 'OK',
        'Barcode' => '12345678901234',
    ]);

    expect($response->getShipmentId())->toBeNull();
});

it('returns raw data', function () {
    $data = (object) [
        'isError' => false,
        'Message' => 'OK',
        'Barcode' => '12345678901234',
    ];
    $response = new CreateShipmentResponse(createMockRequest(), $data);

    expect($response->getData())->toBe($data);
});

it('handles tracking number from request', function () {
    $request = createMockRequest();
    $request->initialize(['trackingNumber' => 'CUSTOM-TRACK']);

    $response = new CreateShipmentResponse($request, (object) [
        'isError' => false,
        'Message' => 'OK',
        'Barcode' => '12345678901234',
    ]);

    expect($response->getTrackingNumber())->toBe('CUSTOM-TRACK');
});

it('explains a bare error code with the text Sürat puts in Barcode', function () {
    $response = new CreateShipmentResponse(createMockRequest(), (object) [
        'GonderiyiKargoyaGonderYeniSiparisBarkodOlusturResult' => (object) [
            'isError' => true,
            'Message' => '050',
            'Barcode' => 'Tanımlı Barkod Yetkisi Bulunamadı',
        ],
    ]);

    expect($response->isSuccessful())->toBeFalse()
        ->and($response->getMessage())->toBe('Tanımlı Barkod Yetkisi Bulunamadı (050)')
        ->and($response->getCode())->toBe('050')
        ->and($response->getBarcode())->toBeNull();
});

it('reads the barcode out of a thermal label and hands the label over as EPL', function () {
    $label = "I8,A,001\n\nq831\nN\n\nA380,715,2,4,1,1,N,,\"T.NO:\"\nA300,715,2,1,2,2,N,\"22417678179116\"\n"
        . "b590,19,D,h9,\"01300777090-S102-4983\"\nB727,610,2,1,5,15,145,N,\"01300777090\"\nP1";

    $request = createMockRequest();
    $request->setTrackingNumber('fe953eabc006');

    $response = new CreateShipmentResponse($request, (object) [
        'GonderiyiKargoyaGonderYeniSiparisBarkodOlusturResult' => (object) [
            'isError' => false,
            'Message' => '015',
            'Barcode' => $label,
        ],
    ]);

    expect($response->isSuccessful())->toBeTrue()
        ->and($response->getBarcode())->toBe('01300777090')
        ->and($response->getTrackingNumber())->toBe('fe953eabc006')
        ->and($response->getLabel()?->format)->toBe(\Omniship\Common\Enum\LabelFormat::EPL)
        ->and($response->getLabel()?->content)->toBe($label)
        ->and($response->getLabel()?->barcode)->toBe('01300777090');
});
