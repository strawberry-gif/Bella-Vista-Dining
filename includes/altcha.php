<?php


const ALTCHA_ALGORITHM      = 'PBKDF2/SHA-256';
const ALTCHA_PAYLOAD_MAX    = 8192;   
const ALTCHA_PENDING_MAX    = 10;     
const ALTCHA_FAIL_MAX       = 10;     
const ALTCHA_FAIL_WINDOW    = 15;     
const ALTCHA_ISSUE_MAX      = 20;     
const ALTCHA_REUSE_MIN_LEFT = 120;    

spl_autoload_register(static function (string $class): void {
    $prefix = 'AltchaOrg\\Altcha\\';
    if (strncmp($class, $prefix, strlen($prefix)) !== 0) {
        return;
    }
    $file = __DIR__ . '/vendor/altcha-lib-php/src/' . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
    if (is_file($file)) {
        require_once $file;
    }
});


function altcha_config(): array {
    static $cfg = null;
    if ($cfg !== null) {
        return $cfg;
    }

    $secret = (string) (getenv('BV_ALTCHA_SECRET') ?: '');
    $local  = [];
    $file   = __DIR__ . '/../config/altcha.local.php';

    $loadLocal = static function (string $f): array {
        try {
            $r = (static function (string $f) { return include $f; })($f);
            return is_array($r) ? $r : [];
        } catch (Throwable $e) {            
            return [];
        }
    };

    if (is_file($file)) {
        $local = $loadLocal($file);
    }

    
    $usable = static function (string $s): bool {
        $s = trim($s);
        return strlen($s) >= 32 && stripos($s, 'CHANGE') !== 0 && stripos($s, 'YOUR_') !== 0;
    };

    if (!$usable($secret)) {
        $secret = (string) ($local['hmac_secret'] ?? '');
    }

    if (!$usable($secret) && !is_file($file)) {
        
        $new = bin2hex(random_bytes(32));
        $fh  = @fopen($file, 'x');
        if ($fh !== false) {
            $body = "<?php\n// Generated automatically on first use. Keep it private: it signs the CAPTCHA challenges.\n"
                  . "// Deleting this file simply makes a new secret (challenges that are open at that moment stop working).\n"
                  . "return [\n    'hmac_secret' => '" . $new . "',\n];\n";
            $ok = fwrite($fh, $body) === strlen($body);
            fclose($fh);
            if ($ok) {
                @chmod($file, 0600);
                $secret = $new;
                $local  = [];
            } else {
                @unlink($file);
                error_log('[altcha] Could not write config/altcha.local.php.');
            }
        } else {
            error_log('[altcha] config/altcha.local.php cannot be created; set BV_ALTCHA_SECRET or make config/ writable.');
        }
    }

    $secret = trim($secret);
    if (!$usable($secret)) {
        $secret = '';
    }

    $int = static function ($v, int $def, int $min, int $max): int {
        return is_numeric($v) ? max($min, min($max, (int) $v)) : $def;
    };

    
    
    
    
    
    
    $cMin = $int($local['counter_min'] ?? null, 300, 1, 100000);
    $cMax = $int($local['counter_max'] ?? null, 1200, $cMin, 200000);

    $cfg = [
        'secret'      => $secret,
        'ttl'         => $int($local['ttl'] ?? null, 600, 60, 3600),     
        'cost'        => $int($local['cost'] ?? null, 2000, 100, 50000), 
        'counter_min' => $cMin,
        'counter_max' => $cMax,
    ];
    return $cfg;
}

function altcha_enabled(): bool {
    return altcha_config()['secret'] !== '';
}

function altcha_engine(): \AltchaOrg\Altcha\Altcha {
    return new \AltchaOrg\Altcha\Altcha(hmacSignatureSecret: altcha_config()['secret']);
}

function altcha_challenge_url(): string {
    return BASE_URL . '/api/altcha-challenge.php';
}


function altcha_pending_prune(): void {
    $now = time();
    $list = $_SESSION['altcha_pending'] ?? [];
    if (!is_array($list)) {
        $list = [];
    }
    foreach ($list as $k => $exp) {
        if (!is_int($exp) || $exp < $now) {
            unset($list[$k]);
        }
    }
    while (count($list) >= ALTCHA_PENDING_MAX) {   
        reset($list);
        unset($list[key($list)]);
    }
    $_SESSION['altcha_pending'] = $list;
}


function altcha_issue_allowed(): bool {
    $now  = time();
    $list = $_SESSION['altcha_issued'] ?? [];
    $list = is_array($list) ? array_values(array_filter($list, static fn ($t) => is_int($t) && $t > $now - 60)) : [];
    if (count($list) >= ALTCHA_ISSUE_MAX) {
        $_SESSION['altcha_issued'] = $list;
        return false;
    }
    $list[] = $now;
    $_SESSION['altcha_issued'] = $list;
    return true;
}


