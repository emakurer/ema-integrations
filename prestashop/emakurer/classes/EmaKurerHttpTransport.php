<?php
/**
 * HTTP transport used by the EMA Kurer API client.
 *
 * @author EMA Kurer ApS
 */

interface EmaKurerHttpTransport
{
    /**
     * @param string               $method
     * @param string               $url
     * @param array<string,string> $headers
     * @param string|null          $body
     *
     * @return array{status:int,body:string,content_type:string,error:string}
     */
    public function request($method, $url, array $headers, $body = null);
}
