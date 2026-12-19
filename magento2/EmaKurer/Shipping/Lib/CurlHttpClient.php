<?php
/**
 * cURL transport for the EMA Kurer customer API.
 *
 * @package EmaKurer_Shipping
 */

declare(strict_types=1);

namespace EmaKurer\Shipping\Lib;

final class CurlHttpClient implements HttpClientInterface
{
    public function __construct(private readonly int $timeoutSeconds = 20)
    {
    }

    public function request(string $method, string $url, array $headers, ?string $body = null): HttpResponse
    {
        $handle = curl_init($url);
        if ($handle === false) {
            throw new ApiException('EMA Kurer could not be reached.', 0, 'NETWORK');
        }

        $headerLines = [];
        foreach ($headers as $name => $value) {
            $headerLines[] = $name . ': ' . $value;
        }

        $responseHeaders = [];
        curl_setopt_array($handle, [
            CURLOPT_CUSTOMREQUEST => strtoupper($method),
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_TIMEOUT => $this->timeoutSeconds,
            CURLOPT_HTTPHEADER => $headerLines,
            CURLOPT_HEADERFUNCTION => static function ($curl, string $header) use (&$responseHeaders): int {
                $length = strlen($header);
                $parts = explode(':', $header, 2);
                if (count($parts) === 2) {
                    $responseHeaders[strtolower(trim($parts[0]))] = trim($parts[1]);
                }
                return $length;
            },
        ]);
        if ($body !== null) {
            curl_setopt($handle, CURLOPT_POSTFIELDS, $body);
        }

        $raw = curl_exec($handle);
        $errno = curl_errno($handle);
        $error = curl_error($handle);
        $status = (int) curl_getinfo($handle, CURLINFO_HTTP_CODE);
        curl_close($handle);

        if ($raw === false || $errno !== 0) {
            $code = $errno === CURLE_OPERATION_TIMEOUTED ? 'TIMEOUT' : 'NETWORK';
            $message = $code === 'TIMEOUT' ? 'EMA Kurer timed out.' : 'EMA Kurer could not be reached.';
            if ($error !== '') {
                $message .= ' ' . $error;
            }
            throw new ApiException($message, 0, $code);
        }

        return new HttpResponse($status, (string) $raw, $responseHeaders['content-type'] ?? '');
    }
}
