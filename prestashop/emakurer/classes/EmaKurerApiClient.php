<?php
/**
 * HTTP client for the EMA Kurer customer API.
 *
 * Authenticate with X-EMA-API-Key. The key is never written into error text.
 *
 * This file has no PrestaShop dependency so unit tests can load it directly.
 *
 * @author EMA Kurer ApS
 */

class EmaKurerApiClient
{
    const DEFAULT_BASE_URL = 'https://api.emakurer.dk';

    /** @var string */
    private $apiKey;

    /** @var string */
    private $baseUrl;

    /** @var EmaKurerHttpTransport */
    private $transport;

    /**
     * @param string                    $apiKey
     * @param string                    $baseUrl
     * @param EmaKurerHttpTransport|null $transport
     */
    public function __construct($apiKey, $baseUrl = self::DEFAULT_BASE_URL, $transport = null)
    {
        $this->apiKey = trim((string) $apiKey);
        $this->baseUrl = self::normalizeBaseUrl($baseUrl);
        $this->transport = $transport instanceof EmaKurerHttpTransport ? $transport : new EmaKurerCurlTransport();
    }

    /**
     * @param mixed $raw
     *
     * @return string
     */
    public static function normalizeBaseUrl($raw)
    {
        $trimmed = rtrim(trim((string) $raw), '/');
        $base = '' !== $trimmed ? $trimmed : self::DEFAULT_BASE_URL;
        $stripped = preg_replace('#/api/v1$#', '', $base);

        return is_string($stripped) && '' !== $stripped ? rtrim($stripped, '/') : self::DEFAULT_BASE_URL;
    }

    /**
     * @return array{ok:bool,status:int,error:string,test:bool,version:string}
     */
    public function health()
    {
        $result = $this->request('GET', '/health');
        $json = is_array($result['json']) ? $result['json'] : array();

        return array(
            'ok' => $result['ok'],
            'status' => $result['status'],
            'error' => $result['ok'] ? '' : $this->errorMessage($result),
            'test' => isset($json['test']) && true === $json['test'],
            'version' => isset($json['version']) ? (string) $json['version'] : '',
        );
    }

    /**
     * Create a shipment, or return the existing one when the order reference already exists.
     *
     * @param array<string,mixed> $payload
     *
     * @return array{ok:bool,status:int,error:string,duplicate:bool,parcel:array<string,mixed>|null}
     */
    public function createShipment(array $payload)
    {
        $result = $this->request('POST', '/parcels', $payload);
        $parcel = null;
        if (is_array($result['json']) && isset($result['json']['parcel']) && is_array($result['json']['parcel'])) {
            $parcel = $result['json']['parcel'];
        }
        $tracking = is_array($parcel) && isset($parcel['trackingNumber']) ? trim((string) $parcel['trackingNumber']) : '';

        return array(
            'ok' => $result['ok'] && '' !== $tracking,
            'status' => $result['status'],
            'error' => ($result['ok'] && '' !== $tracking) ? '' : $this->errorMessage($result),
            'duplicate' => is_array($result['json']) && isset($result['json']['duplicate']) && true === $result['json']['duplicate'],
            'parcel' => $parcel,
        );
    }

    /**
     * @param string $orderReference
     *
     * @return array{ok:bool,status:int,error:string,parcels:array<int,array<string,mixed>>}
     */
    public function listByOrderReference($orderReference)
    {
        $path = '/parcels?orderReference=' . rawurlencode(trim((string) $orderReference));
        $result = $this->request('GET', $path);
        $parcels = array();
        if (is_array($result['json'])) {
            if (isset($result['json']['parcels']) && is_array($result['json']['parcels'])) {
                $parcels = $result['json']['parcels'];
            } elseif (isset($result['json'][0]) && is_array($result['json'][0])) {
                $parcels = $result['json'];
            }
        }

        return array(
            'ok' => $result['ok'],
            'status' => $result['status'],
            'error' => $result['ok'] ? '' : $this->errorMessage($result),
            'parcels' => $parcels,
        );
    }

    /**
     * @param string $trackingNumber
     *
     * @return array{ok:bool,status:int,error:string,parcel:array<string,mixed>|null}
     */
    public function getParcel($trackingNumber)
    {
        $path = '/parcels/' . rawurlencode(trim((string) $trackingNumber));
        $result = $this->request('GET', $path);
        $parcel = is_array($result['json']) ? $result['json'] : null;
        $ok = $result['ok'] && is_array($parcel) && !empty($parcel['trackingNumber']);

        return array(
            'ok' => $ok,
            'status' => $result['status'],
            'error' => $ok ? '' : $this->errorMessage($result),
            'parcel' => $ok ? $parcel : null,
        );
    }

