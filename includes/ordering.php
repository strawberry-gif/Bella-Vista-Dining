<?php


require_once __DIR__ . '/functions.php';
require_once __DIR__ . '/business-rules.php';
require_once __DIR__ . '/notifications.php';
require_once __DIR__ . '/inventory.php';

const ORDER_MAX_QTY_PER_ITEM = 20;
const ORDER_MAX_LINES        = 30;

function menu_category_names(): array {
    return ['Main Courses / Specialties', 'Appetizers & Soups', 'Desserts & Drinks'];
}

function order_status_labels(): array {
    return ['pending' => 'Pending', 'preparing' => 'Preparing', 'ready' => 'Ready', 'served' => 'Served', 'cancelled' => 'Cancelled'];
}


function order_status_badge_class(string $status): string {
    $map = ['pending' => 'pending', 'preparing' => 'confirmed', 'ready' => 'ready', 'served' => 'completed', 'cancelled' => 'cancelled'];
    return $map[$status] ?? 'pending';
}


function get_menu_grouped(): array {
    global $pdo;
    $rows = $pdo->query(
        "SELECT id, name, description, price, category, image, status FROM menu_items ORDER BY name ASC"
    )->fetchAll();
    $groups = [];
    foreach (menu_category_names() as $c) {
        $groups[$c] = [];
    }
    $blocked = array_flip(menu_stock_blocked_ids());   
    foreach ($rows as $r) {
        if (isset($blocked[(int) $r['id']])) {
            $r['status'] = 'unavailable';
            $r['stock_blocked'] = true;
        }
        $groups[$r['category']][] = $r;
    }
    return $groups;
}

function menu_item_image(array $item, string $base = ''): string {
    return img_url(menu_img_rel($item['image'] ?? null, 'logo-monogram.png'), $base);
}




function parse_cart_input($raw): array {
    if (is_string($raw)) {
        $raw = json_decode($raw, true);
    }
    if (!is_array($raw)) {
        return [];
    }
    $out = [];
    foreach ($raw as $k => $v) {
        if (is_array($v)) {
            $id  = (int) ($v['id'] ?? 0);
            $qty = (int) ($v['qty'] ?? 0);
        } else {
            $id  = (int) $k;
            $qty = (int) $v;
        }
        if ($id <= 0 || $qty === 0) {
            continue;
        }
        $out[$id] = ($out[$id] ?? 0) + $qty;
    }
    return $out;
}


function build_order_lines($rawCart): array {
    global $pdo;

    $cart   = parse_cart_input($rawCart);
    $errors = [];
    $lines  = [];
    $subtotal = 0.0;

    if (empty($cart)) {
        return ['ok' => true, 'lines' => [], 'subtotal' => 0.0, 'errors' => []];
    }
    if (count($cart) > ORDER_MAX_LINES) {
        return ['ok' => false, 'lines' => [], 'subtotal' => 0.0,
                'errors' => ['Too many different items in one order (maximum ' . ORDER_MAX_LINES . ').']];
    }

    $ids = array_keys($cart);
    $ph  = implode(',', array_fill(0, count($ids), '?'));
    $stmt = $pdo->prepare("SELECT id, name, price, status FROM menu_items WHERE id IN ($ph)");
    $stmt->execute($ids);
    $items = [];
    foreach ($stmt->fetchAll() as $r) {
        $items[(int) $r['id']] = $r;
    }

    foreach ($cart as $id => $qty) {
        if ($qty < 1 || $qty > ORDER_MAX_QTY_PER_ITEM) {
            $errors[] = 'Invalid quantity in your order. Choose 1 to ' . ORDER_MAX_QTY_PER_ITEM . ' of each dish.';
            continue;
        }
        if (!isset($items[$id])) {
            $errors[] = 'A dish in your cart is no longer on the menu.';
            continue;
        }
        $it = $items[$id];
        if ($it['status'] !== 'available') {
            $errors[] = $it['name'] . ' is currently unavailable. Please remove it from your cart.';
            continue;
        }
        $unit = round((float) $it['price'], 2);
        $line = round($unit * $qty, 2);
        $lines[] = [
            'menu_item_id' => (int) $id,
            'item_name'    => (string) $it['name'],
            'unit_price'   => $unit,
            'quantity'     => (int) $qty,
            'line_total'   => $line,
        ];
        $subtotal += $line;
    }

    if (empty($errors)) {
        foreach (stock_check_for_cart($cart) as $msg) {
            $errors[] = $msg;
        }
    }

    return ['ok' => empty($errors), 'lines' => $lines, 'subtotal' => round($subtotal, 2), 'errors' => $errors];
}


