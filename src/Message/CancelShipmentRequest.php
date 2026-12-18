<?php

declare(strict_types=1);

namespace Omniship\Surat\Message;

use Omniship\Common\Exception\HttpException;
use Omniship\Common\Message\AbstractHttpRequest;
use Omniship\Common\Message\ResponseInterface;

/**
 * Deletes a shipment Sürat has not raised a waybill for yet: REST GonderiSil,
 * by the WebSiparisKodu given at creation, with the booking login (CariKodu
 * is the user name). Sürat refuses once the parcel is invoiced ("Bu gönderiyi
 * silemezsiniz. Gönderi daha önce faturalandırılmıştır").
 *
 * The credentials go in the query string, as Sürat's document has it.
 */
class CancelShipmentRequest extends AbstractHttpRequest
{
    private const URL_PRODUCTION = 'https://api01.suratkargo.com.tr/api/GonderiSil';

    private const URL_TEST = 'https://api02.suratkargo.com.tr/api/GonderiSil';

    /**
     * @return array<string, mixed>
     */
    public function getData(): array
    {
        $this->validate('kullaniciAdi', 'sifre', 'trackingNumber');

        return [
            'CariKodu' => $this->getParameter('kullaniciAdi'),
            'Sifre' => $this->getParameter('sifre'),
            'WebSiparisKodu' => $this->getTrackingNumber(),
        ];
    }

    /**
     * @param array<string, mixed> $data
     *
     * @throws HttpException
     */
    public function sendData(array $data): ResponseInterface
    {
        $url = ($this->getTestMode() ? self::URL_TEST : self::URL_PRODUCTION) . '?' . http_build_query($data);

        $response = $this->sendHttpRequest('POST', $url, ['Accept' => 'application/json']);

        $body = (string) $response->getBody();
        $decoded = json_decode($body, true);

        if (!is_array($decoded)) {
            $decoded = ['IsError' => true, 'Message' => trim(mb_substr($body, 0, 200)) ?: 'Empty response', 'StatusCode' => $response->getStatusCode()];
        }

        return $this->response = new CancelShipmentResponse($this, $decoded);
    }
}
