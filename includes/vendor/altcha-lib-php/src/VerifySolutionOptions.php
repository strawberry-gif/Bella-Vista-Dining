<?php

namespace AltchaOrg\Altcha;

use AltchaOrg\Altcha\Algorithm\DeriveKeyInterface;

class VerifySolutionOptions
{
    public readonly Payload $payload;

    
    public function __construct(
        Payload|string|array $payload,
        public readonly DeriveKeyInterface $algorithm,
    ) {
        $this->payload = match (true) {
            $payload instanceof Payload => $payload,
            \is_string($payload) => Payload::fromBase64($payload),
            default => Payload::fromArray($payload),
        };
    }
}