function create_order_tx(PDO $pdo, int $reservationId, int $userId, array $lines, ?string $instructions = null): int {
    $instructions = $instructions !== null ? mb_substr(trim($instructions), 0, 300) : null;
    if ($instructions === '') {
        $instructions = null;
    }
    $subtotal = 0.0;
    foreach ($lines as $l) {
        $subtotal += $l['line_total'];
    }
    $ins = $pdo->prepare(
        "INSERT INTO orders (reservation_id, user_id, status, special_instructions, subtotal)
         VALUES (?, ?, 'pending', ?, ?)"
    );
    $ins->execute([$reservationId, $userId, $instructions, round($subtotal, 2)]);
    $orderId = (int) $pdo->lastInsertId();

    $li = $pdo->prepare(
        "INSERT INTO order_items (order_id, menu_item_id, item_name, unit_price, quantity, line_total)
         VALUES (?, ?, ?, ?, ?, ?)"
    );
    foreach ($lines as $l) {
        $li->execute([$orderId, $l['menu_item_id'], $l['item_name'], $l['unit_price'], $l['quantity'], $l['line_total']]);
    }
    return $orderId;
}


const BV_DUPLICATE_ORDER_WINDOW_SECONDS = 30;
const BV_ORDER_TOKEN_MAX_KEPT           = 10;
const BV_ORDER_TOKEN_TTL_SECONDS        = 7200;


function order_form_token(): string {
    $now    = time();
    $tokens = isset($_SESSION['bv_order_tokens']) && is_array($_SESSION['bv_order_tokens']) ? $_SESSION['bv_order_tokens'] : [];
    foreach ($tokens as $t => $issued) {
        if (!is_int($issued) || $now - $issued > BV_ORDER_TOKEN_TTL_SECONDS) {
            unset($tokens[$t]);
        }
    }
    $token = bin2hex(random_bytes(16));
    $tokens[$token] = $now;
    if (count($tokens) > BV_ORDER_TOKEN_MAX_KEPT) {
        $tokens = array_slice($tokens, -BV_ORDER_TOKEN_MAX_KEPT, null, true);
    }
    $_SESSION['bv_order_tokens'] = $tokens;
    return $token;
}


function consume_order_form_token(string $token): bool {
    if (!preg_match('/^[a-f0-9]{32}$/', $token)) {
        return false;
    }
    $tokens = isset($_SESSION['bv_order_tokens']) && is_array($_SESSION['bv_order_tokens']) ? $_SESSION['bv_order_tokens'] : [];
    if (!isset($tokens[$token])) {
        return false;
    }
    $issued = $tokens[$token];
    unset($tokens[$token]);
    $_SESSION['bv_order_tokens'] = $tokens;
    return is_int($issued) && (time() - $issued) <= BV_ORDER_TOKEN_TTL_SECONDS;
}


function find_recent_duplicate_order(PDO $pdo, int $reservationId, int $userId, array $lines, ?string $instructions): ?int {
    $wanted = [];
    foreach ($lines as $l) {
        $wanted[(int) $l['menu_item_id']] = ($wanted[(int) $l['menu_item_id']] ?? 0) + (int) $l['quantity'];
    }
    ksort($wanted);
    $notes = $instructions !== null ? mb_substr(trim($instructions), 0, 300) : '';

    $window = (int) BV_DUPLICATE_ORDER_WINDOW_SECONDS;
    $cand = $pdo->prepare(
        "SELECT id, special_instructions FROM orders
         WHERE reservation_id = ? AND user_id = ? AND status <> 'cancelled'
           AND created_at >= (NOW() - INTERVAL {$window} SECOND)
         ORDER BY id DESC LIMIT 5"
    );
    $cand->execute([$reservationId, $userId]);
    $items = $pdo->prepare("SELECT menu_item_id, quantity FROM order_items WHERE order_id = ?");
    foreach ($cand->fetchAll() as $o) {
        if ((string) ($o['special_instructions'] ?? '') !== $notes) {
            continue;
        }
        $items->execute([(int) $o['id']]);
        $have = [];
        foreach ($items->fetchAll() as $it) {
            $have[(int) $it['menu_item_id']] = ($have[(int) $it['menu_item_id']] ?? 0) + (int) $it['quantity'];
        }
        ksort($have);
        if ($have === $wanted) {
            return (int) $o['id'];
        }
    }
    return null;
}


