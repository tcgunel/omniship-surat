<?php

declare(strict_types=1);

namespace Omniship\Surat\Message;

use Omniship\Common\Message\AbstractResponse;
use Omniship\Common\Message\CancelResponse;

/**
 * GonderiSil's answer: {"Message": "...", "IsError": bool, "StatusCode": int}.
 * Success reads "Gönderiniz başarı ile pasif edilmiştir."
 */
class CancelShipmentResponse extends AbstractResponse implements CancelResponse
{
    public function isSuccessful(): bool
    {
        return is_array($this->data)
            && ($this->data['IsError'] ?? true) === false
            && (int) ($this->data['StatusCode'] ?? 0) === 200;
    }

    public function isCancelled(): bool
    {
        return $this->isSuccessful();
    }

    public function getMessage(): ?string
    {
        $message = is_array($this->data) ? ($this->data['Message'] ?? null) : null;

        return is_string($message) && $message !== '' ? $message : null;
    }

    public function getCode(): ?string
    {
        $code = is_array($this->data) ? ($this->data['StatusCode'] ?? null) : null;

        return $code === null ? null : (string) $code;
    }
}
