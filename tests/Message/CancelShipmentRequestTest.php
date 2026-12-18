<?php

declare(strict_types=1);

use Http\Mock\Client;
use Nyholm\Psr7\Factory\Psr17Factory;
use Nyholm\Psr7\Response;
use Omniship\Surat\Carrier;
use Omniship\Surat\Message\CancelShipmentRequest;
use Omniship\Surat\Message\CancelShipmentResponse;

function cancelRequest(Client $client, bool $testMode = false): CancelShipmentRequest
{
    $factory = new Psr17Factory();

    return (new CancelShipmentRequest($client, $factory, $factory))->initialize([
        'kullaniciAdi' => '1234567890',
        'sifre' => 'secret',
        'trackingNumber' => '0000725190',
        'testMode' => $testMode,
    ]);
}

it('posts GonderiSil with the login and the order code in the query string', function () {
    $client = new Client();
    $client->addResponse(new Response(200, [], '{"Message":"Gönderiniz başarı ile pasif edilmiştir.","IsError":false,"StatusCode":200}'));

    $response = cancelRequest($client)->send();

    $sent = $client->getLastRequest();
    expect($sent->getMethod())->toBe('POST')
        ->and((string) $sent->getUri())->toBe('https://api01.suratkargo.com.tr/api/GonderiSil?CariKodu=1234567890&Sifre=secret&WebSiparisKodu=0000725190')
        ->and($response)->toBeInstanceOf(CancelShipmentResponse::class)
        ->and($response->isSuccessful())->toBeTrue()
        ->and($response->isCancelled())->toBeTrue()
        ->and($response->getMessage())->toBe('Gönderiniz başarı ile pasif edilmiştir.');
});

it('uses the test address in test mode', function () {
    $client = new Client();
    $client->addResponse(new Response(200, [], '{"Message":"ok","IsError":false,"StatusCode":200}'));

    cancelRequest($client, testMode: true)->send();

    expect((string) $client->getLastRequest()->getUri())->toStartWith('https://api02.suratkargo.com.tr/api/GonderiSil?');
});

it('reports a refusal with Sürat\'s message', function (string $message) {
    $client = new Client();
    $client->addResponse(new Response(400, [], json_encode(['Message' => $message, 'IsError' => true, 'StatusCode' => 400])));

    $response = cancelRequest($client)->send();

    expect($response->isSuccessful())->toBeFalse()
        ->and($response->getMessage())->toBe($message)
        ->and($response->getCode())->toBe('400');
})->with([
    'Kayıt bulunamadı.',
    'Kullanıcı kodu veya şifreniz hatalı',
    'Bu gönderiyi silemezsiniz. Gönderi daha önce faturalandırılmıştır',
]);

it('turns a page that is not JSON into a failure', function () {
    $client = new Client();
    $client->addResponse(new Response(502, [], '<html>Bad gateway</html>'));

    $response = cancelRequest($client)->send();

    expect($response->isSuccessful())->toBeFalse()
        ->and($response->getMessage())->toBe('<html>Bad gateway</html>');
});

it('needs the login and the order code', function () {
    $factory = new Psr17Factory();

    (new CancelShipmentRequest(new Client(), $factory, $factory))->initialize(['kullaniciAdi' => 'u', 'sifre' => 'p'])->getData();
})->throws(\Omniship\Common\Exception\InvalidRequestException::class);

it('is built by the carrier with the client it was given', function () {
    $client = new Client();
    $client->addResponse(new Response(200, [], '{"Message":"ok","IsError":false,"StatusCode":200}'));

    $carrier = (new Carrier(\Omniship\Surat\Tests\createMockSoapClient()))->setHttpClient($client);
    $carrier->initialize(['kullaniciAdi' => 'u', 'sifre' => 'p']);

    $response = $carrier->cancelShipment(['trackingNumber' => 'X1'])->send();

    expect($response->isSuccessful())->toBeTrue()
        ->and((string) $client->getLastRequest()->getUri())->toContain('WebSiparisKodu=X1');
});
