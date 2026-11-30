<?php

namespace AltchaOrg\Altcha;

use AltchaOrg\Altcha\Http\HttpClientInterface;

class VerifyServerOptions
{
    
    public function __construct(
        public readonly array|string $payload,
        public readonly string $url,
        public readonly ?string $secret = null,
        public readonly ?HttpClientInterface $httpClient = null,
        public readonly array $headers = [],
        public readonly float $timeout = 10.0,
        public readonly int $retries = 0,
        public readonly int $retryDelay = 300,
        public readonly RetryBackoff $retryBackoff = RetryBackoff::Exponential,
    ) {
    }
}
