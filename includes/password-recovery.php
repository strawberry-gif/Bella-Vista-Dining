<?php


const RECOVERY_CODE_TTL_MIN      = 20;     
const RECOVERY_PENDING_TTL_DAYS  = 7;      
const RECOVERY_REQUEST_IP_MAX    = 5;      
const RECOVERY_REQUEST_IP_WINDOW = 15;     
const RECOVERY_REDEEM_IP_MAX     = 10;     
const RECOVERY_REDEEM_IP_WINDOW  = 15;     
const RECOVERY_ACCOUNT_COOLDOWN  = 10;     
const RECOVERY_CODE_MAX_FAILS    = 5;      
const RECOVERY_ALPHABET          = 'ABCDEFGHJKMNPQRSTUVWXYZ23456789';
const RECOVERY_SELECTOR_LEN      = 6;
const RECOVERY_SECRET_LEN        = 10;
const RECOVERY_METHODS = [
    'in_person'        => 'In person, at the restaurant',
    'trusted_channel'  => 'Trusted channel already on file (e.g. known phone number)',
    'other_documented' => 'Another documented verification process',
];


function recovery_ready(): bool {
    static $ok = null;
    if ($ok !== null) {
        return $ok;
    }
    global $pdo;
    try {
        $pdo->query('SELECT 1 FROM password_recovery_requests LIMIT 1')->fetchColumn();
        $ok = true;
    } catch (Throwable $e) {
        $ok = false;
    }
    return $ok;
}

function recovery_ip(): string {
    return altcha_client_ip();
}



function recovery_throttled(string $action, int $max, int $windowMinutes): bool {
    global $pdo;
    try {
        $stmt = $pdo->prepare(
            "SELECT COUNT(*) FROM activity_logs
             WHERE action = :a AND details LIKE :d
               AND created_at > NOW() - INTERVAL " . (int) $windowMinutes . " MINUTE"
        );
        $stmt->execute([':a' => $action, ':d' => 'ip=' . recovery_ip() . ' %']);
        return (int) $stmt->fetchColumn() >= $max;
    } catch (Throwable $e) {
        error_log('[recovery] throttle lookup failed: ' . $e->getMessage());
        return false;
    }
}

function recovery_throttle_hit(string $action, string $note = 'attempt'): void {
    log_activity($action, 'ip=' . recovery_ip() . ' ' . $note, null);
}




function recovery_event(int $requestId, ?int $actorId, string $event, ?string $note = null): void {
    global $pdo;
    $stmt = $pdo->prepare(
        "INSERT INTO password_recovery_events (request_id, actor_user_id, event, note, ip_address)
         VALUES (?, ?, ?, ?, ?)"
    );
    $stmt->execute([$requestId, $actorId, $event, $note !== null ? mb_substr($note, 0, 500) : null, recovery_ip()]);
}




function recovery_expire_stale(): void {
    global $pdo;
    try {
        $ids = $pdo->query(
            "SELECT r.id FROM password_recovery_requests r
              WHERE r.is_open = 1
                AND ( (r.status = 'pending' AND r.requested_at < NOW() - INTERVAL " . (int) RECOVERY_PENDING_TTL_DAYS . " DAY)
                   OR (r.status = 'approved' AND NOT EXISTS (
                         SELECT 1 FROM password_recovery_codes c
                          WHERE c.request_id = r.id AND c.used_at IS NULL AND c.invalidated_at IS NULL AND c.expires_at > NOW())) )
              LIMIT 100"
        )->fetchAll(PDO::FETCH_COLUMN);

        foreach ($ids as $id) {
            $id = (int) $id;
            $upd = $pdo->prepare(
                "UPDATE password_recovery_requests SET status = 'expired', is_open = NULL
                  WHERE id = ? AND is_open = 1 AND status IN ('pending','approved')"
            );
            $upd->execute([$id]);
            if ($upd->rowCount() > 0) {
                $pdo->prepare(
                    "UPDATE password_recovery_codes SET invalidated_at = NOW()
                      WHERE request_id = ? AND used_at IS NULL AND invalidated_at IS NULL"
                )->execute([$id]);
                recovery_event($id, null, 'expired', 'Request or recovery code expired unused.');
            }
        }
    } catch (Throwable $e) {
        error_log('[recovery] expire sweep failed: ' . $e->getMessage());
    }
}



