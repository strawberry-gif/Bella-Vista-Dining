<?php


require_once __DIR__ . '/functions.php';

function inventory_require_manager(array $user): bool {
    if (($user['role'] ?? '') !== 'manager') {
        return false;
    }
    return true;
}

function inventory_units(): array {
    return ['g', 'kg', 'ml', 'l', 'pcs', 'pack'];
}

function inventory_reasons(): array {
    return [
        'restock' => 'Restock (add stock)',
        'waste'   => 'Waste / spoilage (remove stock)',
        'count'   => 'Stock count (set exact amount)',
    ];
}


function inventory_parse_qty($v): ?float {
    $v = trim((string) $v);
    if (!preg_match('/^\d{1,9}(\.\d{1,3})?$/', $v)) {
        return null;
    }
    return round((float) $v, 3);
}

function inventory_fmt($v): string {
    $s = rtrim(rtrim(number_format((float) $v, 3, '.', ''), '0'), '.');
    return $s === '' ? '0' : $s;
}


function ingredient_state(array $r): string {
    $q = (float) $r['quantity'];
    if ($q <= 0) {
        return 'out';
    }
    if ((float) $r['min_stock'] > 0 && $q <= (float) $r['min_stock']) {
        return 'low';
    }
    return 'ok';
}

function inventory_list(): array {
    global $pdo;
    return $pdo->query("SELECT * FROM ingredients ORDER BY is_active DESC, name ASC")->fetchAll();
}

function inventory_add(string $name, string $unit, $qty, $min, array $user): array {
    if (!inventory_require_manager($user)) return ['ok' => false, 'error' => 'Only managers may modify inventory or recipes.'];
    global $pdo;
    $name = trim(preg_replace('/\s+/', ' ', $name));
    $len  = mb_strlen($name);
    if ($len < 2 || $len > 100) {
        return ['ok' => false, 'error' => 'Ingredient name must be 2 to 100 characters.'];
    }
    if (!in_array($unit, inventory_units(), true)) {
        return ['ok' => false, 'error' => 'Choose a valid unit.'];
    }
    $q = inventory_parse_qty($qty === '' ? '0' : $qty);
    $m = inventory_parse_qty($min === '' ? '0' : $min);
    if ($q === null || $m === null) {
        return ['ok' => false, 'error' => 'Quantity and minimum stock must be numbers (up to 3 decimals).'];
    }
    $pdo->beginTransaction();
    try {
        $ins = $pdo->prepare("INSERT INTO ingredients (name, unit, quantity, min_stock) VALUES (?, ?, ?, ?)");
        $ins->execute([$name, $unit, $q, $m]);
        $id = (int) $pdo->lastInsertId();
        if ($q > 0) {
            $mv = $pdo->prepare("INSERT INTO stock_movements (ingredient_id, change_qty, quantity_after, reason, note, user_id) VALUES (?, ?, ?, 'initial', 'Opening stock', ?)");
            $mv->execute([$id, $q, $q, (int) $user['id']]);
        }
        $pdo->commit();
        log_activity('inventory_add', 'Ingredient "' . $name . '" added', (int) $user['id']);
        return ['ok' => true, 'id' => $id];
    } catch (PDOException $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        if ($e->getCode() === '23000') {
            return ['ok' => false, 'error' => 'An ingredient with that name already exists.'];
        }
        error_log('inventory_add failed: ' . $e->getMessage());
        return ['ok' => false, 'error' => 'Could not add the ingredient.'];
    }
}


function inventory_adjust(int $id, string $reason, $amount, string $note, array $user): array {
    if (!inventory_require_manager($user)) return ['ok' => false, 'error' => 'Only managers may modify inventory or recipes.'];
    global $pdo;
    if (!isset(inventory_reasons()[$reason])) {
        return ['ok' => false, 'error' => 'Invalid adjustment type.'];
    }
    $amt = inventory_parse_qty($amount);
    if ($amt === null || ($reason !== 'count' && $amt <= 0)) {
        return ['ok' => false, 'error' => 'Enter a valid amount.'];
    }
    $note = mb_substr(trim($note), 0, 255);
    $pdo->beginTransaction();
    try {
        $st = $pdo->prepare("SELECT id, name, quantity FROM ingredients WHERE id = ? FOR UPDATE");
        $st->execute([$id]);
        $row = $st->fetch();
        if (!$row) {
            $pdo->rollBack();
            return ['ok' => false, 'error' => 'Ingredient not found.'];
        }
        $cur = (float) $row['quantity'];
        if ($reason === 'restock')      $new = round($cur + $amt, 3);
        elseif ($reason === 'waste')    $new = round($cur - $amt, 3);
        else                            $new = $amt;
        if ($new < 0) {
            $pdo->rollBack();
            return ['ok' => false, 'error' => 'That would take stock below zero (current: ' . inventory_fmt($cur) . ').'];
        }
        $pdo->prepare("UPDATE ingredients SET quantity = ? WHERE id = ?")->execute([$new, $id]);
        $mv = $pdo->prepare("INSERT INTO stock_movements (ingredient_id, change_qty, quantity_after, reason, note, user_id) VALUES (?, ?, ?, ?, ?, ?)");
        $mv->execute([$id, round($new - $cur, 3), $new, $reason, $note !== '' ? $note : null, (int) $user['id']]);
        $pdo->commit();
        log_activity('inventory_adjust', $row['name'] . ': ' . $reason . ' ' . inventory_fmt($cur) . ' to ' . inventory_fmt($new), (int) $user['id']);
        return ['ok' => true];
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        error_log('inventory_adjust failed: ' . $e->getMessage());
        return ['ok' => false, 'error' => 'Could not save the adjustment.'];
    }
}

