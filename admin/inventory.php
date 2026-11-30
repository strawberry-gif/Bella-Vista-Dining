<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/inventory.php';


require_role('admin');
$user = current_user();

$ingredients = array_values(array_filter(inventory_list(), fn ($r) => (int) $r['is_active'] === 1));
$total = count($ingredients);
$counts = ['ok' => 0, 'low' => 0, 'out' => 0];
$alerts = [];
foreach ($ingredients as $ing) {
    $st = ingredient_state($ing);
    $counts[$st]++;
    if ($st !== 'ok') {
        $alerts[] = $ing + ['state' => $st];
    }
}

usort($alerts, fn ($a, $b) => [$a['state'] === 'out' ? 0 : 1, $a['name']] <=> [$b['state'] === 'out' ? 0 : 1, $b['name']]);
$availablePct = $total > 0 ? (int) round($counts['ok'] / $total * 100) : 0;

$blockedDishes = 0;
try {
    $blockedDishes = count(menu_stock_blocked_ids());
} catch (Throwable $e) {
    $blockedDishes = 0;
}

$sum = ['usage' => 0, 'restock' => 0, 'waste' => 0, 'count' => 0, 'initial' => 0];
$usage = [];
$movements = [];
try {
    foreach ($pdo->query("SELECT reason, COUNT(*) AS n FROM stock_movements WHERE created_at >= (NOW() - INTERVAL 7 DAY) GROUP BY reason")->fetchAll() as $r) {
        $sum[$r['reason']] = (int) $r['n'];
    }
    $usage = $pdo->query("
        SELECT i.name, i.unit, SUM(-sm.change_qty) AS used
        FROM stock_movements sm JOIN ingredients i ON i.id = sm.ingredient_id
        WHERE sm.reason = 'usage' AND sm.created_at >= (NOW() - INTERVAL 7 DAY)
        GROUP BY i.id, i.name, i.unit
        HAVING used > 0
        ORDER BY used DESC LIMIT 10
    ")->fetchAll();
    $movements = inventory_movements(30);
} catch (Throwable $e) {
    
}

$stateBadge   = ['ok' => ['confirmed', 'In stock'], 'low' => ['pending', 'Low stock'], 'out' => ['cancelled', 'Out of stock']];
$reasonLabels = ['initial' => 'Opening stock', 'restock' => 'Restock', 'waste' => 'Waste', 'count' => 'Stock count', 'usage' => 'Used in order'];

$base      = '../';
$pageTitle = 'Inventory monitoring';
include __DIR__ . '/../includes/header.php';
include __DIR__ . '/../includes/admin-nav.php';
?>
<div class="admin-shell">
  <header class="admin-page-head">
    <div>
      <h1>Inventory monitoring</h1>
      <p class="admin-page-sub">A read-only overview of ingredient stock. The manager maintains ingredients and stock levels.</p>
    </div>
  </header>

  <div class="admin-stats">
    <div class="stat-card"><span class="stat-label">Active ingredients</span><span class="stat-value"><?= (int) $total ?></span></div>
    <div class="stat-card"><span class="stat-label">Low stock</span><span class="stat-value"><?= (int) $counts['low'] ?></span></div>
    <div class="stat-card"><span class="stat-label">Critical (out of stock)</span><span class="stat-value"><?= (int) $counts['out'] ?></span></div>
    <div class="stat-card"><span class="stat-label">Fully stocked</span><span class="stat-value"><?= (int) $availablePct ?>%</span></div>
  </div>
  <div class="admin-stats">
    <div class="stat-card"><span class="stat-label">Dishes blocked by stock</span><span class="stat-value"><?= (int) $blockedDishes ?></span></div>
    <div class="stat-card"><span class="stat-label">Orders deducted (7 days)</span><span class="stat-value"><?= (int) $sum['usage'] ?></span></div>
    <div class="stat-card"><span class="stat-label">Restocks (7 days)</span><span class="stat-value"><?= (int) $sum['restock'] ?></span></div>
    <div class="stat-card"><span class="stat-label">Waste entries (7 days)</span><span class="stat-value"><?= (int) $sum['waste'] ?></span></div>
  </div>
  <p class="muted">Total stock value is not shown: ingredients have no cost recorded, so a reliable value cannot be calculated. &ldquo;Critical&rdquo; means out of stock; &ldquo;low&rdquo; means at or below the manager's minimum level.</p>

  <section class="admin-panel">
    <header class="panel-head"><h2>Inventory alerts</h2></header>
    <?php if (!$alerts): ?>
      <div class="empty-state"><p>No alerts. Every active ingredient is above its minimum level.</p></div>
    <?php else: ?>
    <div class="admin-table-wrap"><table class="admin-table">
      <thead><tr><th>Ingredient</th><th>In stock</th><th>Minimum</th><th>Status</th></tr></thead>
      <tbody>
      <?php foreach ($alerts as $ing): ?>
        <tr>
          <td data-label="Ingredient"><strong><?= e($ing['name']) ?></strong></td>
          <td data-label="In stock"><?= e(inventory_fmt($ing['quantity'])) ?> <?= e($ing['unit']) ?></td>
          <td data-label="Minimum"><?= e(inventory_fmt($ing['min_stock'])) ?> <?= e($ing['unit']) ?></td>
          <td data-label="Status"><span class="res-status res-status-<?= e($stateBadge[$ing['state']][0]) ?>"><?= e($stateBadge[$ing['state']][1]) ?></span></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table></div>
    <?php endif; ?>
  </section>

  <section class="admin-panel">
    <header class="panel-head"><h2>Ingredient usage, last 7 days</h2></header>
    <?php if (!$usage): ?>
      <div class="empty-state"><p>No ingredient usage recorded in the last 7 days.</p></div>
    <?php else: ?>
    <div class="admin-table-wrap"><table class="admin-table">
      <thead><tr><th>Ingredient</th><th>Used</th></tr></thead>
      <tbody>
      <?php foreach ($usage as $u): ?>
        <tr><td data-label="Ingredient"><strong><?= e($u['name']) ?></strong></td><td data-label="Used"><?= e(inventory_fmt($u['used'])) ?> <?= e($u['unit']) ?></td></tr>
      <?php endforeach; ?>
      </tbody>
    </table></div>
    <?php endif; ?>
  </section>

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
    <header class="panel-head"><h2>Stock history</h2></header>
    <?php if (!$movements): ?>
      <div class="empty-state"><p>No stock movements yet.</p></div>
    <?php else: ?>
    <div class="admin-table-wrap"><table class="admin-table">
      <thead><tr><th>When</th><th>Ingredient</th><th>Type</th><th>Change</th><th>After</th><th>By</th></tr></thead>
      <tbody>
      <?php foreach ($movements as $mv): ?>
        <tr>
          <td data-label="When"><?= e(date('M j, g:i A', strtotime($mv['created_at']))) ?></td>
          <td data-label="Ingredient"><?= e($mv['ingredient_name']) ?></td>
          <td data-label="Type"><?= e($reasonLabels[$mv['reason']] ?? $mv['reason']) ?></td>
          <td data-label="Change"><?= ((float) $mv['change_qty'] > 0 ? '+' : '') . e(inventory_fmt($mv['change_qty'])) ?> <?= e($mv['unit']) ?></td>
          <td data-label="After"><?= e(inventory_fmt($mv['quantity_after'])) ?> <?= e($mv['unit']) ?></td>
          <td data-label="By"><?= e($mv['user_name'] ?? 'System') ?></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table></div>
    <?php endif; ?>
  </section>
</div>
<?php include __DIR__ . '/../includes/footer.php'; ?>
