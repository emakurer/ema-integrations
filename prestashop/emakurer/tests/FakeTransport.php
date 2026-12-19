<?php
/**
 * In-memory HTTP transport for API client tests.
 *
 * @author EMA Kurer ApS
 */

class EmaKurerFakeTransport implements EmaKurerHttpTransport
{
    /** @var callable */
    private $handler;

    /** @var array<int,array<string,mixed>> */
    public $calls = array();

    /**
     * @param callable $handler
     */
    public function __construct($handler)
    {
        $this->handler = $handler;
    }

    /**
     * {@inheritdoc}
     */
    public function request($method, $url, array $headers, $body = null)
    {
        $this->calls[] = array(
            'method' => $method,
            'url' => $url,
            'headers' => $headers,
            'body' => $body,
        );

        return call_user_func($this->handler, $method, $url, $headers, $body);
    }
}
