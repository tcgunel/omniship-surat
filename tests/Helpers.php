<?php

declare(strict_types=1);

namespace Omniship\Surat\Tests;

use Omniship\Common\Message\AbstractRequest;
use Omniship\Common\Message\ResponseInterface;

function createMockSoapClient(): \SoapClient
{
    return new class (null, [
        'uri' => 'http://tempuri.org/',
        'location' => 'http://localhost',
    ]) extends \SoapClient {
        public function __soapCall(string $name, array $args, ?array $options = null, $inputHeaders = null, &$outputHeaders = null): mixed
        {
            return new \stdClass();
        }
    };
}

function createMockSoapClientWithResponse(object $response): \SoapClient
{
    return new class (null, [
        'uri' => 'http://tempuri.org/',
        'location' => 'http://localhost',
    ], $response) extends \SoapClient {
        public function __construct(?string $wsdl, array $options, private readonly object $mockResponse)
        {
            parent::__construct($wsdl, $options);
        }

        public function __soapCall(string $name, array $args, ?array $options = null, $inputHeaders = null, &$outputHeaders = null): mixed
        {
            return $this->mockResponse;
        }
    };
}

function createMockRequest(): AbstractRequest
{
    return new class extends AbstractRequest {
        public function getData(): array
        {
            return [];
        }

        public function sendData(array $data): ResponseInterface
        {
            throw new \RuntimeException('Not implemented');
        }
    };
}

/**
 * WebSiparisKodu's answer as PHP's SoapClient hands it over (the schema is
 * dropped, the rows arrive as an XML string).
 *
 * @param array<string, string> $fields
 */
function trackingAnswer(array $fields): object
{
    $row = '';

    foreach ($fields as $name => $value) {
        $row .= $value === '' ? "<{$name}/>" : "<{$name}>{$value}</{$name}>";
    }

    return (object) ['WebSiparisKoduResult' => (object) ['any' => '<diffgr:diffgram xmlns:msdata="urn:schemas-microsoft-com:xml-msdata" '
        . 'xmlns:diffgr="urn:schemas-microsoft-com:xml-diffgram-v1"><NewDataSet xmlns=""><Table diffgr:id="Table1" msdata:rowOrder="0">'
        . $row . '</Table></NewDataSet></diffgr:diffgram>']];
}

/**
 * A real parcel's row (2026-12-17), people and branches replaced.
 *
 * @param array<string, string> $fields
 */
function parcelAnswer(array $fields = []): object
{
    return trackingAnswer($fields + [
        'WebSiparisKodu' => '0e2fd694010b9d5b6974',
        'TeslimatDurum' => 'Teslimat Hazırlık',
        'Durum' => 'Aktarma Merkezinde',
        'DurumSayi' => '3',
        'IadeDurum' => '',
        'DevirDurum' => 'Hayır',
        'GonderenSube' => 'Merkez Şube',
        'AliciSube' => 'Sahil Şube',
        'TeslimAlan' => '',
        'PlanlananTeslimatTarih' => '2026-12-14T00:00:00+03:00',
        'FaturaTarihi' => '11.12.2026',
        'TakipNo' => '39268820624644',
        'Barkod' => '01304283918',
    ]);
}

function lastMovementAnswer(string $at = '2026-12-11T21:08:03.447', string $place = 'MERZİFON AKTARMA'): object
{
    return (object) ['WebSiparisKodundanKargoTeslimatBilgisiResult' => (object) [
        'HataSonucu' => 1,
        'HataAciklamasi' => 'Başarılı',
        'TeslimatBilgisi' => (object) ['TeslimatTarihi' => '2026-12-14T00:00:00', 'SonHareketTarihi' => $at, 'SonDurum' => 'Aktarmada', 'SonBulunduguYer' => $place, 'SonHareket' => '', 'TeslimatDurumu' => 3, 'TeslimatAciklamasi' => 'Teslim Edilmedi'],
    ]];
}

/**
 * Answers each method with its own response; a SoapFault is thrown.
 *
 * @param array<string, object> $answers
 */
function soapClientAnswering(array $answers): \SoapClient
{
    return new class ($answers) extends \SoapClient {
        /** @var list<array{string, array<string, mixed>}> */
        public array $calls = [];

        /** @param array<string, object> $answers */
        public function __construct(private readonly array $answers)
        {
            parent::__construct(null, ['uri' => 'http://tempuri.org/', 'location' => 'http://localhost']);
        }

        public function __soapCall(string $name, array $args, ?array $options = null, $inputHeaders = null, &$outputHeaders = null): mixed
        {
            $this->calls[] = [$name, $args[0]];

            return $this->answers[$name] instanceof \SoapFault ? throw $this->answers[$name] : $this->answers[$name];
        }
    };
}
