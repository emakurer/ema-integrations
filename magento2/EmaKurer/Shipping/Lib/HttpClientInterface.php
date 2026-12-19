<?php
/**
 * Minimal HTTP transport used by the API client.
 *
 * Tests inject a fake. Production uses CurlHttpClient. Magento is not required.
 *
 * @package EmaKurer_Shipping
 */

declare(strict_types=1);

namespace EmaKurer\Shipping\Lib;

interface HttpClientInterface
{
    /**
     * @param array<string, string> $headers
     */
    public function request(string $method, string $url, array $headers, ?string $body = null): HttpResponse;
}
