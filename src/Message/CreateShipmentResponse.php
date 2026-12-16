<?php

declare(strict_types=1);

namespace Omniship\Surat\Message;

use Omniship\Common\Enum\LabelFormat;
use Omniship\Common\Label;
use Omniship\Common\Message\AbstractResponse;
use Omniship\Common\Message\ShipmentResponse;

class CreateShipmentResponse extends AbstractResponse implements ShipmentResponse
{
    public function isSuccessful(): bool
    {
        $result = $this->getResultObject();

        if ($result === null) {
            return false;
        }

        if (isset($result->isError)) {
            return !$result->isError;
        }

        return false;
    }

    /**
     * On an error Sürat may put only a numeric code in Message ("050") and
     * the explanation in Barcode ("Tanımlı Barkod Yetkisi Bulunamadı"): the
     * message is then "<explanation> (<code>)".
     */
    public function getMessage(): ?string
    {
        $result = $this->getResultObject();

        if ($result === null || !isset($result->Message)) {
            return null;
        }

        $message = trim((string) $result->Message);
        $explanation = $this->errorExplanation();

        if ($explanation !== null && ctype_digit($message)) {
            return $explanation . ' (' . $message . ')';
        }

        return $message;
    }

    public function getCode(): ?string
    {
        $result = $this->getResultObject();

        if ($this->isSuccessful() || $result === null || !isset($result->Message)) {
            return null;
        }

        $message = trim((string) $result->Message);

        return ctype_digit($message) ? $message : null;
    }

    private function errorExplanation(): ?string
    {
        $result = $this->getResultObject();

        if ($this->isSuccessful() || $result === null || !isset($result->Barcode)) {
            return null;
        }

        $text = trim((string) $result->Barcode);

        return $text !== '' ? $text : null;
    }

    public function getShipmentId(): ?string
    {
        return null;
    }

    public function getTrackingNumber(): ?string
    {
        $request = $this->getRequest();

        if (method_exists($request, 'getTrackingNumber')) {
            $trackingNumber = $request->getTrackingNumber();
            if ($trackingNumber !== null && $trackingNumber !== '') {
                return $trackingNumber;
            }
        }

        return null;
    }

    /**
     * Sürat's Barcode field holds either the barcode itself or, for accounts
     * set up to print, the whole thermal label as EPL printer commands. In
     * the latter the barcode is the value of the label's barcode line
     * (`B<x>,<y>,...,"01300777090"`).
     */
    public function getBarcode(): ?string
    {
        $field = $this->barcodeField();

        if ($field === null) {
            return null;
        }

        if (!$this->isPrinterLabel($field)) {
            return $field;
        }

        if (preg_match('/^B\d+,\d+,[^"\r\n]*"([^"]+)"/m', $field, $match) === 1) {
            return $match[1];
        }

        return null;
    }

    public function getLabel(): ?Label
    {
        $field = $this->barcodeField();

        if ($field === null || !$this->isPrinterLabel($field)) {
            return null;
        }

        $barcode = $this->getBarcode();

        return new Label(
            trackingNumber: $this->getTrackingNumber() ?? $barcode ?? '',
            content: $field,
            format: LabelFormat::EPL,
            barcode: $barcode,
        );
    }

    private function barcodeField(): ?string
    {
        $result = $this->getResultObject();

        if (!$this->isSuccessful() || $result === null || !isset($result->Barcode)) {
            return null;
        }

        $field = trim((string) $result->Barcode);

        return $field !== '' ? $field : null;
    }

    private function isPrinterLabel(string $field): bool
    {
        return str_contains($field, "\n") && preg_match('/^P\d+\s*$/m', $field) === 1;
    }

    public function getTotalCharge(): ?float
    {
        return null;
    }

    public function getCurrency(): ?string
    {
        return null;
    }

    private function getResultObject(): ?object
    {
        $data = $this->data;

        if (!is_object($data)) {
            return null;
        }

        if (isset($data->GonderiyiKargoyaGonderYeniSiparisBarkodOlusturResult)) {
            $result = $data->GonderiyiKargoyaGonderYeniSiparisBarkodOlusturResult;

            return is_object($result) ? $result : null;
        }

        // Registered without a carrier barcode: the answer is a plain string,
        // "Tamam" or the reason it was refused.
        if (isset($data->GonderiyiKargoyaGonderYeniResult)) {
            $text = trim((string) $data->GonderiyiKargoyaGonderYeniResult);

            return (object) ['isError' => strcasecmp($text, 'Tamam') !== 0, 'Message' => $text];
        }

        // Flat response (isError directly on data)
        if (isset($data->isError)) {
            return $data;
        }

        return null;
    }
}