function altcha_issue_challenge(): array {
    $c   = altcha_config();
    $now = time();

    
    
    $last = $_SESSION['altcha_last'] ?? null;
    if (is_array($last) && is_int($last['exp'] ?? null) && is_array($last['challenge'] ?? null)
        && ($last['exp'] - $now) > ALTCHA_REUSE_MIN_LEFT) {
        $key = hash('sha256', (string) ($last['challenge']['signature'] ?? ''));
        if (isset($_SESSION['altcha_pending'][$key])) {
            return $last['challenge'];
        }
    }

    $expires = $now + $c['ttl'];

    $challenge = altcha_engine()->createChallenge(new \AltchaOrg\Altcha\CreateChallengeOptions(
        algorithm: new \AltchaOrg\Altcha\Algorithm\Pbkdf2(),
        cost:      $c['cost'],
        counter:   random_int($c['counter_min'], $c['counter_max']),
        expiresAt: $expires,
    ));

    $arr = $challenge->toArray();
    if (empty($arr['signature'])) {
        throw new RuntimeException('ALTCHA challenge was not signed.');
    }

    altcha_pending_prune();
    $_SESSION['altcha_pending'][hash('sha256', (string) $arr['signature'])] = $expires;
    $_SESSION['altcha_last'] = ['exp' => $expires, 'challenge' => $arr];
    return $arr;
}


function altcha_verify(string $payload): array {
    $fail = static function (string $code, string $message): array {
        return ['ok' => false, 'message' => $message, 'code' => $code];
    };
    $again = 'The human verification was not valid. Please complete it again.';

    if (!altcha_enabled()) {
        error_log('[altcha] Registration refused: no signing secret available.');
        return $fail('not_configured', 'Registration is temporarily unavailable. Please try again later.');
    }

    $payload = trim($payload);
    if ($payload === '') {
        return $fail('missing', 'Please complete the human verification before creating your account.');
    }
    if (strlen($payload) > ALTCHA_PAYLOAD_MAX || !preg_match('#\A[A-Za-z0-9+/]+={0,2}\z#', $payload)) {
        return $fail('malformed', $again);
    }

    try {
        $parsed = \AltchaOrg\Altcha\Payload::fromBase64($payload);
    } catch (Throwable $e) {
        return $fail('malformed', $again);
    }

    
    $p = $parsed->challenge->parameters;
    if ($p->algorithm !== ALTCHA_ALGORITHM || empty($p->expiresAt)) {
        return $fail('unexpected_parameters', $again);
    }

    try {
        $result = altcha_engine()->verifySolution(new \AltchaOrg\Altcha\VerifySolutionOptions(
            algorithm: new \AltchaOrg\Altcha\Algorithm\Pbkdf2(),
            payload:   $parsed,
        ));
    } catch (Throwable $e) {
        error_log('[altcha] verifySolution threw: ' . $e->getMessage());
        return $fail('malformed', $again);
    }

    if ($result->expired) {
        return $fail('expired', 'The human verification expired. Please complete it again.');
    }
    if (!$result->verified) {
        return $fail($result->invalidSignature ? 'bad_signature' : 'bad_solution', $again);
    }

    
    $key  = hash('sha256', (string) $parsed->challenge->signature);
    $list = $_SESSION['altcha_pending'] ?? [];
    $exp  = is_array($list) ? ($list[$key] ?? null) : null;
    unset($_SESSION['altcha_pending'][$key]);               

    if (!is_int($exp)) {
        return $fail('replayed_or_foreign', 'The human verification expired or was already used. Please complete it again.');
    }
    if ($exp < time()) {
        return $fail('expired', 'The human verification expired. Please complete it again.');
    }

    return ['ok' => true, 'message' => '', 'code' => 'ok'];
}



function altcha_client_ip(): string {
    $ip = (string) ($_SERVER['REMOTE_ADDR'] ?? '');
    return filter_var($ip, FILTER_VALIDATE_IP) ? $ip : '0.0.0.0';
}

function altcha_register_throttled(string $ip): bool {
    global $pdo;
    try {
        $stmt = $pdo->prepare(
            "SELECT COUNT(*) FROM activity_logs
             WHERE action = 'register_captcha_failed'
               AND details LIKE :d
               AND created_at > NOW() - INTERVAL " . ALTCHA_FAIL_WINDOW . " MINUTE"
        );
        $stmt->execute([':d' => 'ip=' . $ip . ' %']);
        return (int) $stmt->fetchColumn() >= ALTCHA_FAIL_MAX;
    } catch (Throwable $e) {
        error_log('[altcha] throttle lookup failed: ' . $e->getMessage());
        return false;       
    }
}

function altcha_log_failure(string $ip, string $code): void {
    log_activity('register_captcha_failed', 'ip=' . $ip . ' reason=' . $code, null);
}
