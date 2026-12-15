<?php

declare(strict_types=1);

namespace MinaPay;

/** An error answered by the API: {"error": {type, code, message, param}}. */
class ApiException extends \RuntimeException
{
    public function __construct(
        string $message,
        public readonly int $httpStatus,
        public readonly string $type,
        public readonly string $errorCode,
        public readonly ?string $param = null,
        public readonly ?string $requestId = null,
    ) {
        parent::__construct($message, $httpStatus);
    }
}