    /**
     * @param string $trackingNumber
     * @param string $format pdf|zpl
     *
     * @return array{ok:bool,status:int,error:string,body:string,content_type:string}
     */
    public function label($trackingNumber, $format = 'pdf')
    {
        $format = 'zpl' === $format ? 'zpl' : 'pdf';
        $path = '/parcels/' . rawurlencode(trim((string) $trackingNumber)) . '/label.' . $format;
        $result = $this->request('GET', $path, null, false);
        $ok = $result['ok'] && '' !== $result['raw'];

        return array(
            'ok' => $ok,
            'status' => $result['status'],
            'error' => $ok ? '' : $this->errorMessage($result, 'Label kunne ikke hentes.'),
            'body' => $result['raw'],
            'content_type' => '' !== $result['content_type']
                ? $result['content_type']
                : ('zpl' === $format ? 'text/plain; charset=utf-8' : 'application/pdf'),
        );
    }

    /**
     * @param string                    $method
     * @param string                    $path
     * @param array<string,mixed>|null  $body
     * @param bool                      $expectJson
     *
     * @return array{ok:bool,status:int,error:string,json:array<string,mixed>|null,raw:string,content_type:string}
     */
    private function request($method, $path, $body = null, $expectJson = true)
    {
        if ('' === $this->apiKey) {
            return array(
                'ok' => false,
                'status' => 401,
                'error' => 'EMA Kurer API key is missing.',
                'json' => array('error' => 'EMA Kurer API key is missing.', 'code' => 'MISSING_API_KEY'),
                'raw' => '',
                'content_type' => '',
            );
        }

        $headers = array(
            'Accept' => 'application/json, application/pdf, text/plain',
            'X-EMA-API-Key' => $this->apiKey,
        );
        $encoded = null;
        if (null !== $body) {
            $headers['Content-Type'] = 'application/json; charset=utf-8';
            $encoded = json_encode($body);
            if (!is_string($encoded)) {
                $encoded = '{}';
            }
        }

        $response = $this->transport->request($method, $this->baseUrl . '/api/v1' . $path, $headers, $encoded);
        $status = isset($response['status']) ? (int) $response['status'] : 0;
        $raw = isset($response['body']) ? (string) $response['body'] : '';
        $contentType = isset($response['content_type']) ? (string) $response['content_type'] : '';
        $transportError = isset($response['error']) ? (string) $response['error'] : '';
        $json = null;
        $looksJson = false !== stripos($contentType, 'json') || ($expectJson && '' !== $raw && ('{' === $raw[0] || '[' === $raw[0]));
        if ($looksJson && '' !== $raw) {
            $decoded = json_decode($raw, true);
            $json = is_array($decoded) ? $decoded : null;
        }
        $error = '';
        if ('' !== $transportError) {
            $error = $this->redact($transportError);
        } elseif (is_array($json) && isset($json['error'])) {
            $error = $this->redact((string) $json['error']);
        }

        return array(
            'ok' => $status >= 200 && $status < 300 && '' === $transportError,
            'status' => $status,
            'error' => $error,
            'json' => $json,
            'raw' => $raw,
            'content_type' => $contentType,
        );
    }

    /**
     * @param array<string,mixed> $result
     * @param string              $fallback
     *
     * @return string
     */
    private function errorMessage(array $result, $fallback = '')
    {
        $status = isset($result['status']) ? (int) $result['status'] : 0;
        $apiError = $this->redact(isset($result['error']) ? (string) $result['error'] : '');
        if (401 === $status || 403 === $status) {
            return '' !== $apiError ? $apiError : 'EMA Kurer rejected the API key.';
        }
        if (404 === $status) {
            return '' !== $apiError ? $apiError : 'EMA Kurer API was not found. Check the API URL and that the customer API is enabled.';
        }
        if (422 === $status) {
            return '' !== $apiError ? $apiError : 'EMA Kurer refused the shipment.';
        }
        if (429 === $status) {
            return '' !== $apiError ? $apiError : 'EMA Kurer rate limit exceeded. Try again in a minute.';
        }
        if ($status >= 500) {
            return '' !== $apiError ? $apiError : 'EMA Kurer is unavailable (HTTP ' . $status . ').';
        }
        if ('' !== $apiError) {
            return $apiError;
        }
        if ('' !== $fallback) {
            return $fallback;
        }
        if ($status > 0) {
            return 'EMA Kurer responded with HTTP ' . $status . '.';
        }

        return 'EMA Kurer did not respond.';
    }

    /**
     * @param string $text
     *
     * @return string
     */
    public function redact($text)
    {
        $value = (string) $text;
        if ('' !== $this->apiKey) {
            $value = str_replace($this->apiKey, '***', $value);
        }

        return $value;
    }
}