function inventory_set_min(int $id, $min, array $user): array {
    if (!inventory_require_manager($user)) return ['ok' => false, 'error' => 'Only managers may modify inventory or recipes.'];
    global $pdo;
    $m = inventory_parse_qty($min);
    if ($m === null) {
        return ['ok' => false, 'error' => 'Minimum stock must be a number.'];
    }
    $st = $pdo->prepare("UPDATE ingredients SET min_stock = ? WHERE id = ?");
    $st->execute([$m, $id]);
    log_activity('inventory_min', 'Ingredient #' . $id . ' minimum set to ' . inventory_fmt($m), (int) $user['id']);
    return ['ok' => true];
}

function inventory_set_active(int $id, bool $active, array $user): array {
    if (!inventory_require_manager($user)) return ['ok' => false, 'error' => 'Only managers may modify inventory or recipes.'];
    global $pdo;
    $pdo->prepare("UPDATE ingredients SET is_active = ? WHERE id = ?")->execute([$active ? 1 : 0, $id]);
    log_activity('inventory_active', 'Ingredient #' . $id . ($active ? ' activated' : ' deactivated'), (int) $user['id']);
    return ['ok' => true];
}

function inventory_movements(int $limit = 50): array {
    global $pdo;
    $limit = max(1, min(200, $limit));
    return $pdo->query("
        SELECT sm.*, i.name AS ingredient_name, i.unit, u.name AS user_name
        FROM stock_movements sm
        JOIN ingredients i ON i.id = sm.ingredient_id
        LEFT JOIN users u ON u.id = sm.user_id
        ORDER BY sm.id DESC LIMIT {$limit}
    ")->fetchAll();
}



function recipe_list_all(): array {
    global $pdo;
    return $pdo->query("
        SELECT mii.menu_item_id, mii.ingredient_id, mii.qty_per_serving,
               m.name AS item_name, i.name AS ingredient_name, i.unit
        FROM menu_item_ingredients mii
        JOIN menu_items m ON m.id = mii.menu_item_id
        JOIN ingredients i ON i.id = mii.ingredient_id
        ORDER BY m.name ASC, i.name ASC
    ")->fetchAll();
}

function recipe_set(int $menuItemId, int $ingredientId, $qty, array $user): array {
    if (!inventory_require_manager($user)) return ['ok' => false, 'error' => 'Only managers may modify inventory or recipes.'];
    global $pdo;
    $q = inventory_parse_qty($qty);
    if ($q === null || $q <= 0) {
        return ['ok' => false, 'error' => 'Amount per serving must be greater than zero.'];
    }
    $chk = $pdo->prepare("SELECT (SELECT COUNT(*) FROM menu_items WHERE id = ?) + (SELECT COUNT(*) FROM ingredients WHERE id = ?)");
    $chk->execute([$menuItemId, $ingredientId]);
    if ((int) $chk->fetchColumn() !== 2) {
        return ['ok' => false, 'error' => 'Choose an existing dish and ingredient.'];
    }
    $pdo->prepare("INSERT INTO menu_item_ingredients (menu_item_id, ingredient_id, qty_per_serving) VALUES (?, ?, ?)
                   ON DUPLICATE KEY UPDATE qty_per_serving = VALUES(qty_per_serving)")
        ->execute([$menuItemId, $ingredientId, $q]);
    log_activity('recipe_set', 'Dish #' . $menuItemId . ' uses ' . inventory_fmt($q) . ' of ingredient #' . $ingredientId, (int) $user['id']);
    return ['ok' => true];
}

function recipe_remove(int $menuItemId, int $ingredientId, array $user): array {
    if (!inventory_require_manager($user)) return ['ok' => false, 'error' => 'Only managers may modify inventory or recipes.'];
    global $pdo;
    $pdo->prepare("DELETE FROM menu_item_ingredients WHERE menu_item_id = ? AND ingredient_id = ?")
        ->execute([$menuItemId, $ingredientId]);
    log_activity('recipe_remove', 'Dish #' . $menuItemId . ' no longer uses ingredient #' . $ingredientId, (int) $user['id']);
    return ['ok' => true];
}




function menu_stock_blocked_ids(): array {
    global $pdo;
    try {
        $rows = $pdo->query("
            SELECT DISTINCT mii.menu_item_id
            FROM menu_item_ingredients mii
            JOIN ingredients i ON i.id = mii.ingredient_id
            WHERE i.is_active = 0 OR i.quantity < mii.qty_per_serving
        ")->fetchAll(PDO::FETCH_COLUMN);
        return array_map('intval', $rows);
    } catch (Throwable $e) {
        error_log('menu_stock_blocked_ids failed (is database/restaurant.sql fully imported?): ' . $e->getMessage());
        return [];
    }
}


function stock_check_for_cart(array $cart): array {
    global $pdo;
    if (empty($cart)) {
        return [];
    }
    try {
        $ids = array_map('intval', array_keys($cart));
        $ph  = implode(',', array_fill(0, count($ids), '?'));
        $st = $pdo->prepare("
            SELECT mii.menu_item_id, mii.ingredient_id, mii.qty_per_serving, i.quantity, i.is_active, m.name AS item_name
            FROM menu_item_ingredients mii
            JOIN ingredients i ON i.id = mii.ingredient_id
            JOIN menu_items m ON m.id = mii.menu_item_id
            WHERE mii.menu_item_id IN ($ph)
        ");
        $st->execute($ids);
        $demand = [];
        $stock  = [];
        $dishes = [];
        $inactiveIngredients = [];
        foreach ($st->fetchAll() as $r) {
            $iid = (int) $r['ingredient_id'];
            if ((int) $r['is_active'] !== 1) {
                $inactiveIngredients[$r['item_name']] = true;
                continue;
            }
            $demand[$iid] = ($demand[$iid] ?? 0.0) + (float) $r['qty_per_serving'] * (int) $cart[(int) $r['menu_item_id']];
            $stock[$iid]  = (float) $r['quantity'];
            $dishes[$iid][$r['item_name']] = true;
        }
        $errors = [];
        foreach (array_keys($inactiveIngredients) as $dish) {
            $errors[] = $dish . ' is currently unavailable because one of its ingredients is inactive. Please choose another dish.';
        }
        foreach ($demand as $iid => $need) {
            if ($need > $stock[$iid] + 0.0005) {
                $errors[] = 'Not enough stock to prepare ' . implode(', ', array_keys($dishes[$iid]))
                          . ' in that quantity. Please reduce the amount or choose another dish.';
            }
        }
        return $errors;
    } catch (Throwable $e) {
        error_log('stock_check_for_cart failed (is database/restaurant.sql fully imported?): ' . $e->getMessage());
        return ['Stock availability could not be verified right now. Please try again in a moment.'];
    }
}


function inventory_consume_for_order(PDO $pdo, int $orderId, int $userId): void {
    
    $pdo->prepare("SELECT id FROM orders WHERE id = ? FOR UPDATE")->execute([$orderId]);
    $done = $pdo->prepare("SELECT COUNT(*) FROM stock_movements WHERE order_id = ? AND reason = 'usage'");
    $done->execute([$orderId]);
    if ((int) $done->fetchColumn() > 0) {
        return;
    }
    $need = $pdo->prepare("
        SELECT mii.ingredient_id, SUM(mii.qty_per_serving * oi.quantity) AS needed
        FROM order_items oi
        JOIN menu_item_ingredients mii ON mii.menu_item_id = oi.menu_item_id
        WHERE oi.order_id = ?
        GROUP BY mii.ingredient_id
        ORDER BY mii.ingredient_id ASC
    ");
    $need->execute([$orderId]);
    $lock = $pdo->prepare("SELECT quantity, is_active FROM ingredients WHERE id = ? FOR UPDATE");
    $upd  = $pdo->prepare("UPDATE ingredients SET quantity = ? WHERE id = ?");
    $mv   = $pdo->prepare("INSERT INTO stock_movements (ingredient_id, change_qty, quantity_after, reason, note, order_id, user_id) VALUES (?, ?, ?, 'usage', ?, ?, ?)");
    foreach ($need->fetchAll() as $row) {
        $iid = (int) $row['ingredient_id'];
        $lock->execute([$iid]);
        $ingredient = $lock->fetch(PDO::FETCH_ASSOC);
        if (!$ingredient) {
            throw new RuntimeException('An ingredient required by this order is missing from inventory. No stock was deducted.');
        }
        if ((int) $ingredient['is_active'] !== 1) {
            throw new RuntimeException('An ingredient required by this order is inactive. No stock was deducted.');
        }
        $cur    = (float) $ingredient['quantity'];
        $needed = round((float) $row['needed'], 3);
        if ($needed > $cur + 0.0005) {
            throw new RuntimeException('Insufficient inventory for order #' . $orderId . '. Required: ' . inventory_fmt($needed) . '; available: ' . inventory_fmt($cur) . '. No stock was deducted.');
        }
        $new = round($cur - $needed, 3);
        $note = 'Order #' . $orderId;
        $upd->execute([$new, $iid]);
        $mv->execute([$iid, -$needed, $new, $note, $orderId, $userId]);
    }
}
