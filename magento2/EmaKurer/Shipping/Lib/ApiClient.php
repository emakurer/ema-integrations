<?php
/**
 * HTTP client for the EMA Kurer customer API.
 *
 * Live endpoints, matching Shopify, WooCommerce, Odoo and docs/api/carrier-integration.md:
 *
 * - GET  /api/v1/health
 * - POST /api/v1/parcels
 * - GET  /api/v1/parcels/{trackingNumber}
 * - GET  /api/v1/parcels/{trackingNumber}/label.pdf
 * - GET  /api/v1/parcels/{trackingNumber}/label.zpl
 * - POST /api/v1/parcels/{trackingNumber}/cancel
 *
 * Authenticate with X-EMA-API-Key. The key is never written into exception text.
 *
 * @package EmaKurer_Shipping
 */

declare(strict_types=1);

namespace EmaKurer\Shipping\Lib;

final class ApiClient
{
    public const DEFAULT_BASE_URL = 'https://api.emakurer.dk';

    public const USER_AGENT = 'EMA-Kurer-Magento/1.0';

    public function __construct(
        private readonly string $apiKey,
        string $baseUrl = self::DEFAULT_BASE_URL,
        private readonly ?HttpClientInterface $http = null
    ) {
        $this->baseUrl = self::normalizeBaseUrl($baseUrl);
    }

    private readonly string $baseUrl;

    public static function normalizeBaseUrl(mixed $raw): string
    {
        $trimmed = rtrim(trim((string) $raw), '/');
        $base = $trimmed !== '' ? $trimmed : self::DEFAULT_BASE_URL;
        if (str_ends_with($base, '/api/v1')) {
            $base = substr($base, 0, -strlen('/api/v1'));
        }
        $base = rtrim($base, '/');
        return $base !== '' ? $base : self::DEFAULT_BASE_URL;
    }

    public static function redactSecret(mixed $text, mixed $secret): string
    {
        $value = $text === null ? '' : (string) $text;
        $key = (string) $secret;
        if ($key !== '') {
            $value = str_replace($key, '***', $value);
        }
        return $value;
    }

    /**
     * @return array{ok:bool,status:int,test:bool,version:string,feature:string}
     */
    public function health(): array
    {
        $result = $this->request('GET', '/health');
        $payload = is_array($result['json']) ? $result['json'] : [];
        if (!$result['ok']) {
            throw new ApiException($this->errorMessage($result), $result['status'], $this->code($payload));
        }
        return [
            'ok' => true,
            'status' => $result['status'],
            'test' => ($payload['test'] ?? false) === true,
            'version' => is_string($payload['version'] ?? null) ? $payload['version'] : '',
            'feature' => is_string($payload['feature'] ?? null) ? $payload['feature'] : '',
        ];
    }

    /**
     * Create a shipment, or return the existing one when the order reference already exists.
     *
     * @param array<string, mixed> $body
     * @return array{ok:bool,status:int,duplicate:bool,parcel:array<string,mixed>,warning:mixed}
     */
    public function createShipment(array $body): array
    {
        $result = $this->request('POST', '/parcels', $body);
        $payload = is_array($result['json']) ? $result['json'] : [];
        $parcel = isset($payload['parcel']) && is_array($payload['parcel']) ? $payload['parcel'] : null;
        $tracking = Idempotency::trackingFromParcel($parcel);
        if ($result['ok'] && $tracking !== '' && is_array($parcel)) {
            return [
                'ok' => true,
                'status' => $result['status'],
                'duplicate' => Idempotency::isDuplicateResponse($payload),
                'parcel' => $parcel,
                'warning' => $payload['warning'] ?? null,
            ];
        }
        throw new ApiException($this->errorMessage($result), $result['status'], $this->code($payload));
    }

    /**
     * @return array<string, mixed>
     */
    public function getParcel(string $trackingNumber): array
    {
        $path = '/parcels/' . rawurlencode($trackingNumber);
        $result = $this->request('GET', $path);
        $payload = is_array($result['json']) ? $result['json'] : [];
        if ($result['ok'] && !empty($payload['trackingNumber'])) {
            return $payload;
        }
        throw new ApiException($this->errorMessage($result), $result['status'], $this->code($payload));
    }