function customer_add_order(int $reservationId, int $userId, $rawCart, ?string $instructions): array {
    global $pdo;

    $built = build_order_lines($rawCart);
    if (!$built['ok']) {
        return ['ok' => false, 'errors' => $built['errors']];
    }
    if (empty($built['lines'])) {
        return ['ok' => false, 'errors' => ['Your cart is empty.']];
    }

    $pdo->beginTransaction();
    try {
        $st = $pdo->prepare("SELECT id, user_id, status, reservation_date FROM reservations WHERE id = ? FOR UPDATE");
        $st->execute([$reservationId]);
        $res = $st->fetch();
        if (!$res || (int) $res['user_id'] !== $userId) {
            $pdo->rollBack();
            return ['ok' => false, 'errors' => ['Reservation not found.']];
        }
        if (!in_array($res['status'], ['pending', 'confirmed', 'checked_in'], true)) {
            $pdo->rollBack();
            return ['ok' => false, 'errors' => ['Food can only be ordered for an active reservation.']];
        }
        $dupId = find_recent_duplicate_order($pdo, $reservationId, $userId, $built['lines'], $instructions);
        if ($dupId !== null) {
            $pdo->rollBack();
            return ['ok' => false, 'duplicate' => true, 'order_id' => $dupId,
                    'errors' => ['An identical order was just sent to the kitchen, so a second copy was not created.']];
        }
        $orderId = create_order_tx($pdo, $reservationId, $userId, $built['lines'], $instructions);
        $pdo->commit();
        return ['ok' => true, 'order_id' => $orderId, 'subtotal' => $built['subtotal']];
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        error_log('customer_add_order failed: ' . $e->getMessage());
        return ['ok' => false, 'errors' => ['Could not save your order. Please try again.']];
    }
}


function staff_add_order(int $reservationId, $rawCart, ?string $instructions, array $user): array {
    global $pdo;

    $built = build_order_lines($rawCart);
    if (!$built['ok']) {
        return ['ok' => false, 'errors' => $built['errors']];
    }
    if (empty($built['lines'])) {
        return ['ok' => false, 'errors' => ['Select at least one item.']];
    }

    $pdo->beginTransaction();
    try {
        $st = $pdo->prepare("SELECT id, user_id, status FROM reservations WHERE id = ? FOR UPDATE");
        $st->execute([$reservationId]);
        $res = $st->fetch();
        if (!$res) {
            $pdo->rollBack();
            return ['ok' => false, 'errors' => ['Reservation not found.']];
        }
        if (!in_array($res['status'], ['confirmed', 'checked_in'], true)) {
            $pdo->rollBack();
            return ['ok' => false, 'errors' => ['Items can only be added to a confirmed or checked-in reservation.']];
        }
        $orderId = create_order_tx($pdo, $reservationId, (int) $res['user_id'], $built['lines'], $instructions);
        $pdo->commit();
        log_activity('pos_order', 'Order #' . $orderId . ' added at POS for reservation #' . $reservationId, (int) $user['id']);
        return ['ok' => true, 'order_id' => $orderId, 'subtotal' => $built['subtotal']];
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        error_log('staff_add_order failed: ' . $e->getMessage());
        return ['ok' => false, 'errors' => ['Could not save the order. Please try again.']];
    }
}




function count_ready_orders_today(): int {
    global $pdo;
    try {
        $st = $pdo->prepare("SELECT COUNT(*) FROM orders o JOIN reservations r ON r.id = o.reservation_id WHERE o.status = 'ready' AND r.reservation_date = ?");
        $st->execute([date('Y-m-d')]);
        return (int) $st->fetchColumn();
    } catch (Throwable $e) {
        error_log('count_ready_orders_today failed: ' . $e->getMessage());
        return 0;
    }
}


function get_order_history_map(array $orderIds): array {
    global $pdo;
    $ids = array_values(array_unique(array_map('intval', $orderIds)));
    if (!$ids) {
        return [];
    }
    $ph = implode(',', array_fill(0, count($ids), '?'));
    $st = $pdo->prepare("SELECT order_id, from_status, to_status, created_at FROM order_status_history WHERE order_id IN ($ph) ORDER BY created_at ASC, id ASC");
    $st->execute($ids);
    $map = [];
    foreach ($st->fetchAll() as $r) {
        $map[(int) $r['order_id']][] = $r;
    }
    return $map;
}


