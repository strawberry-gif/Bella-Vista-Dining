<?php

require_once __DIR__ . '/functions.php';

const TABLE_REQUEST_TYPES        = ['assistance' => 'Call a team member', 'water' => 'Water / refill', 'bill' => 'Bring the bill', 'other' => 'Something else'];
const TABLE_REQUEST_MAX_OPEN     = 4;    
const TABLE_REQUEST_REPEAT_SECS  = 90;   
const TABLE_REQUEST_CLIENT_HOUR  = 8;    

function table_qr_valid_token(string $t): bool {
    return (bool) preg_match('/^[a-f0-9]{32}$/', $t);
}


function table_qr_ensure_tokens(): int {
    global $pdo;
    $ids = $pdo->query("SELECT id FROM tables WHERE qr_token IS NULL")->fetchAll(PDO::FETCH_COLUMN);
    $n = 0;
    $upd = $pdo->prepare("UPDATE tables SET qr_token = ? WHERE id = ? AND qr_token IS NULL");
    foreach ($ids as $id) {
        $upd->execute([bin2hex(random_bytes(16)), (int) $id]);
        $n += $upd->rowCount();
    }
    return $n;
}


function table_qr_rotate(int $tableId): bool {
    global $pdo;
    $upd = $pdo->prepare("UPDATE tables SET qr_token = ? WHERE id = ?");
    $upd->execute([bin2hex(random_bytes(16)), $tableId]);
    return $upd->rowCount() > 0;
}


function table_qr_host_is_loopback(string $host): bool {
    $host = trim($host);
    if (preg_match('/^\[(.*)\](?::\d+)?$/', $host, $m)) {
        $h = strtolower($m[1]);                                      
    } else {
        $h = strtolower(preg_replace('/:\d+$/', '', $host) ?? '');   
    }
    return $h === '' || $h === 'localhost' || $h === '::1' || strpos($h, '127.') === 0;
}


function table_qr_configured_base(): string {
    $v = rtrim(trim((string) get_setting('public_base_url', '')), '/');
    if ($v !== '' && preg_match('#^https?://[A-Za-z0-9.\-]+(:\d{1,5})?(/[A-Za-z0-9._~\-/]*)?$#', $v)) {
        return $v;
    }
    return '';
}