function recovery_find_user(string $identifier): ?array {
    global $pdo;
    $stmt = $pdo->prepare(
        "SELECT id, name, email, username, role, is_active FROM users
          WHERE LOWER(email) = LOWER(?) OR LOWER(username) = LOWER(?)
          LIMIT 1"
    );
    $stmt->execute([$identifier, $identifier]);
    $row = $stmt->fetch();
    return $row ?: null;
}


function recovery_submit_request(string $identifier): void {
    global $pdo;

    recovery_expire_stale();

    $user = recovery_find_user($identifier);
    if (!$user || (int) $user['is_active'] !== 1) {
        return;
    }

    
    $recent = $pdo->prepare(
        "SELECT 1 FROM password_recovery_requests
          WHERE user_id = ? AND requested_at > NOW() - INTERVAL " . (int) RECOVERY_ACCOUNT_COOLDOWN . " MINUTE LIMIT 1"
    );
    $recent->execute([(int) $user['id']]);
    if ($recent->fetchColumn()) {
        return;
    }

    $requestId = 0;
    try {
        $pdo->beginTransaction();
        $ins = $pdo->prepare("INSERT INTO password_recovery_requests (user_id, request_ip) VALUES (?, ?)");
        $ins->execute([(int) $user['id'], recovery_ip()]);
        $requestId = (int) $pdo->lastInsertId();
        recovery_event($requestId, null, 'requested', 'Recovery requested from the sign-in page.');
        $pdo->commit();
    } catch (PDOException $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        if ((string) $e->getCode() === '23000') {
            return;                     
        }
        throw $e;
    }

    log_activity('recovery_requested', 'Password recovery request #' . $requestId, (int) $user['id']);
}



function recovery_random_string(int $length): string {
    $max = strlen(RECOVERY_ALPHABET) - 1;
    $out = '';
    for ($i = 0; $i < $length; $i++) {
        $out .= RECOVERY_ALPHABET[random_int(0, $max)];
    }
    return $out;
}

function recovery_format_code(string $selector, string $secret): string {
    return $selector . '-' . substr($secret, 0, 5) . '-' . substr($secret, 5);
}


function recovery_parse_code(string $input): ?array {
    $clean = strtoupper((string) preg_replace('/[^A-Za-z0-9]/', '', $input));
    if (strlen($clean) !== RECOVERY_SELECTOR_LEN + RECOVERY_SECRET_LEN) {
        return null;
    }
    if (!preg_match('/\A[' . RECOVERY_ALPHABET . ']+\z/', $clean)) {
        return null;
    }
    return [substr($clean, 0, RECOVERY_SELECTOR_LEN), substr($clean, RECOVERY_SELECTOR_LEN)];
}


function recovery_password_error(string $password, string $confirm): ?string {
    if (strlen($password) < 8) {
        return 'Password must be at least 8 characters.';
    }
    if (strlen($password) > 128) {
        return 'Password is too long (max 128 characters).';
    }
    if (!preg_match('/[A-Za-z]/', $password) || !preg_match('/\d/', $password)) {
        return 'Password must contain at least one letter and one number.';
    }
    if ($password !== $confirm) {
        return 'Passwords do not match.';
    }
    return null;
}




