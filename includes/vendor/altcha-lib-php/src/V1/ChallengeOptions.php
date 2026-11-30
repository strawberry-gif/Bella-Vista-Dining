<?php

namespace AltchaOrg\Altcha\V1;

use AltchaOrg\Altcha\V1\Hasher\Algorithm;


class ChallengeOptions extends BaseChallengeOptions
{
    private const DEFAULT_SALT_LENGTH = 12;

    
    public function __construct(
        Algorithm $algorithm = Algorithm::SHA256,
        int $maxNumber = self::DEFAULT_MAX_NUMBER,
        ?\DateTimeInterface $expires = null,
        array $params = [],
        int $saltLength = self::DEFAULT_SALT_LENGTH,
    ) {
        parent::__construct(
            $algorithm,
            $maxNumber,
            $expires,
            bin2hex(self::randomBytes($saltLength)),
            self::randomInt($maxNumber),
            $params
        );
    }

    private static function randomInt(int $max): int
    {
        return random_int(0, $max);
    }

    
    private static function randomBytes(int $length): string
    {
        return random_bytes($length);
    }
}
