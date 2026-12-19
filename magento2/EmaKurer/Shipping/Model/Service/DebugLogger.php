<?php
/**
 * Optional debug logger. The API key is never written.
 *
 * @package EmaKurer_Shipping
 */

declare(strict_types=1);

namespace EmaKurer\Shipping\Model\Service;

use EmaKurer\Shipping\Lib\ApiClient;
use EmaKurer\Shipping\Model\Config;
use Psr\Log\LoggerInterface;

class DebugLogger
{
    public function __construct(
        private readonly Config $config,
        private readonly LoggerInterface $logger
    ) {
    }

    /**
     * @param array<string, mixed> $context
     */
    public function debug(string $message, array $context = [], ?int $storeId = null): void
    {
        if (!$this->config->debug($storeId)) {
            return;
        }
        $this->logger->debug($this->safe($message, $storeId), $this->safeContext($context, $storeId));
    }

    /**
     * @param array<string, mixed> $context
     */
    public function warning(string $message, array $context = [], ?int $storeId = null): void
    {
        $this->logger->warning($this->safe($message, $storeId), $this->safeContext($context, $storeId));
    }

    private function safe(string $message, ?int $storeId): string
    {
        return ApiClient::redactSecret($message, $this->config->apiKey($storeId));
    }

    /**
     * @param array<string, mixed> $context
     * @return array<string, mixed>
     */
    private function safeContext(array $context, ?int $storeId): array
    {
        $key = $this->config->apiKey($storeId);
        $safe = [];
        foreach ($context as $name => $value) {
            if (is_string($value)) {
                $safe[$name] = ApiClient::redactSecret($value, $key);
                continue;
            }
            $safe[$name] = $value;
        }
        unset($safe['api_key'], $safe['apiKey'], $safe['X-EMA-API-Key']);
        return $safe;
    }
}