    /**
     * @return array{ok:bool,status:int,body:string,content_type:string}
     */
    public function label(string $trackingNumber, string $format = 'pdf'): array
    {
        $fmt = $format === 'zpl' ? 'zpl' : 'pdf';
        $path = '/parcels/' . rawurlencode($trackingNumber) . '/label.' . $fmt;
        $result = $this->request('GET', $path, null, false);
        if ($result['ok'] && $result['raw'] !== '') {
            return [
                'ok' => true,
                'status' => $result['status'],
                'body' => $result['raw'],
                'content_type' => $result['content_type'] !== ''
                    ? $result['content_type']
                    : ($fmt === 'zpl' ? 'text/plain; charset=utf-8' : 'application/pdf'),
            ];
        }
        $payload = is_array($result['json']) ? $result['json'] : [];
        throw new ApiException(
            $this->errorMessage($result, 'Label could not be downloaded (HTTP ' . $result['status'] . ').'),
            $result['status'],
            $this->code($payload)
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function cancelShipment(string $trackingNumber, string $reason = ''): array
    {
        $path = '/parcels/' . rawurlencode($trackingNumber) . '/cancel';
        $body = $reason !== '' ? ['reason' => $reason] : [];
        $result = $this->request('POST', $path, $body);
        $payload = is_array($result['json']) ? $result['json'] : [];
        if ($result['ok'] && ($payload['cancelled'] ?? false) === true) {
            return $payload;
        }
        throw new ApiException($this->errorMessage($result), $result['status'], $this->code($payload));
    }

    public function labelUrl(string $trackingNumber, string $format = 'pdf'): string
    {
        $fmt = $format === 'zpl' ? 'zpl' : 'pdf';
        return $this->baseUrl . '/api/v1/parcels/' . rawurlencode($trackingNumber) . '/label.' . $fmt;
    }

    /**
     * @param array<string, mixed>|null $body
     * @return array{ok:bool,status:int,error:string,json:array<string,mixed>|null,raw:string,content_type:string}
     */
    private function request(string $method, string $path, ?array $body = null, bool $expectJson = true): array
    {
        $key = trim($this->apiKey);
        if ($key === '') {
            throw new ApiException('EMA Kurer API key is missing.', 401, 'MISSING_API_KEY');
        }

        $headers = [
            'Accept' => 'application/json, application/pdf, text/plain',
            'X-EMA-API-Key' => $key,
            'User-Agent' => self::USER_AGENT,
        ];
        $encoded = null;
        if ($body !== null) {
            $headers['Content-Type'] = 'application/json';
            $encoded = json_encode($body, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            if ($encoded === false) {
                throw new ApiException('EMA Kurer request body could not be encoded.', 0, 'ENCODE');
            }
        }

        $http = $this->http ?? new CurlHttpClient();
        try {
            $response = $http->request($method, $this->baseUrl . '/api/v1' . $path, $headers, $encoded);
        } catch (ApiException $err) {
            throw new ApiException(self::redactSecret($err->getMessage(), $key), $err->status, $err->errorCode);
        }

        return $this->parseResponse($response, $expectJson);
    }

    /**
     * @return array{ok:bool,status:int,error:string,json:array<string,mixed>|null,raw:string,content_type:string}
     */
    private function parseResponse(HttpResponse $response, bool $expectJson): array
    {
        $text = $response->body;
        $parsed = null;
        $looksJson = str_contains(strtolower($response->contentType), 'json')
            || ($expectJson && ($text !== '') && ($text[0] === '{' || $text[0] === '['));
        if ($looksJson && $text !== '') {
            $decoded = json_decode($text, true);
            $parsed = is_array($decoded) ? $decoded : null;
        }
        $ok = $response->status >= 200 && $response->status < 300;
        return [
            'ok' => $ok,
            'status' => $response->status,
            'json' => $parsed,
            'raw' => $text,
            'content_type' => $response->contentType,
            'error' => is_array($parsed) ? $this->jsonError($parsed) : '',
        ];
    }

    /**
     * @param array{ok:bool,status:int,error:string,json:array<string,mixed>|null,raw:string,content_type:string} $result
     */
    private function errorMessage(array $result, string $fallback = ''): string
    {
        $status = (int) $result['status'];
        $apiError = self::redactSecret($result['error'] ?? '', $this->apiKey);
        if ($status === 401 || $status === 403) {
            return $apiError !== '' ? $apiError : 'EMA Kurer rejected the API key.';
        }
        if ($status === 404) {
            return $apiError !== '' ? $apiError : 'EMA Kurer API was not found. Check the API URL and that the customer API is enabled.';
        }
        if ($status === 409) {
            return $apiError !== '' ? $apiError : 'EMA Kurer cannot cancel this parcel.';
        }
        if ($status === 422) {
            return $apiError !== '' ? $apiError : 'EMA Kurer refused the shipment.';
        }
        if ($status === 429) {
            return $apiError !== '' ? $apiError : 'EMA Kurer rate limit exceeded. Try again in a minute.';
        }
        if ($status >= 500) {
            return $apiError !== '' ? $apiError : 'EMA Kurer is unavailable (HTTP ' . $status . ').';
        }
        if ($apiError !== '') {
            return $apiError;
        }
        if ($fallback !== '') {
            return $fallback;
        }
        if ($status > 0) {
            return 'EMA Kurer responded with HTTP ' . $status . '.';
        }
        return 'EMA Kurer did not respond.';
    }

    /**
     * @param array<string, mixed> $payload
     */
    private function jsonError(array $payload): string
    {
        $error = $payload['error'] ?? '';
        return is_string($error) ? trim($error) : '';
    }

    /**
     * @param array<string, mixed> $payload
     */
    private function code(array $payload): string
    {
        $code = $payload['code'] ?? '';
        return is_string($code) ? trim($code) : '';
    }
}
