<?php

namespace AltchaOrg\Altcha\V1;

use AltchaOrg\Altcha\V1\Hasher\Algorithm;
use AltchaOrg\Altcha\V1\Hasher\Hasher;
use AltchaOrg\Altcha\V1\Hasher\HasherInterface;

class Obfuscator
{
    public const DEFAULT_MAX_NUMBER = 10_000;

    
    public function __construct(
        private readonly int $maxNumber = self::DEFAULT_MAX_NUMBER,
        private readonly HasherInterface $hasher = new Hasher(),
    ) {
    }

    
    public function obfuscateData(string $raw, string $key = '', ?int $counter = null): string
    {
        $cipher = 'AES-256-GCM';
        $keyHash = $this->hasher->hash(Algorithm::SHA256, $key);

        $ivLength = openssl_cipher_iv_length($cipher);

        if (false === $ivLength) {
            throw new \RuntimeException('Getting cipher iv length failed.');
        }

        $iv = ''; 
        $num = $counter ?? $this->randomInt();

        
        for ($i = 0; $i < $ivLength; $i++) {
            $iv .= \chr(abs($num % 256));
            $num = intdiv($num, 256);
        }

        $encryptedData = openssl_encrypt($raw, $cipher, $keyHash, \OPENSSL_RAW_DATA, $iv, $tag);

        if (!$encryptedData) {
            throw new \RuntimeException('Data encryption failed.');
        }

        return base64_encode($encryptedData . $tag);
    }

    private function randomInt(): int
    {
        return random_int(0, $this->maxNumber);
    }
}
