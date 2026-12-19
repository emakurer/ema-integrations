<?php
/**
 * cURL transport for the EMA Kurer customer API.
 *
 * @author EMA Kurer ApS
 */

class EmaKurerCurlTransport implements EmaKurerHttpTransport
{
    /** @var int */
    private $timeout;

    /**
     * @param int $timeout
     */
    public function __construct($timeout = 20)
    {
        $this->timeout = (int) $timeout > 0 ? (int) $timeout : 20;
    }

    /**
     * {@inheritdoc}
     */
    public function request($method, $url, array $headers, $body = null)
    {
        if (!function_exists('curl_init')) {
            return $this->streamRequest($method, $url, $headers, $body);
        }

        $handle = curl_init($url);
        if (false === $handle) {
            return array(
                'status' => 0,
                'body' => '',
                'content_type' => '',
                'error' => 'EMA Kurer request could not be started.',
            );
        }

        $headerLines = array();
        foreach ($headers as $name => $value) {
            $headerLines[] = $name . ': ' . $value;
        }

        curl_setopt($handle, CURLOPT_CUSTOMREQUEST, $method);
        curl_setopt($handle, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($handle, CURLOPT_HEADER, true);
        curl_setopt($handle, CURLOPT_TIMEOUT, $this->timeout);
        curl_setopt($handle, CURLOPT_HTTPHEADER, $headerLines);
        curl_setopt($handle, CURLOPT_USERAGENT, 'EMA-Kurer-PrestaShop/1.0');
        if (null !== $body) {
            curl_setopt($handle, CURLOPT_POSTFIELDS, $body);
        }

        $raw = curl_exec($handle);
        $errno = curl_errno($handle);
        $error = curl_error($handle);
        $status = (int) curl_getinfo($handle, CURLINFO_HTTP_CODE);
        $headerSize = (int) curl_getinfo($handle, CURLINFO_HEADER_SIZE);
        $contentType = (string) curl_getinfo($handle, CURLINFO_CONTENT_TYPE);
        curl_close($handle);

        if (false === $raw || 0 !== $errno) {
            $message = '' !== $error ? $error : 'EMA Kurer could not be reached.';

            return array(
                'status' => 0,
                'body' => '',
                'content_type' => '',
                'error' => $message,
            );
        }

        $responseBody = substr((string) $raw, $headerSize);

        return array(
            'status' => $status,
            'body' => is_string($responseBody) ? $responseBody : '',
            'content_type' => $contentType,
            'error' => '',
        );
    }

    /**
     * @param string               $method
     * @param string               $url
     * @param array<string,string> $headers
     * @param string|null          $body
     *
     * @return array{status:int,body:string,content_type:string,error:string}
     */
    private function streamRequest($method, $url, array $headers, $body)
    {
        $headerLines = array();
        foreach ($headers as $name => $value) {
            $headerLines[] = $name . ': ' . $value;
        }
        $options = array(
            'http' => array(
                'method' => $method,
                'header' => implode("\r\n", $headerLines),
                'timeout' => $this->timeout,
                'ignore_errors' => true,
            ),
        );
        if (null !== $body) {
            $options['http']['content'] = $body;
        }
        $context = stream_context_create($options);
        $raw = @file_get_contents($url, false, $context);
        $status = 0;
        $contentType = '';
        if (isset($http_response_header) && is_array($http_response_header)) {
            foreach ($http_response_header as $line) {
                if (preg_match('#^HTTP/\S+\s+(\d+)#', $line, $match)) {
                    $status = (int) $match[1];
                }
                if (0 === stripos($line, 'Content-Type:')) {
                    $contentType = trim(substr($line, strlen('Content-Type:')));
                }
            }
        }
        if (false === $raw) {
            return array(
                'status' => 0,
                'body' => '',
                'content_type' => '',
                'error' => 'EMA Kurer could not be reached.',
            );
        }

        return array(
            'status' => $status,
            'body' => (string) $raw,
            'content_type' => $contentType,
            'error' => '',
        );
    }
}