function recovery_issue(int $requestId, int $adminId, string $method, string $notes, bool $reissue = false): array {
    global $pdo;

    $fail = static function (string $message): array {
        return ['ok' => false, 'error' => $message, 'code' => '', 'user_name' => ''];
    };

    if (!isset(RECOVERY_METHODS[$method])) {
        return $fail('Choose how you verified the person\'s identity.');
    }
    $notes = trim($notes);
    if (mb_strlen($notes) < 10) {
        return $fail('Describe how you verified the person (at least 10 characters).');
    }
    if (mb_strlen($notes) > 400) {
        return $fail('Verification notes are too long (max 400 characters).');
    }

    try {
        $pdo->beginTransaction();

        $stop = static function (string $message) use ($pdo, $fail): array {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            return $fail($message);
        };

        $a = $pdo->prepare("SELECT id, role, is_active FROM users WHERE id = ? LIMIT 1");
        $a->execute([$adminId]);
        $admin = $a->fetch();
        if (!$admin || $admin['role'] !== 'admin' || (int) $admin['is_active'] !== 1) {
            return $stop('Only an active administrator can approve recovery requests.');
        }

        $r = $pdo->prepare(
            "SELECT r.id, r.user_id, r.status, u.name AS user_name, u.is_active AS user_active
               FROM password_recovery_requests r
               JOIN users u ON u.id = r.user_id
              WHERE r.id = ? LIMIT 1 FOR UPDATE"
        );
        $r->execute([$requestId]);
        $req = $r->fetch();
        if (!$req) {
            return $stop('That request was not found.');
        }
        if ((int) $req['user_id'] === $adminId) {
            return $stop('You cannot approve your own recovery request. Another administrator must do it.');
        }
        $expected = $reissue ? 'approved' : 'pending';
        if ($req['status'] !== $expected) {
            return $stop('This request is no longer ' . $expected . '. Reload the page.');
        }
        if ((int) $req['user_active'] !== 1) {
            return $stop('This account is deactivated, so it cannot be recovered.');
        }

        
        $pdo->prepare(
            "UPDATE password_recovery_codes SET invalidated_at = NOW()
              WHERE request_id = ? AND used_at IS NULL AND invalidated_at IS NULL"
        )->execute([$requestId]);

        $secret   = recovery_random_string(RECOVERY_SECRET_LEN);
        $hash     = password_hash($secret, PASSWORD_DEFAULT);
        $selector = '';
        $stored   = false;
        for ($try = 0; $try < 5 && !$stored; $try++) {
            $selector = recovery_random_string(RECOVERY_SELECTOR_LEN);
            try {
                $pdo->prepare(
                    "INSERT INTO password_recovery_codes (request_id, user_id, selector, code_hash, issued_by, expires_at)
                     VALUES (?, ?, ?, ?, ?, NOW() + INTERVAL " . (int) RECOVERY_CODE_TTL_MIN . " MINUTE)"
                )->execute([$requestId, (int) $req['user_id'], $selector, $hash, $adminId]);
                $stored = true;
            } catch (PDOException $e) {
                if ((string) $e->getCode() !== '23000') {
                    throw $e;           
                }
            }
        }
        if (!$stored) {
            throw new RuntimeException('Could not allocate a unique recovery code.');
        }

        $pdo->prepare(
            "UPDATE password_recovery_requests
                SET status = 'approved', reviewed_by = ?, reviewed_at = NOW(),
                    verification_method = ?, verification_notes = ?, decision_note = NULL
              WHERE id = ?"
        )->execute([$adminId, $method, $notes, $requestId]);

        recovery_event($requestId, $adminId, $reissue ? 'code_reissued' : 'approved',
            'Identity verified: ' . RECOVERY_METHODS[$method] . '. ' . $notes);

        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log('[recovery] issue failed: ' . $e->getMessage());
        return $fail('Could not create the recovery code. Nothing was changed.');
    }

    log_activity($reissue ? 'recovery_code_reissued' : 'recovery_approved',
        'Recovery request #' . $requestId . ' (code valid ' . RECOVERY_CODE_TTL_MIN . ' min)', $adminId);

    return ['ok' => true, 'error' => '', 'code' => recovery_format_code($selector, $secret), 'user_name' => (string) $req['user_name']];
}


function recovery_reject(int $requestId, int $adminId, string $reason): array {
    global $pdo;

    $reason = trim($reason);
    if (mb_strlen($reason) < 3) {
        return ['ok' => false, 'error' => 'Please give a short reason.'];
    }
    if (mb_strlen($reason) > 400) {
        return ['ok' => false, 'error' => 'The reason is too long (max 400 characters).'];
    }

    try {
        $pdo->beginTransaction();

        $stop = static function (string $message) use ($pdo): array {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            return ['ok' => false, 'error' => $message];
        };

        $a = $pdo->prepare("SELECT role, is_active FROM users WHERE id = ? LIMIT 1");
        $a->execute([$adminId]);
        $admin = $a->fetch();
        if (!$admin || $admin['role'] !== 'admin' || (int) $admin['is_active'] !== 1) {
            return $stop('Only an active administrator can review recovery requests.');
        }

        $r = $pdo->prepare("SELECT id, user_id, status FROM password_recovery_requests WHERE id = ? LIMIT 1 FOR UPDATE");
        $r->execute([$requestId]);
        $req = $r->fetch();
        if (!$req) {
            return $stop('That request was not found.');
        }
        if ((int) $req['user_id'] === $adminId) {
            return $stop('You cannot review your own recovery request. Another administrator must do it.');
        }
        if (!in_array($req['status'], ['pending', 'approved'], true)) {
            return $stop('This request is already closed. Reload the page.');
        }

        $pdo->prepare(
            "UPDATE password_recovery_codes SET invalidated_at = NOW()
              WHERE request_id = ? AND used_at IS NULL AND invalidated_at IS NULL"
        )->execute([$requestId]);

        $pdo->prepare(
            "UPDATE password_recovery_requests
                SET status = 'rejected', is_open = NULL, reviewed_by = ?, reviewed_at = NOW(), decision_note = ?
              WHERE id = ?"
        )->execute([$adminId, $reason, $requestId]);

        recovery_event($requestId, $adminId, $req['status'] === 'approved' ? 'revoked' : 'rejected', $reason);

        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log('[recovery] reject failed: ' . $e->getMessage());
        return ['ok' => false, 'error' => 'Could not update the request. Nothing was changed.'];
    }

    log_activity('recovery_rejected', 'Recovery request #' . $requestId . ' closed by admin', $adminId);
    return ['ok' => true, 'error' => ''];
}




