<?php


require_once __DIR__ . '/functions.php';


function notif_roles(): array {
    return ['customer', 'staff', 'kitchen', 'manager', 'admin'];
}


function notify_user(
    int $userId,
    string $role,
    string $type,
    string $title,
    ?string $body = null,
    ?string $link = null,
    ?string $relatedType = null,
    ?int $relatedId = null,
    ?string $dedupeKey = null
): int {
    global $pdo;

    if ($userId <= 0 || !in_array($role, notif_roles(), true)) {
        return 0;
    }

    try {
        $stmt = $pdo->prepare("
            INSERT IGNORE INTO notifications
                (user_id, role, type, title, body, link, related_type, related_id, dedupe_key)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)
        ");
        $stmt->execute([
            $userId,
            $role,
            mb_substr($type, 0, 40),
            mb_substr($title, 0, 160),
            $body !== null ? mb_substr($body, 0, 500) : null,
            $link !== null ? mb_substr($link, 0, 255) : null,
            $relatedType !== null ? mb_substr($relatedType, 0, 30) : null,
            $relatedId,
            $dedupeKey !== null ? mb_substr($dedupeKey, 0, 190) : null,
        ]);
        return (int) $pdo->lastInsertId();
    } catch (Throwable $e) {
        error_log('notify_user failed: ' . $e->getMessage());
        return 0;
    }
}


function notify_roles(
    array $roles,
    string $type,
    string $title,
    ?string $body = null,
    ?string $link = null,
    ?string $relatedType = null,
    ?int $relatedId = null,
    ?string $dedupeBase = null
): int {
    global $pdo;

    $roles = array_values(array_intersect($roles, notif_roles()));
    if (!$roles) {
        return 0;
    }

    $in = implode(',', array_fill(0, count($roles), '?'));
    $stmt = $pdo->prepare("SELECT id, role FROM users WHERE is_active = 1 AND role IN ({$in})");
    $stmt->execute($roles);

    $sent = 0;
    foreach ($stmt->fetchAll() as $u) {
        $key = $dedupeBase !== null ? $dedupeBase . ':' . (int) $u['id'] : null;
        if (notify_user((int) $u['id'], (string) $u['role'], $type, $title, $body, $link, $relatedType, $relatedId, $key) > 0) {
            $sent++;
        }
    }
    return $sent;
}


function notif_reservation_link(string $role, int $reservationId): string {
    switch ($role) {
        case 'customer': return BASE_URL . '/customer/reservation-details.php?id=' . $reservationId;
        case 'staff':    return BASE_URL . '/staff/reservation-view.php?id=' . $reservationId;
        case 'admin':    return BASE_URL . '/admin/reservations.php?id=' . $reservationId;
        case 'manager':  return BASE_URL . '/manager/tables.php?reservation=' . $reservationId;
        case 'kitchen':  return BASE_URL . '/kitchen/index.php';
    }
    return BASE_URL . '/';
}


function notify_reservation_event(array $res, string $event, ?string $extra = null): void {
    $id      = (int) ($res['id'] ?? 0);
    $date    = (string) ($res['reservation_date'] ?? '');
    $time    = isset($res['reservation_time']) ? format_time_display((string) $res['reservation_time']) : '';
    $table   = (string) ($res['table_number'] ?? '');
    $guests  = (int) ($res['guest_count'] ?? 0);
    $when    = trim($date . ' ' . $time);
    $label   = [
        'created'    => 'New reservation request',
        'confirmed'  => 'Reservation confirmed',
        'rejected'   => 'Reservation rejected',
        'cancelled'  => 'Reservation cancelled',
        'checked_in' => 'Guest checked in',
        'completed'  => 'Reservation completed',
        'no_show'    => 'Reservation marked no-show',
        'modified'   => 'Reservation changed',
    ][$event] ?? 'Reservation update';

    $body = $when . ($table !== '' ? ' · Table ' . $table : '')
          . ($guests > 0 ? ' · ' . $guests . ' guests' : '')
          . ($extra !== null && $extra !== '' ? ' · ' . $extra : '');

    
    $customerId = (int) ($res['user_id'] ?? 0);
    if ($customerId > 0) {
        notify_user(
            $customerId, 'customer',
            'reservation_' . $event,
            $label . ' — #' . $id,
            $body,
            notif_reservation_link('customer', $id),
            'reservation', $id,
            'reservation:' . $id . ':' . $event
        );
    }

    
    $opsRoles = ['staff', 'manager', 'admin'];
    if ($event === 'checked_in' || $event === 'completed' || $event === 'no_show') {
        $opsRoles[] = 'kitchen';
    }
    if ($event === 'created') {
        
        $opsRoles = ['staff', 'manager', 'admin'];
    }

    foreach ($opsRoles as $role) {
        $link = notif_reservation_link($role, $id);
        notify_roles(
            [$role],
            'reservation_' . $event,
            $label . ' — #' . $id,
            $body,
            $link,
            'reservation', $id,
            'reservation:' . $id . ':' . $event
        );
    }
}



function notif_unread_count(array $user): int {
    global $pdo;
    try {
        $stmt = $pdo->prepare("SELECT COUNT(*) FROM notifications WHERE user_id = ? AND is_read = 0");
        $stmt->execute([(int) $user['id']]);
        return (int) $stmt->fetchColumn();
    } catch (Throwable $e) {
        return 0;
    }
}

