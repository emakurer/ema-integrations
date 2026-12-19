<?php
/**
 * Safe API failure. The message never contains the merchant API key.
 *
 * @package EmaKurer_Shipping
 */

declare(strict_types=1);

namespace EmaKurer\Shipping\Lib;

use RuntimeException;

final class ApiException extends RuntimeException
{
    public function __construct(
        string $message,
        public readonly int $status = 0,
        public readonly string $errorCode = ''
    ) {
        parent::__construct($message, $status);
    }
}