function table_qr_lan_ip(): string {
    static $ip = null;
    if ($ip !== null) {
        return $ip;
    }
    $ip = '';
    $found = '';
    if (function_exists('stream_socket_client')) {
        $sock = @stream_socket_client('udp://203.0.113.1:53', $errno, $errstr, 1);
        if ($sock) {
            $name = (string) @stream_socket_get_name($sock, false);
            @fclose($sock);
            $found = preg_replace('/:\d+$/', '', $name) ?? '';
        }
    }
    if ($found === '' || !filter_var($found, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
        $guess = @gethostbyname((string) @gethostname());
        $found = is_string($guess) ? $guess : '';
    }
    if (filter_var($found, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)
        && strpos($found, '127.') !== 0
        && strpos($found, '169.254.') !== 0
        && $found !== '0.0.0.0') {
        $ip = $found;
    }
    return $ip;
}


function table_qr_lan_base(): string {
    $ip = table_qr_lan_ip();
    if ($ip === '') {
        return '';
    }
    $port = (int) ($_SERVER['SERVER_PORT'] ?? 80);
    $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || $port === 443;
    $suffix = '';
    if ($port > 0 && $port !== 80 && $port !== 443) {
        $suffix = ':' . $port;
    }
    return ($https ? 'https://' : 'http://') . $ip . $suffix . BASE_URL;
}


function table_qr_is_phone_reachable(): bool {
    if (table_qr_configured_base() !== '') {
        return true;
    }
    if (!table_qr_host_is_loopback($_SERVER['HTTP_HOST'] ?? 'localhost')) {
        return true;
    }
    return table_qr_lan_base() !== '';
}


function table_qr_loopback_warning(): string {
    if (table_qr_configured_base() !== '') {
        return '';
    }
    $host = $_SERVER['HTTP_HOST'] ?? 'localhost';
    if (!table_qr_host_is_loopback($host)) {
        return '';
    }
    $lan = table_qr_lan_base();
    if ($lan !== '') {
        return '';
    }
    return 'These codes point to "' . $host . '", which only works on this computer, and no network address could be detected. '
         . 'Open this page using the computer\'s network address (for example http://192.168.1.20'
         . BASE_URL . '/admin/table-qr.php) or set "Public site address" in Settings, then reprint.';
}

function table_qr_site_url(): string {
    $configured = table_qr_configured_base();
    if ($configured !== '') {
        return $configured;
    }
    if (table_qr_host_is_loopback($_SERVER['HTTP_HOST'] ?? 'localhost')) {
        $lan = table_qr_lan_base();
        if ($lan !== '') {
            return $lan;
        }
    }
    $https  = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || (($_SERVER['SERVER_PORT'] ?? null) == 443);
    $host   = $_SERVER['HTTP_HOST'] ?? 'localhost';
    if (!preg_match('/^[A-Za-z0-9.\-:\[\]]+$/', $host)) {
        $host = 'localhost';
    }
    return ($https ? 'https://' : 'http://') . $host . BASE_URL;
}

function table_qr_url(string $token): string {
    return table_qr_site_url() . '/table.php?t=' . $token;
}


function reservation_qr_payload(string $qrCode): string {
    if (!table_qr_is_phone_reachable()) {
        return $qrCode;
    }
    return table_qr_site_url() . '/staff/check-in.php?code=' . $qrCode;
}


function reservation_qr_extract_token(string $text): string {
    $text = strtolower(trim($text));
    if (preg_match('/[?&]code=([a-f0-9]{32})(?![a-f0-9])/', $text, $m)) {
        return $m[1];
    }
    return $text;
}

function table_by_qr_token(string $token): ?array {
    global $pdo;
    if (!table_qr_valid_token($token)) {
        return null;
    }
    $stmt = $pdo->prepare("SELECT id, table_number, table_type, capacity, is_active FROM tables WHERE qr_token = ? LIMIT 1");
    $stmt->execute([$token]);
    $row = $stmt->fetch();
    return $row ?: null;
}

function table_request_client_hash(): string {
    global $DB_NAME, $DB_USER;
    $ip = $_SERVER['REMOTE_ADDR'] ?? 'cli';
    return hash_hmac('sha256', $ip, 'bv-table-request|' . ($DB_NAME ?? '') . '|' . ($DB_USER ?? '') . '|' . __DIR__);
}


function table_request_create(int $tableId, string $type, string $note): array {
    global $pdo;

    if (!isset(TABLE_REQUEST_TYPES[$type])) {
        return ['ok' => false, 'error' => 'Unknown request type.'];
    }
    $note = trim(preg_replace('/[\x00-\x1F\x7F]/u', ' ', $note) ?? '');
    if (mb_strlen($note) > 200) {
        return ['ok' => false, 'error' => 'Please keep the note under 200 characters.'];
    }

    $hash = table_request_client_hash();

    $stmt = $pdo->prepare("SELECT COUNT(*) FROM table_requests WHERE client_hash = ? AND created_at > (NOW() - INTERVAL 1 HOUR)");
    $stmt->execute([$hash]);
    if ((int) $stmt->fetchColumn() >= TABLE_REQUEST_CLIENT_HOUR) {
        return ['ok' => false, 'error' => 'Too many requests from this device. Please wave to a team member instead.'];
    }

    $stmt = $pdo->prepare("SELECT COUNT(*) FROM table_requests WHERE table_id = ? AND status = 'open'");
    $stmt->execute([$tableId]);
    if ((int) $stmt->fetchColumn() >= TABLE_REQUEST_MAX_OPEN) {
        return ['ok' => false, 'error' => 'The team has already been notified for this table. Someone will be with you shortly.'];
    }

    $stmt = $pdo->prepare("SELECT COUNT(*) FROM table_requests WHERE table_id = ? AND request_type = ? AND status = 'open' AND created_at > (NOW() - INTERVAL " . (int) TABLE_REQUEST_REPEAT_SECS . " SECOND)");
    $stmt->execute([$tableId, $type]);
    if ((int) $stmt->fetchColumn() > 0) {
        return ['ok' => false, 'error' => 'That request was just sent. Someone is on the way.'];
    }

    $ins = $pdo->prepare("INSERT INTO table_requests (table_id, request_type, note, client_hash) VALUES (?, ?, ?, ?)");
    $ins->execute([$tableId, $type, $note !== '' ? $note : null, $hash]);
    $requestId = (int) $pdo->lastInsertId();

    
    try {
        require_once __DIR__ . '/notifications.php';
        $tn = $pdo->prepare("SELECT table_number FROM tables WHERE id = ?");
        $tn->execute([$tableId]);
        $tableNumber = (string) $tn->fetchColumn();
        $label = TABLE_REQUEST_TYPES[$type] ?? 'Service request';
        notify_roles(
            ['staff', 'manager', 'admin'],
            'table_request',
            'Table ' . $tableNumber . ': ' . $label,
            $note !== '' ? $note : 'A guest at table ' . $tableNumber . ' needs assistance.',
            BASE_URL . '/notifications.php',
            'table_request',
            $requestId,
            'table_request:' . $requestId
        );
    } catch (Throwable $e) {
        error_log('table request notification failed: ' . $e->getMessage());
    }

    return ['ok' => true, 'id' => $requestId];
}


function table_requests_active_by_table(): array {
    global $pdo;
    try {
        $rows = $pdo->query("
            SELECT id, table_id, request_type, note, status, created_at
              FROM table_requests
             WHERE status IN ('open','acknowledged')
             ORDER BY created_at ASC
        ")->fetchAll();
    } catch (Throwable $e) {
        return [];
    }
    $by = [];
    foreach ($rows as $r) {
        $by[(int) $r['table_id']][] = [
            'id'    => (int) $r['id'],
            'type'  => $r['request_type'],
            'label' => TABLE_REQUEST_TYPES[$r['request_type']] ?? $r['request_type'],
            'note'  => (string) ($r['note'] ?? ''),
            'status'=> $r['status'],
            'at'    => substr($r['created_at'], 11, 5),
        ];
    }
    return $by;
}

function table_request_set_status(int $requestId, string $status, int $userId): bool {
    global $pdo;
    if (!in_array($status, ['acknowledged', 'done'], true)) {
        return false;
    }
    $stmt = $pdo->prepare("UPDATE table_requests SET status = ?, handled_by = ?, handled_at = NOW() WHERE id = ? AND status <> 'done'");
    $stmt->execute([$status, $userId, $requestId]);
    return $stmt->rowCount() > 0;
}
