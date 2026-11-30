<?php


require_once __DIR__ . '/functions.php';
require_once __DIR__ . '/reservation.php';


function expire_overdue_reservations(?int $now = null, ?array $onlyReservationIds = null): array {
    global $pdo;

    $now    = $now ?? time();
    $grace  = (int) get_checkin_grace_minutes();
    $cutoff = date('Y-m-d H:i:s', $now - $grace * 60);

    $params = [$cutoff];
    $idSql  = '';
    if ($onlyReservationIds !== null) {
        $only = array_values(array_unique(array_map('intval', $onlyReservationIds)));
        if (!$only) {
            return ['scanned' => 0, 'expired' => 0, 'no_show' => 0, 'cancelled' => 0, 'errors' => 0];
        }
        $idSql  = ' AND id IN (' . implode(',', array_fill(0, count($only), '?')) . ')';
        $params = array_merge($params, $only);
    }

    $stmt = $pdo->prepare("
        SELECT id FROM reservations
        WHERE status IN ('pending', 'confirmed')
          AND CONCAT(reservation_date, ' ', reservation_time) < ?{$idSql}
        ORDER BY reservation_date ASC, reservation_time ASC, id ASC
        LIMIT 500
    ");
    $stmt->execute($params);
    $ids = $stmt->fetchAll(PDO::FETCH_COLUMN);

    $counts = ['no_show' => 0, 'cancelled' => 0];
    $errors = 0;

    foreach ($ids as $rid) {
        $rid = (int) $rid;
        try {
            $pdo->beginTransaction();
            $lock = $pdo->prepare("SELECT * FROM reservations WHERE id = ? FOR UPDATE");
            $lock->execute([$rid]);
            $res = $lock->fetch();

            $newStatus = $res ? overdue_resolution_status((string) $res['status']) : null;
            if ($newStatus === null || !is_reservation_overdue($res, $now)) {
                $pdo->rollBack();           
                continue;
            }

            $pdo->prepare("UPDATE reservations SET status = ? WHERE id = ?")->execute([$newStatus, $rid]);
            $forfeited = apply_cancellation_effects($pdo, $res, $newStatus, $now);

            if ($newStatus === 'no_show') {
                $note = 'Auto no-show: more than ' . $grace . ' minutes past the reserved time.'
                      . ($forfeited ? ' Reservation fee forfeited.' : '');
            } else {
                $note = 'Auto-cancelled: pending and more than ' . $grace . ' minutes past the reserved time. '
                      . 'Fee not forfeited; paid amounts marked refund due.';
            }
            $pdo->prepare(
                "INSERT INTO reservation_logs (reservation_id, action, performed_by, notes) VALUES (?, ?, NULL, ?)"
            )->execute([$rid, $newStatus, $note]);

            apply_table_side_effect((int) $res['table_id'], $newStatus, (string) $res['reservation_date'], $rid);
            $pdo->commit();

            $tn = $pdo->prepare("SELECT table_number FROM tables WHERE id = ?");
            $tn->execute([(int) $res['table_id']]);
            notify_reservation_event(
                array_merge($res, ['table_number' => (string) $tn->fetchColumn(), 'status' => $newStatus]),
                $newStatus,
                $note
            );

            $counts[$newStatus]++;
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log('expire_overdue_reservations #' . $rid . ': ' . $e->getMessage());
            $errors++;
        }
    }

    $expired = $counts['no_show'] + $counts['cancelled'];
    if ($expired > 0 || $errors > 0) {
        
        
        try {
            $pdo->prepare("INSERT INTO activity_logs (user_id, action, details) VALUES (NULL, 'expire_run', ?)")->execute([
                'Released ' . $expired . ' overdue reservation(s) (' . $counts['no_show'] . ' confirmed -> no_show, '
                . $counts['cancelled'] . ' pending -> cancelled), errors ' . $errors . '.',
            ]);
        } catch (Throwable $e) {
            error_log('expire_run log failed: ' . $e->getMessage());
        }
    }
    return [
        'scanned'   => count($ids),
        'expired'   => $expired,
        'no_show'   => $counts['no_show'],
        'cancelled' => $counts['cancelled'],
        'errors'    => $errors,
    ];
}

const BV_SWEEP_SETTING_KEY = 'overdue_sweep_last_run';   
const BV_SWEEP_INTERVAL    = 60;                         


function overdue_sweep_last_run(): int {
    return (int) get_setting(BV_SWEEP_SETTING_KEY, 0);
}


function record_overdue_sweep(?int $now = null): void {
    global $pdo;
    $now = $now ?? time();
    $pdo->prepare(
        "INSERT INTO settings (setting_key, setting_value) VALUES (?, ?)
         ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)"
    )->execute([BV_SWEEP_SETTING_KEY, (string) $now]);
}


function maybe_expire_overdue(): void {
    global $pdo;
    $now = time();
    if ($now - overdue_sweep_last_run() < BV_SWEEP_INTERVAL) {
        return;
    }
    try {
        $pdo->prepare("INSERT IGNORE INTO settings (setting_key, setting_value) VALUES (?, '0')")
            ->execute([BV_SWEEP_SETTING_KEY]);
        $claim = $pdo->prepare(
            "UPDATE settings SET setting_value = ?
             WHERE setting_key = ? AND CAST(setting_value AS UNSIGNED) <= ?"
        );
        $claim->execute([(string) $now, BV_SWEEP_SETTING_KEY, $now - BV_SWEEP_INTERVAL]);
        if ($claim->rowCount() < 1) {
            return;   
        }
        expire_overdue_reservations();
    } catch (Throwable $e) {
        error_log('maybe_expire_overdue: ' . $e->getMessage());
    }
}


if (PHP_SAPI === 'cli' && isset($argv[0]) && realpath($argv[0]) === realpath(__FILE__)) {
    require_once __DIR__ . '/../config/database.php';
    $r = expire_overdue_reservations();
    try {
        record_overdue_sweep();
    } catch (Throwable $e) {
        error_log('record_overdue_sweep: ' . $e->getMessage());
    }
    echo 'expire-reservations: scanned ' . $r['scanned'] . ', released ' . $r['expired']
       . ' (no_show ' . $r['no_show'] . ', cancelled ' . $r['cancelled'] . '), errors ' . $r['errors'] . "\n";
    exit($r['errors'] > 0 ? 1 : 0);
}