function notif_list(array $user, int $limit = 20, int $offset = 0, bool $unreadOnly = false): array {
    global $pdo;
    $sql = "SELECT * FROM notifications WHERE user_id = ?";
    if ($unreadOnly) {
        $sql .= " AND is_read = 0";
    }
    $sql .= " ORDER BY created_at DESC, id DESC LIMIT " . max(1, min(100, $limit))
          . " OFFSET " . max(0, $offset);
    $stmt = $pdo->prepare($sql);
    $stmt->execute([(int) $user['id']]);
    return $stmt->fetchAll();
}

function notif_get(int $notificationId, array $user): ?array {
    global $pdo;
    if ($notificationId <= 0) {
        return null;
    }
    $stmt = $pdo->prepare("SELECT * FROM notifications WHERE id = ? AND user_id = ? LIMIT 1");
    $stmt->execute([$notificationId, (int) $user['id']]);
    $row = $stmt->fetch();
    return $row ?: null;
}

function notif_mark_read(int $notificationId, array $user): bool {
    global $pdo;
    if ($notificationId <= 0) {
        return false;
    }
    $stmt = $pdo->prepare(
        "UPDATE notifications SET is_read = 1, read_at = NOW()
          WHERE id = ? AND user_id = ? AND is_read = 0"
    );
    $stmt->execute([$notificationId, (int) $user['id']]);
    return $stmt->rowCount() > 0;
}

function notif_mark_all_read(array $user): int {
    global $pdo;
    $stmt = $pdo->prepare(
        "UPDATE notifications SET is_read = 1, read_at = NOW()
          WHERE user_id = ? AND is_read = 0"
    );
    $stmt->execute([(int) $user['id']]);
    return $stmt->rowCount();
}



function notif_type_icon(string $type): string {
    if (strpos($type, 'reservation_') === 0) return '&#128197;';
    if (strpos($type, 'order_') === 0)       return '&#127869;';
    if (strpos($type, 'payment_') === 0)     return '&#128176;';
    if (strpos($type, 'message') === 0)      return '&#9993;';
    if (strpos($type, 'table_') === 0)       return '&#128721;';
    return '&#128276;';
}

function notif_time_ago(string $ts): string {
    $t = strtotime($ts);
    if ($t === false) return '';
    $diff = time() - $t;
    if ($diff < 60)     return 'just now';
    if ($diff < 3600)   return floor($diff / 60) . ' min ago';
    if ($diff < 86400)  return floor($diff / 3600) . ' h ago';
    if ($diff < 604800) return floor($diff / 86400) . ' d ago';
    return date('M j, Y', $t);
}


function notif_bell_html(): string {
    $u = current_user();
    if (!$u) {
        return '';
    }

    $count  = notif_unread_count($u);
    $recent = notif_list($u, 6);
    $allUrl = BASE_URL . '/notifications.php';
    $csrf   = csrf_token();

    ob_start();
    ?>
    <div class="notif-bell" data-notif-bell
         data-endpoint="<?= e(BASE_URL) ?>/api/notifications.php"
         data-csrf="<?= e($csrf) ?>">
      <button type="button" class="notif-bell__btn" aria-label="Notifications" aria-expanded="false"
              data-notif-toggle>
        <span aria-hidden="true">&#128276;</span>
        <span class="notif-bell__count" data-notif-count<?= $count > 0 ? '' : ' hidden' ?>><?= $count > 99 ? '99+' : (int) $count ?></span>
      </button>
      <div class="notif-panel" data-notif-panel hidden>
        <header class="notif-panel__head">
          <h2>Notifications</h2>
          <?php if ($count > 0): ?>
            <form method="post" action="<?= e($allUrl) ?>" class="notif-panel__form">
              <input type="hidden" name="csrf_token" value="<?= e($csrf) ?>">
              <input type="hidden" name="action" value="read_all">
              <button type="submit">Mark all read</button>
            </form>
          <?php endif; ?>
        </header>

        <?php if (!$recent): ?>
          <p class="notif-empty">No notifications yet.</p>
        <?php else: ?>
          <ul class="notif-list">
            <?php foreach ($recent as $n): ?>
              <li class="notif-item<?= (int) $n['is_read'] === 0 ? ' is-unread' : '' ?>">
                <a href="<?= e(BASE_URL . '/notifications.php?open=' . (int) $n['id']) ?>" class="notif-item__link">
                  <span class="notif-item__icon" aria-hidden="true"><?= notif_type_icon((string) $n['type']) ?></span>
                  <span class="notif-item__main">
                    <span class="notif-item__title"><?= e($n['title']) ?></span>
                    <?php if (!empty($n['body'])): ?><span class="notif-item__body"><?= e($n['body']) ?></span><?php endif; ?>
                    <span class="notif-item__time"><?= e(notif_time_ago((string) $n['created_at'])) ?></span>
                  </span>
                </a>
              </li>
            <?php endforeach; ?>
          </ul>
        <?php endif; ?>

        <footer class="notif-panel__foot">
          <a href="<?= e($allUrl) ?>">View all notifications</a>
        </footer>
      </div>
    </div>
    <?php
    return trim((string) ob_get_clean());
}
