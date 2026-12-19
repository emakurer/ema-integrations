<?php
/**
 * In-memory HTTP client for API unit tests.
 *
 * @package EmaKurer_Shipping
 */

declare(strict_types=1);

namespace EmaKurer\Shipping\Test;

use EmaKurer\Shipping\Lib\HttpClientInterface;
use EmaKurer\Shipping\Lib\HttpResponse;

final class FakeHttpClient implements HttpClientInterface
{
    /** @var list<array{method:string,url:string,headers:array<string,string>,body:?string}> */
    public array $calls = [];

    /** @var callable(string,string,array<string,string>,?string):HttpResponse */
    private $handler;

    /**
     * @param callable(string,string,array<string,string>,?string):HttpResponse $handler
     */
    public function __construct(callable $handler)
    {
        $this->handler = $handler;
    }

    public function request(string $method, string $url, array $headers, ?string $body = null): HttpResponse
    {
        $this->calls[] = [
            'method' => $method,
            'url' => $url,
            'headers' => $headers,
            'body' => $body,
        ];
        return ($this->handler)($method, $url, $headers, $body);
    }
}
