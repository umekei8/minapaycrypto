<?php

namespace App\Services\Payments;

use RuntimeException;

/** A payment request that cannot be carried out. The message is shown to the user, in the current language (Japanese by default). */
class PaymentException extends RuntimeException
{
    public function __construct(public readonly string $errorCode, string $message, public readonly int $status = 422)
    {
        parent::__construct($message);
    }
}
