<?php
declare(strict_types=1);
namespace SecureFileApi;

use RuntimeException;

final class ApiException extends RuntimeException
{
    public function __construct(
        public readonly int $httpStatus,
        string $message,
        public readonly string $errorCode
    ) {
        parent::__construct($message);
    }
}
