<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/inventory.php';


require_login();
$roleHome = ['admin' => '/admin/inventory.php', 'manager' => '/manager/inventory.php'];
$whoAmI = current_user();
if ($whoAmI && isset($roleHome[$whoAmI['role']])) {
    redirect(BASE_URL . $roleHome[$whoAmI['role']]);   
}
require_role('kitchen');
$user = current_user();

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    set_flash('error', 'Kitchen staff can view inventory but not change it. Ask a manager to update stock.');
    redirect(BASE_URL . '/kitchen/inventory.php');
}

$ingredients = array_values(array_filter(inventory_list(), fn ($r) => (int) $r['is_active'] === 1));
$counts = ['ok' => 0, 'low' => 0, 'out' => 0];
foreach ($ingredients as $ing) {
    $counts[ingredient_state($ing)]++;
}
$stateBadge = ['ok' => ['confirmed', 'In stock'], 'low' => ['pending', 'Low stock'], 'out' => ['cancelled', 'Out of stock']];

$recentUsage = [];
try {
    $recentUsage = $pdo->query("
        SELECT sm.created_at, sm.change_qty, sm.order_id, i.name, i.unit
        FROM stock_movements sm JOIN ingredients i ON i.id = sm.ingredient_id
        WHERE sm.reason = 'usage' ORDER BY sm.id DESC LIMIT 20
    ")->fetchAll();
} catch (Throwable $e) {
    $recentUsage = [];
}

$base      = '../';
$pageTitle = 'Inventory';
include __DIR__ . '/../includes/header.php';
include __DIR__ . '/../includes/kitchen-nav.php';
?>
<div class="admin-shell">
  <header class="admin-page-head">
    <div>
      <h1>Ingredient stock</h1>
      <p class="admin-page-sub"><?= (int) $counts['ok'] ?> in stock &middot; <?= (int) $counts['low'] ?> low &middot; <?= (int) $counts['out'] ?> out of stock. View only: stock is deducted automatically as orders are prepared, and a manager updates stock levels.</p>
    </div>
  </header>

  <section class="admin-panel">
    <header class="panel-head"><h2>Stock levels</h2></header>
    <?php if (!$ingredients): ?>
      <div class="empty-state"><p>No ingredients have been added yet.</p></div>
    <?php else: ?>
    <div class="admin-table-wrap"><table class="admin-table">
      <thead><tr><th>Ingredient</th><th>In stock</th><th>Minimum</th><th>Status</th></tr></thead>
      <tbody>
      <?php foreach ($ingredients as $ing): $st = ingredient_state($ing); ?>
        <tr>
          <td data-label="Ingredient"><strong><?= e($ing['name']) ?></strong></td>
          <td data-label="In stock"><?= e(inventory_fmt($ing['quantity'])) ?> <?= e($ing['unit']) ?></td>
          <td data-label="Minimum"><?= e(inventory_fmt($ing['min_stock'])) ?> <?= e($ing['unit']) ?></td>
          <td data-label="Status"><span class="res-status res-status-<?= e($stateBadge[$st][0]) ?>"><?= e($stateBadge[$st][1]) ?></span></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table></div>
    <?php endif; ?>
  </section>

  <section class="admin-panel">
    <header class="panel-head"><h2>Recent ingredient usage</h2></header>
    <?php if (!$recentUsage): ?>
      <div class="empty-state"><p>No ingredient usage recorded yet.</p></div>
    <?php else: ?>
    <div class="admin-table-wrap"><table class="admin-table">
      <thead><tr><th>When</th><th>Ingredient</th><th>Used</th><th>Order</th></tr></thead>
      <tbody>
      <?php foreach ($recentUsage as $u): ?>
        <tr>
          <td data-label="When"><?= e(date('M j, g:i A', strtotime($u['created_at']))) ?></td>
          <td data-label="Ingredient"><?= e($u['name']) ?></td>
          <td data-label="Used"><?= e(inventory_fmt(-1 * (float) $u['change_qty'])) ?> <?= e($u['unit']) ?></td>
          <td data-label="Order"><?= $u['order_id'] ? '#' . (int) $u['order_id'] : '&ndash;' ?></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table></div>
    <?php endif; ?>
  </section>
</div>
<?php include __DIR__ . '/../includes/footer.php'; ?>
