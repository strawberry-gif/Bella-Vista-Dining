<?php

namespace AltchaOrg\Altcha\Http;

interface HttpClientInterface
{
    
    public function send(string $url, string $method, array $headers, string $body, float $timeout): HttpResponse;
}