function recovery_set_password(int $userId, string $hash): void {
    global $pdo;
    try {
        $pdo->prepare("UPDATE users SET password = ?, password_changed_at = NOW() WHERE id = ?")->execute([$hash, $userId]);
    } catch (PDOException $e) {
        if (stripos($e->getMessage(), 'password_changed_at') === false) {
            throw $e;
        }
        $pdo->prepare("UPDATE users SET password = ? WHERE id = ?")->execute([$hash, $userId]);   
    }
}


function recovery_redeem(string $codeInput, string $newPassword): array {
    global $pdo;

    $generic = 'That recovery code is not valid or has expired. Ask an administrator for a new one.';
    $fail = static function (string $message): array {
        return ['ok' => false, 'error' => $message];
    };

    $parsed = recovery_parse_code($codeInput);
    if ($parsed === null) {
        return $fail($generic);
    }
    [$selector, $secret] = $parsed;

    recovery_expire_stale();

    try {
        $pdo->beginTransaction();

        $stmt = $pdo->prepare(
            "SELECT c.id AS code_id, c.request_id, c.user_id, c.code_hash, c.used_at, c.invalidated_at, c.failed_attempts,
                    (c.expires_at > NOW()) AS live, r.status AS req_status, u.is_active AS user_active
               FROM password_recovery_codes c
               JOIN password_recovery_requests r ON r.id = c.request_id
               JOIN users u ON u.id = c.user_id
              WHERE c.selector = ? LIMIT 1 FOR UPDATE"
        );
        $stmt->execute([$selector]);
        $row = $stmt->fetch();

        if (!$row
            || $row['used_at'] !== null
            || $row['invalidated_at'] !== null
            || $row['req_status'] !== 'approved'
            || (int) $row['live'] !== 1
            || (int) $row['user_active'] !== 1
            || (int) $row['failed_attempts'] >= RECOVERY_CODE_MAX_FAILS) {
            $pdo->rollBack();
            return $fail($generic);
        }

        $codeId    = (int) $row['code_id'];
        $requestId = (int) $row['request_id'];
        $userId    = (int) $row['user_id'];

        if (!password_verify($secret, (string) $row['code_hash'])) {
            $fails  = (int) $row['failed_attempts'] + 1;
            $locked = $fails >= RECOVERY_CODE_MAX_FAILS;
            $pdo->prepare(
                "UPDATE password_recovery_codes SET failed_attempts = ?, invalidated_at = IF(?, NOW(), NULL) WHERE id = ?"
            )->execute([$fails, $locked ? 1 : 0, $codeId]);
            if ($locked) {
                $pdo->prepare(
                    "UPDATE password_recovery_requests SET status = 'expired', is_open = NULL WHERE id = ?"
                )->execute([$requestId]);
                recovery_event($requestId, null, 'code_locked', 'Code locked after ' . RECOVERY_CODE_MAX_FAILS . ' wrong attempts.');
            } else {
                recovery_event($requestId, null, 'code_failed', 'Wrong code entered (' . $fails . ' of ' . RECOVERY_CODE_MAX_FAILS . ').');
            }
            $pdo->commit();
            return $fail($generic);
        }

        
        recovery_set_password($userId, password_hash($newPassword, PASSWORD_DEFAULT));

        $used = $pdo->prepare("UPDATE password_recovery_codes SET used_at = NOW() WHERE id = ? AND used_at IS NULL AND invalidated_at IS NULL");
        $used->execute([$codeId]);
        if ($used->rowCount() !== 1) {
            $pdo->rollBack();
            return $fail($generic);
        }

        $pdo->prepare(
            "UPDATE password_recovery_requests SET status = 'completed', is_open = NULL, completed_at = NOW() WHERE id = ?"
        )->execute([$requestId]);

        recovery_event($requestId, $userId, 'completed', 'Password changed with a one-time recovery code.');
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log('[recovery] redeem failed: ' . $e->getMessage());
        return $fail('The password could not be reset right now. Please try again, or ask an administrator.');
    }

    log_activity('recovery_completed', 'Password reset through recovery request #' . $requestId, $userId);
    return ['ok' => true, 'error' => ''];
}