function get_customer_orders(int $userId, int $limit = 20): array {
    global $pdo;
    $limit = max(1, min(50, $limit));
    $st = $pdo->prepare("
        SELECT o.*, t.table_number
        FROM orders o
        JOIN reservations r ON r.id = o.reservation_id
        JOIN tables t ON t.id = r.table_id
        WHERE o.user_id = ?
        ORDER BY o.id DESC
        LIMIT {$limit}
    ");
    $st->execute([$userId]);
    $orders = $st->fetchAll();
    if (!$orders) {
        return [];
    }
    $ids = array_map(static function ($o) { return (int) $o['id']; }, $orders);
    $ph  = implode(',', array_fill(0, count($ids), '?'));
    $it  = $pdo->prepare("SELECT order_id, item_name, quantity, line_total FROM order_items WHERE order_id IN ($ph) ORDER BY id ASC");
    $it->execute($ids);
    $byOrder = [];
    foreach ($it->fetchAll() as $row) {
        $byOrder[(int) $row['order_id']][] = $row;
    }
    $hist = get_order_history_map($ids);
    foreach ($orders as &$o) {
        $o['items']   = $byOrder[(int) $o['id']] ?? [];
        $o['history'] = $hist[(int) $o['id']] ?? [];
    }
    unset($o);
    return $orders;
}

function get_orders_for_reservation(int $reservationId): array {
    global $pdo;
    $st = $pdo->prepare("SELECT * FROM orders WHERE reservation_id = ? ORDER BY created_at ASC, id ASC");
    $st->execute([$reservationId]);
    $orders = $st->fetchAll();
    if (!$orders) {
        return [];
    }
    $li = $pdo->prepare("SELECT * FROM order_items WHERE order_id = ? ORDER BY id ASC");
    foreach ($orders as &$o) {
        $li->execute([(int) $o['id']]);
        $o['items'] = $li->fetchAll();
    }
    unset($o);
    return $orders;
}


function get_kitchen_orders(string $date, bool $openOnly = true): array {
    global $pdo;
    $statusSql = $openOnly ? "o.status IN ('pending','preparing','ready')" : "o.status IN ('pending','preparing','ready','served')";
    $st = $pdo->prepare("
        SELECT o.*, r.reservation_date, r.reservation_time, r.status AS reservation_status, r.guest_count,
               t.table_number, t.table_type, u.name AS customer_name
        FROM orders o
        JOIN reservations r ON r.id = o.reservation_id
        JOIN tables t ON t.id = r.table_id
        JOIN users u ON u.id = o.user_id
        WHERE r.reservation_date = :d
          AND r.status IN ('confirmed','checked_in','completed')
          AND {$statusSql}
        ORDER BY o.created_at ASC, o.id ASC
    ");
    $st->execute([':d' => $date]);
    $orders = $st->fetchAll();
    $li = $pdo->prepare("SELECT * FROM order_items WHERE order_id = ? ORDER BY id ASC");
    foreach ($orders as &$o) {
        $li->execute([(int) $o['id']]);
        $o['items'] = $li->fetchAll();
    }
    unset($o);
    return $orders;
}



function order_transition_allowed(string $from, string $to, string $role): bool {
    if ($from === 'cancelled' || $from === $to) {
        return false;
    }
    $flow = ['pending', 'preparing', 'ready', 'served'];
    if (in_array($role, ['manager', 'admin'], true)) {
        return in_array($from, $flow, true) && in_array($to, $flow, true);   
    }
    if ($role === 'kitchen') {   
        return ($from === 'pending' && $to === 'preparing') || ($from === 'preparing' && $to === 'ready');
    }
    if ($role === 'staff') {     
        return $from === 'ready' && $to === 'served';
    }
    return false;
}

function update_order_status(int $orderId, string $newStatus, array $user): array {
    global $pdo;
    if (!in_array($newStatus, ['pending', 'preparing', 'ready', 'served'], true)) {
        return ['ok' => false, 'error' => 'Invalid order status.'];
    }
    $pdo->beginTransaction();
    try {
        $st = $pdo->prepare("
            SELECT o.id, o.status, o.reservation_id,
                   r.user_id, r.reservation_date, r.reservation_time, r.status AS reservation_status,
                   t.table_number
              FROM orders o
              JOIN reservations r ON r.id = o.reservation_id
              JOIN tables t       ON t.id = r.table_id
             WHERE o.id = ? FOR UPDATE
        ");
        $st->execute([$orderId]);
        $o = $st->fetch();
        if (!$o) {
            $pdo->rollBack();
            return ['ok' => false, 'error' => 'Order not found.'];
        }
        if (!order_transition_allowed($o['status'], $newStatus, (string) $user['role'])) {
            $pdo->rollBack();
            return ['ok' => false, 'error' => 'That status change is not allowed (' . $o['status'] . ' to ' . $newStatus . ').'];
        }

        
        if (in_array($newStatus, ['preparing', 'ready'], true) && $o['reservation_status'] !== 'checked_in') {
            $pdo->rollBack();
            $msg = $o['reservation_status'] === 'completed'
                ? 'This reservation is already completed.'
                : 'Waiting for guest check-in. The kitchen may only start an order after the customer is checked in.';
            return ['ok' => false, 'error' => $msg];
        }

        $up = $pdo->prepare("UPDATE orders SET status = ?, status_changed_by = ?, status_changed_at = NOW() WHERE id = ?");
        $up->execute([$newStatus, (int) $user['id'], $orderId]);
        $h = $pdo->prepare("INSERT INTO order_status_history (order_id, from_status, to_status, changed_by) VALUES (?, ?, ?, ?)");
        $h->execute([$orderId, $o['status'], $newStatus, (int) $user['id']]);
        if ($newStatus === 'preparing') {
            inventory_consume_for_order($pdo, $orderId, (int) $user['id']);   
        }
        $pdo->commit();
        log_activity('order_status', 'Order #' . $orderId . ' (reservation #' . (int) $o['reservation_id'] . ') ' . $o['status'] . ' to ' . $newStatus, (int) $user['id']);

        $labels = order_status_labels();
        $label  = $labels[$newStatus] ?? ucfirst($newStatus);
        $detail = 'Order #' . $orderId . ' · Table ' . $o['table_number'] . ' · Res #' . (int) $o['reservation_id'];
        notify_roles(
            ['staff', 'manager', 'admin'],
            'order_' . $newStatus,
            'Order ' . strtolower($label) . ' — #' . $orderId,
            $detail,
            $user['role'] === 'kitchen' ? BASE_URL . '/staff/orders.php' : BASE_URL . '/kitchen/index.php',
            'order', $orderId,
            'order_status:' . $orderId . ':' . $newStatus
        );
        if ((int) $o['user_id'] > 0) {
            notify_user(
                (int) $o['user_id'], 'customer',
                'order_' . $newStatus,
                'Your order is ' . strtolower($label) . ' — #' . $orderId,
                $detail,
                BASE_URL . '/customer/orders.php',
                'order', $orderId,
                'order_status:' . $orderId . ':' . $newStatus
            );
        }

        return ['ok' => true, 'status' => $newStatus];
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        error_log('update_order_status failed: ' . $e->getMessage());
        return ['ok' => false, 'error' => 'Could not update the order.'];
    }
}

function cancel_order(int $orderId, array $user, string $reason = ''): array {
    global $pdo;
    $pdo->beginTransaction();
    try {
        $st = $pdo->prepare("SELECT id, status, reservation_id FROM orders WHERE id = ? FOR UPDATE");
        $st->execute([$orderId]);
        $o = $st->fetch();
        if (!$o) {
            $pdo->rollBack();
            return ['ok' => false, 'error' => 'Order not found.'];
        }
        if ($o['status'] === 'cancelled') {
            $pdo->rollBack();
            return ['ok' => false, 'error' => 'That order is already cancelled.'];
        }
        $up = $pdo->prepare("UPDATE orders SET status = 'cancelled', status_changed_by = ?, status_changed_at = NOW() WHERE id = ?");
        $up->execute([(int) $user['id'], $orderId]);
        $h = $pdo->prepare("INSERT INTO order_status_history (order_id, from_status, to_status, changed_by) VALUES (?, ?, ?, ?)");
        $h->execute([$orderId, $o['status'], 'cancelled', (int) $user['id']]);
        $pdo->commit();
        log_activity('order_cancel', 'Order #' . $orderId . ' cancelled by ' . $user['role']
            . ($reason !== '' ? ': ' . mb_substr($reason, 0, 120) : ''), (int) $user['id']);
        return ['ok' => true];
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        error_log('cancel_order failed: ' . $e->getMessage());
        return ['ok' => false, 'error' => 'Could not cancel the order.'];
    }
}


function correct_order_items(int $orderId, array $qtyByItemId, array $user): array {
    global $pdo;
    $pdo->beginTransaction();
    try {
        $st = $pdo->prepare("SELECT id, status FROM orders WHERE id = ? FOR UPDATE");
        $st->execute([$orderId]);
        $o = $st->fetch();
        if (!$o || $o['status'] === 'cancelled') {
            $pdo->rollBack();
            return ['ok' => false, 'error' => 'That order cannot be edited.'];
        }
        $li = $pdo->prepare("SELECT id, unit_price, quantity FROM order_items WHERE order_id = ? FOR UPDATE");
        $li->execute([$orderId]);
        $existing = [];
        foreach ($li->fetchAll() as $r) {
            $existing[(int) $r['id']] = $r;
        }
        $remaining = 0;
        $changes = [];
        foreach ($existing as $id => $r) {
            $new = array_key_exists($id, $qtyByItemId) ? (int) $qtyByItemId[$id] : (int) $r['quantity'];
            if ($new < 0 || $new > ORDER_MAX_QTY_PER_ITEM) {
                $pdo->rollBack();
                return ['ok' => false, 'error' => 'Quantities must be between 0 and ' . ORDER_MAX_QTY_PER_ITEM . '.'];
            }
            if ($new > 0) $remaining++;
            if ($new !== (int) $r['quantity']) $changes[$id] = $new;
        }
        if ($remaining === 0) {
            $pdo->rollBack();
            return ['ok' => false, 'error' => 'An order needs at least one item. Use Cancel order instead.'];
        }
        if (empty($changes)) {
            $pdo->rollBack();
            return ['ok' => false, 'error' => 'No changes to save.'];
        }
        $upd = $pdo->prepare("UPDATE order_items SET quantity = ?, line_total = ? WHERE id = ?");
        $del = $pdo->prepare("DELETE FROM order_items WHERE id = ?");
        foreach ($changes as $id => $new) {
            if ($new === 0) {
                $del->execute([$id]);
            } else {
                $upd->execute([$new, round((float) $existing[$id]['unit_price'] * $new, 2), $id]);
            }
        }
        $sum = $pdo->prepare("SELECT COALESCE(SUM(line_total),0) FROM order_items WHERE order_id = ?");
        $sum->execute([$orderId]);
        $sub = round((float) $sum->fetchColumn(), 2);
        $pdo->prepare("UPDATE orders SET subtotal = ? WHERE id = ?")->execute([$sub, $orderId]);
        $pdo->commit();
        log_activity('order_correct', 'Order #' . $orderId . ' corrected by ' . $user['role'] . ' (' . count($changes) . ' line(s)), new subtotal ' . number_format($sub, 2), (int) $user['id']);
        return ['ok' => true, 'subtotal' => $sub];
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        error_log('correct_order_items failed: ' . $e->getMessage());
        return ['ok' => false, 'error' => 'Could not save the correction.'];
    }
}



function reservation_bill(int $reservationId): ?array {
    global $pdo;
    $st = $pdo->prepare("
        SELECT r.id, r.status, r.reservation_fee, r.fee_forfeited, t.table_type
        FROM reservations r JOIN tables t ON t.id = r.table_id WHERE r.id = ?
    ");
    $st->execute([$reservationId]);
    $r = $st->fetch();
    if (!$r) {
        return null;
    }
    $f = $pdo->prepare("
        SELECT COALESCE(SUM(oi.line_total),0)
        FROM orders o JOIN order_items oi ON oi.order_id = o.id
        WHERE o.reservation_id = ? AND o.status <> 'cancelled'
    ");
    $f->execute([$reservationId]);
    $food = (float) $f->fetchColumn();

    $p = $pdo->prepare("
        SELECT COALESCE(SUM(CASE WHEN status = 'paid' THEN amount ELSE 0 END),0) AS paid,
               COALESCE(SUM(CASE WHEN status = 'pending_verification' THEN amount ELSE 0 END),0) AS pend
        FROM payments WHERE reservation_id = ?
    ");
    $p->execute([$reservationId]);
    $pp = $p->fetch();

    $forfeited = (int) $r['fee_forfeited'] === 1;
    $bill = compute_bill_amounts($r['table_type'], $food, (float) $r['reservation_fee'], (float) $pp['paid'], (float) $pp['pend'], $forfeited, (string) $r['status']);
    $bill['reservation_id'] = (int) $r['id'];
    $bill['table_type'] = $r['table_type'];
    $bill['reservation_status'] = $r['status'];
    return $bill;
}



function get_payments_for_reservation(int $reservationId): array {
    global $pdo;
    $st = $pdo->prepare("SELECT * FROM payments WHERE reservation_id = ? ORDER BY created_at ASC, id ASC");
    $st->execute([$reservationId]);
    return $st->fetchAll();
}


function create_payment_tx(PDO $pdo, int $reservationId, int $userId, string $method, float $amount, ?string $reference): int {
    $status = is_online_method($method) ? 'pending_verification' : 'pending';
    $ins = $pdo->prepare(
        "INSERT INTO payments (reservation_id, user_id, method, amount, status, reference)
         VALUES (?, ?, ?, ?, ?, ?)"
    );
    $ins->execute([$reservationId, $userId, $method, round($amount, 2), $status, $reference]);
    return (int) $pdo->lastInsertId();
}


function settle_payment(int $paymentId, string $newStatus, array $user, ?float $amountReceived = null): array {
    global $pdo;
    if (($user['role'] ?? '') === 'admin') {
        return ['ok' => false, 'error' => 'Administrator accounts have read-only access to payments.'];
    }
    if (!in_array($newStatus, ['paid', 'failed', 'refunded'], true)) {
        return ['ok' => false, 'error' => 'Invalid payment status.'];
    }
    $pdo->beginTransaction();
    try {
        $st = $pdo->prepare("SELECT * FROM payments WHERE id = ? FOR UPDATE");
        $st->execute([$paymentId]);
        $p = $st->fetch();
        if (!$p) {
            $pdo->rollBack();
            return ['ok' => false, 'error' => 'Payment not found.'];
        }
        $fromOk = ($newStatus === 'refunded')
            ? ($p['status'] === 'refund_due')
            : in_array($p['status'], ['pending', 'pending_verification'], true);
        if (!$fromOk) {
            $pdo->rollBack();
            return ['ok' => false, 'error' => 'That payment is ' . $p['status'] . ' and cannot be changed that way.'];
        }
        $amount = (float) $p['amount'];
        if ($newStatus === 'paid' && $amountReceived !== null) {
            if ($amountReceived <= 0 || $amountReceived > 1000000) {
                $pdo->rollBack();
                return ['ok' => false, 'error' => 'Enter a valid amount received.'];
            }
            $amount = round($amountReceived, 2);
        }
        if ($newStatus === 'paid') {
            
            
            $rs = $pdo->prepare("SELECT status FROM reservations WHERE id = ? FOR UPDATE");
            $rs->execute([(int) $p['reservation_id']]);
            $resStatus = $rs->fetchColumn();
            if ($resStatus === false || in_array($resStatus, ['rejected', 'cancelled'], true)) {
                $pdo->rollBack();
                return ['ok' => false, 'error' => 'This reservation is cancelled or rejected, so the payment cannot be marked paid.'];
            }
            $bill = reservation_bill((int) $p['reservation_id']);   
            if ($bill === null || $amount > $bill['balance_due'] + 0.004) {
                $pdo->rollBack();
                return ['ok' => false, 'error' => 'That is more than the balance due' . ($bill ? ' (' . peso($bill['balance_due']) . ')' : '') . '. Lower the amount received, or reject this payment if it duplicates one already recorded.'];
            }
            if (!empty($p['reference']) && is_online_method($p['method'])) {
                $same = $pdo->prepare("SELECT id FROM payments WHERE reference = ? AND id <> ? AND status IN ('paid','refund_due','refunded') LIMIT 1");
                $same->execute([$p['reference'], $paymentId]);
                $usedBy = $same->fetchColumn();
                if ($usedBy) {
                    $pdo->rollBack();
                    return ['ok' => false, 'error' => 'Reference ' . $p['reference'] . ' was already used for payment #' . (int) $usedBy . '. Do not mark it paid twice.'];
                }
            }
        }
        $up = $pdo->prepare("UPDATE payments SET status = ?, amount = ?, verified_by = ?, verified_at = NOW() WHERE id = ?");
        $up->execute([$newStatus, $amount, (int) $user['id'], $paymentId]);
        $pdo->commit();
        log_activity('payment_' . $newStatus, 'Payment #' . $paymentId . ' (reservation #' . (int) $p['reservation_id'] . ', ' . $p['method'] . ') ' . number_format($amount, 2), (int) $user['id']);

        $payTitles = [
            'paid'     => 'Payment verified',
            'failed'   => 'Payment rejected',
            'refunded' => 'Refund recorded',
        ];
        $payDetail = 'Payment #' . $paymentId . ' · ' . payment_method_label((string) $p['method'])
                   . ' · ' . peso($amount) . ' · Res #' . (int) $p['reservation_id'];
        notify_user(
            (int) $p['user_id'], 'customer',
            'payment_' . $newStatus,
            ($payTitles[$newStatus] ?? 'Payment update') . ' — #' . (int) $p['reservation_id'],
            $payDetail,
            BASE_URL . '/customer/bills.php',
            'payment', $paymentId,
            'payment:' . $paymentId . ':' . $newStatus
        );
        notify_roles(
            ['manager', 'admin'],
            'payment_' . $newStatus,
            ($payTitles[$newStatus] ?? 'Payment update') . ' — #' . $paymentId,
            $payDetail,
            BASE_URL . '/manager/payments.php?status=all',
            'payment', $paymentId,
            'payment:' . $paymentId . ':' . $newStatus
        );

        return ['ok' => true, 'status' => $newStatus];
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        error_log('settle_payment failed: ' . $e->getMessage());
        return ['ok' => false, 'error' => 'Could not update the payment.'];
    }
}



function record_onsite_payment(int $reservationId, string $method, float $amount, array $user): array {
    global $pdo;
    if (($user['role'] ?? '') === 'admin') {
        return ['ok' => false, 'error' => 'Administrator accounts have read-only access to payments.'];
    }
    if (!in_array($method, ['onsite_cash', 'onsite_card'], true)) {
        return ['ok' => false, 'error' => 'Choose cash or card.'];
    }
    $amount = round($amount, 2);
    if ($amount <= 0 || $amount > 1000000) {
        return ['ok' => false, 'error' => 'Enter a valid amount.'];
    }
    $pdo->beginTransaction();
    try {
        $st = $pdo->prepare("SELECT user_id, status FROM reservations WHERE id = ? FOR UPDATE");
        $st->execute([$reservationId]);
        $res = $st->fetch();
        if (!$res) {
            $pdo->rollBack();
            return ['ok' => false, 'error' => 'Reservation not found.'];
        }
        if ($res['status'] === 'rejected') {
            $pdo->rollBack();
            return ['ok' => false, 'error' => 'Payments cannot be recorded for a rejected reservation.'];
        }
        $bill = reservation_bill($reservationId);
        if ($bill === null || $bill['balance_due'] <= 0) {
            $pdo->rollBack();
            return ['ok' => false, 'error' => 'Nothing is left to pay on this bill.'];
        }
        if ($amount > $bill['balance_due'] + 0.004) {
            $pdo->rollBack();
            return ['ok' => false, 'error' => 'Amount is more than the balance due (' . peso($bill['balance_due']) . ').'];
        }
        $dup = $pdo->prepare(
            "SELECT COUNT(*) FROM payments
             WHERE reservation_id = ? AND method = ? AND amount = ? AND verified_by = ?
               AND created_at >= (NOW() - INTERVAL 15 SECOND)"
        );
        $dup->execute([$reservationId, $method, $amount, (int) $user['id']]);
        if ((int) $dup->fetchColumn() > 0) {
            $pdo->rollBack();
            return ['ok' => false, 'error' => 'This payment was just recorded. Check the payment list before trying again.'];
        }
        $ins = $pdo->prepare(
            "INSERT INTO payments (reservation_id, user_id, method, amount, status, reference, verified_by, verified_at)
             VALUES (?, ?, ?, ?, 'paid', NULL, ?, NOW())"
        );
        $ins->execute([$reservationId, (int) $res['user_id'], $method, $amount, (int) $user['id']]);
        $paymentId = (int) $pdo->lastInsertId();
        $ref = 'POS-' . str_pad((string) $paymentId, 6, '0', STR_PAD_LEFT);
        $pdo->prepare("UPDATE payments SET reference = ? WHERE id = ?")->execute([$ref, $paymentId]);
        $pdo->commit();
        log_activity('payment_paid', 'Onsite ' . $method . ' ' . number_format($amount, 2) . ' (' . $ref . ') for reservation #' . $reservationId, (int) $user['id']);

        notify_user(
            (int) $res['user_id'], 'customer',
            'payment_paid',
            'Payment received — #' . $reservationId,
            payment_method_label($method) . ' · ' . peso($amount) . ' · ' . $ref,
            BASE_URL . '/customer/bills.php',
            'payment', $paymentId,
            'payment_paid:' . $paymentId
        );
        notify_roles(
            ['manager', 'admin'],
            'payment_paid',
            'Onsite payment recorded — #' . $paymentId,
            payment_method_label($method) . ' · ' . peso($amount) . ' · Res #' . $reservationId . ' · ' . $ref,
            BASE_URL . '/manager/payments.php?status=all',
            'payment', $paymentId,
            'payment_onsite:' . $paymentId
        );

        return ['ok' => true, 'payment_id' => $paymentId, 'reference' => $ref];
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        error_log('record_onsite_payment failed: ' . $e->getMessage());
        return ['ok' => false, 'error' => 'Could not record the payment.'];
    }
}