function recovery_pending_count(): int {
    global $pdo;
    try {
        return (int) $pdo->query("SELECT COUNT(*) FROM password_recovery_requests WHERE status = 'pending'")->fetchColumn();
    } catch (Throwable $e) {
        return 0;               
    }
}


function recovery_status_counts(): array {
    global $pdo;
    $out = ['pending' => 0, 'approved' => 0, 'rejected' => 0, 'completed' => 0, 'expired' => 0];
    foreach ($pdo->query("SELECT status, COUNT(*) AS n FROM password_recovery_requests GROUP BY status")->fetchAll() as $r) {
        $out[$r['status']] = (int) $r['n'];
    }
    return $out;
}


function recovery_list(string $status, int $limit, int $offset): array {
    global $pdo;
    $where  = '';
    $params = [];
    if (in_array($status, ['pending', 'approved', 'rejected', 'completed', 'expired'], true)) {
        $where    = 'WHERE r.status = ?';
        $params[] = $status;
    }
    $stmt = $pdo->prepare(
        "SELECT r.*, u.name AS user_name, u.email AS user_email, u.username AS user_username, u.role AS user_role,
                u.contact_number AS user_contact, u.is_active AS user_active, rv.name AS reviewer_name,
                c.expires_at AS code_expires_at, c.used_at AS code_used_at, c.invalidated_at AS code_invalidated_at,
                c.failed_attempts AS code_failed_attempts,
                (c.expires_at > NOW()) AS code_live
           FROM password_recovery_requests r
           JOIN users u ON u.id = r.user_id
           LEFT JOIN users rv ON rv.id = r.reviewed_by
           LEFT JOIN password_recovery_codes c ON c.id = (SELECT MAX(c2.id) FROM password_recovery_codes c2 WHERE c2.request_id = r.id)
           $where
          ORDER BY r.requested_at DESC, r.id DESC
          LIMIT " . max(1, (int) $limit) . " OFFSET " . max(0, (int) $offset)
    );
    $stmt->execute($params);
    return $stmt->fetchAll();
}

function recovery_count(string $status): int {
    global $pdo;
    if (in_array($status, ['pending', 'approved', 'rejected', 'completed', 'expired'], true)) {
        $stmt = $pdo->prepare("SELECT COUNT(*) FROM password_recovery_requests WHERE status = ?");
        $stmt->execute([$status]);
        return (int) $stmt->fetchColumn();
    }
    return (int) $pdo->query("SELECT COUNT(*) FROM password_recovery_requests")->fetchColumn();
}

function recovery_get(int $id): ?array {
    foreach (recovery_list_one($id) as $row) {
        return $row;
    }
    return null;
}

function recovery_list_one(int $id): array {
    global $pdo;
    $stmt = $pdo->prepare(
        "SELECT r.*, u.name AS user_name, u.email AS user_email, u.username AS user_username, u.role AS user_role,
                u.contact_number AS user_contact, u.is_active AS user_active, rv.name AS reviewer_name,
                c.expires_at AS code_expires_at, c.used_at AS code_used_at, c.invalidated_at AS code_invalidated_at,
                c.failed_attempts AS code_failed_attempts,
                (c.expires_at > NOW()) AS code_live
           FROM password_recovery_requests r
           JOIN users u ON u.id = r.user_id
           LEFT JOIN users rv ON rv.id = r.reviewed_by
           LEFT JOIN password_recovery_codes c ON c.id = (SELECT MAX(c2.id) FROM password_recovery_codes c2 WHERE c2.request_id = r.id)
          WHERE r.id = ? LIMIT 1"
    );
    $stmt->execute([$id]);
    return $stmt->fetchAll();
}

function recovery_events(int $requestId): array {
    global $pdo;
    $stmt = $pdo->prepare(
        "SELECT e.event, e.note, e.ip_address, e.created_at, a.name AS actor_name, a.role AS actor_role
           FROM password_recovery_events e
           LEFT JOIN users a ON a.id = e.actor_user_id
          WHERE e.request_id = ?
          ORDER BY e.id ASC"
    );
    $stmt->execute([$requestId]);
    return $stmt->fetchAll();
}
