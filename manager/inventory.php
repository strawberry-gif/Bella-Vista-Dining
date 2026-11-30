<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/inventory.php';


require_role('manager');
$user = current_user();
$canRecipes = true;
$self = BASE_URL . '/manager/inventory.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = post('action');
    $r = ['ok' => false, 'error' => 'Unknown action.'];
    $okMsg = 'Saved.';
    if ($action === 'add') {
        $r = inventory_add(post('name'), post('unit'), post('quantity'), post('min_stock'), $user);
        $okMsg = 'Ingredient added.';
    } elseif ($action === 'adjust') {
        $r = inventory_adjust((int) post('ingredient_id'), post('reason'), post('amount'), post('note'), $user);
        $okMsg = 'Stock updated.';
    } elseif ($action === 'min') {
        $r = inventory_set_min((int) post('ingredient_id'), post('min_stock'), $user);
        $okMsg = 'Minimum level updated.';
    } elseif ($action === 'active') {
        $r = inventory_set_active((int) post('ingredient_id'), post('active') === '1', $user);
        $okMsg = 'Ingredient updated.';
    } elseif ($action === 'recipe_set' || $action === 'recipe_remove') {
        if (!$canRecipes) {
            $r = ['ok' => false, 'error' => 'Only managers and admins can change which ingredients a dish uses.'];
        } elseif ($action === 'recipe_set') {
            $r = recipe_set((int) post('menu_item_id'), (int) post('ingredient_id'), post('qty_per_serving'), $user);
            $okMsg = 'Dish ingredient saved.';
        } else {
            $r = recipe_remove((int) post('menu_item_id'), (int) post('ingredient_id'), $user);
            $okMsg = 'Dish ingredient removed.';
        }
    }
    set_flash(!empty($r['ok']) ? 'success' : 'error', !empty($r['ok']) ? $okMsg : ($r['error'] ?? 'Could not save.'));
    redirect($self);
}

$ingredients = inventory_list();
$movements   = inventory_movements(40);
$recipes     = recipe_list_all();
$menuItems   = $pdo->query("SELECT id, name FROM menu_items ORDER BY name ASC")->fetchAll();
$counts = ['ok' => 0, 'low' => 0, 'out' => 0];
foreach ($ingredients as $ing) {
    if ((int) $ing['is_active'] === 1) {
        $counts[ingredient_state($ing)]++;
    }
}
$inactiveCount = 0;
$criticalNames = [];
foreach ($ingredients as $ing) {
    if ((int) $ing['is_active'] !== 1) {
        $inactiveCount++;
    } elseif (ingredient_state($ing) === 'out') {
        $criticalNames[] = $ing['name'];          
    }
}
try {
    $blockedDishes = count(menu_stock_blocked_ids());
} catch (Throwable $e) {
    $blockedDishes = 0;
}
$usage7 = [];
try {
    $usage7 = $pdo->query("
        SELECT i.name, i.unit, SUM(-sm.change_qty) AS used
        FROM stock_movements sm JOIN ingredients i ON i.id = sm.ingredient_id
        WHERE sm.reason = 'usage' AND sm.created_at >= (NOW() - INTERVAL 7 DAY)
        GROUP BY i.id, i.name, i.unit HAVING used > 0 ORDER BY used DESC LIMIT 8
    ")->fetchAll();
} catch (Throwable $e) {
    $usage7 = [];
}
$stateBadge = ['ok' => ['confirmed', 'In stock'], 'low' => ['pending', 'Low stock'], 'out' => ['cancelled', 'Out of stock']];
$reasonLabels = ['initial' => 'Opening stock', 'restock' => 'Restock', 'waste' => 'Waste', 'count' => 'Stock count', 'usage' => 'Used in order'];

$base      = '../';
$pageTitle = 'Inventory';
$extraJs   = ['js/inventory-filter.js'];
include __DIR__ . '/../includes/header.php';
include __DIR__ . '/../includes/manager-nav.php';
?>
<div class="admin-shell">
  <header class="admin-page-head">
    <div>
      <h1>Ingredient inventory</h1>
      <p class="admin-page-sub"><?= (int) $counts['ok'] ?> in stock &middot; <?= (int) $counts['low'] ?> low &middot; <?= (int) $counts['out'] ?> out of stock. Quantities are entered by managers; nothing is estimated.</p>
    </div>
  </header>

  <div class="admin-stats">
    <div class="stat-card"><span class="stat-label">Active ingredients</span><span class="stat-value"><?= (int) array_sum($counts) ?></span></div>
    <div class="stat-card"><span class="stat-label">Low stock</span><span class="stat-value"><?= (int) $counts['low'] ?></span></div>
    <div class="stat-card"><span class="stat-label">Out of stock</span><span class="stat-value"><?= (int) $counts['out'] ?></span></div>
    <div class="stat-card"><span class="stat-label">Dishes blocked by stock</span><span class="stat-value"><?= (int) $blockedDishes ?></span></div>
  </div>
  <?php if ($criticalNames): ?>
    <p class="msg-banner" role="alert"><strong>Out of stock:</strong> <?= e(implode(', ', $criticalNames)) ?>. Dishes that need these cannot be ordered until stock is added.</p>
  <?php endif; ?>

  <section class="admin-panel">
    <header class="panel-head"><h2>Stock levels</h2></header>
    <?php if ($ingredients): ?>
    <div class="pos-search-row" style="margin-bottom:.8rem;">
      <input type="search" id="inv-search" class="log-filter-input" placeholder="Search ingredients" aria-label="Search ingredients" autocomplete="off">
      <select id="inv-state" class="log-filter-input" aria-label="Filter by status">
        <option value="all">All statuses</option>
        <option value="low">Low stock</option>
        <option value="out">Out of stock</option>
        <option value="ok">In stock</option>
        <option value="inactive">Inactive (<?= (int) $inactiveCount ?>)</option>
      </select>
    </div>
    <?php endif; ?>
    <?php if (!$ingredients): ?>
      <div class="empty-state"><p>No ingredients yet. Add your first ingredient below.</p></div>
    <?php else: ?>
    <div class="admin-table-wrap"><table class="admin-table">
      <thead><tr><th>Ingredient</th><th>In stock</th><th>Minimum</th><th>Status</th><th>Adjust stock</th></tr></thead>
      <tbody>
      <?php foreach ($ingredients as $ing): $state = ingredient_state($ing); $inactive = (int) $ing['is_active'] !== 1; ?>
        <tr data-inv-row data-name="<?= e(mb_strtolower($ing['name'])) ?>" data-state="<?= $inactive ? 'inactive' : e($state) ?>"<?= $inactive ? ' style="opacity:.55"' : '' ?>>
          <td data-label="Ingredient"><strong><?= e($ing['name']) ?></strong><?= $inactive ? ' <span class="muted">(inactive)</span>' : '' ?></td>
          <td data-label="In stock"><?= e(inventory_fmt($ing['quantity'])) ?> <?= e($ing['unit']) ?></td>
          <td data-label="Minimum">
            <form method="post" class="inv-adjust">
              <?= csrf_field() ?>
              <input type="hidden" name="action" value="min">
              <input type="hidden" name="ingredient_id" value="<?= (int) $ing['id'] ?>">
              <input type="number" name="min_stock" class="log-filter-input" min="0" step="0.001" value="<?= e(inventory_fmt($ing['min_stock'])) ?>" aria-label="Minimum stock for <?= e($ing['name']) ?>">
              <button type="submit" class="log-btn-ghost">Set</button>
            </form>
          </td>
          <td data-label="Status"><?php if ($inactive): ?><span class="muted">&ndash;</span><?php else: ?><span class="res-status res-status-<?= e($stateBadge[$state][0]) ?>"><?= e($stateBadge[$state][1]) ?></span><?php endif; ?></td>
          <td class="col-actions" data-label="Adjust stock">
            <form method="post" class="inv-adjust">
              <?= csrf_field() ?>
              <input type="hidden" name="action" value="adjust">
              <input type="hidden" name="ingredient_id" value="<?= (int) $ing['id'] ?>">
              <select name="reason" class="log-filter-input" aria-label="Adjustment type">
                <?php foreach (inventory_reasons() as $k => $label): ?><option value="<?= e($k) ?>"><?= e($label) ?></option><?php endforeach; ?>
              </select>
              <input type="number" name="amount" class="log-filter-input" min="0" step="0.001" required placeholder="Amount" aria-label="Amount">
              <input type="text" name="note" class="log-filter-input" maxlength="255" placeholder="Note (optional)" aria-label="Note">
              <button type="submit" class="log-btn-ghost">Save</button>
            </form>
            <form method="post" class="inv-adjust">
              <?= csrf_field() ?>
              <input type="hidden" name="action" value="active">
              <input type="hidden" name="ingredient_id" value="<?= (int) $ing['id'] ?>">
              <input type="hidden" name="active" value="<?= $inactive ? '1' : '0' ?>">
              <button type="submit" class="log-btn-ghost"><?= $inactive ? 'Reactivate' : 'Deactivate' ?></button>
            </form>
          </td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table></div>
    <p class="muted" id="inv-none" hidden>No ingredients match your search.</p>
    <?php endif; ?>
  </section>

  <section class="admin-panel">
    <header class="panel-head"><h2>Ingredient usage, last 7 days</h2></header>
    <?php if (!$usage7): ?>
      <div class="empty-state"><p>No ingredient usage recorded in the last 7 days.</p></div>
    <?php else: ?>
    <div class="admin-table-wrap"><table class="admin-table">
      <thead><tr><th>Ingredient</th><th>Used</th></tr></thead>
      <tbody>
      <?php foreach ($usage7 as $u): ?>
        <tr><td data-label="Ingredient"><strong><?= e($u['name']) ?></strong></td><td data-label="Used"><?= e(inventory_fmt($u['used'])) ?> <?= e($u['unit']) ?></td></tr>
      <?php endforeach; ?>
      </tbody>
    </table></div>
    <?php endif; ?>
  </section>

  <section class="admin-panel">
    <header class="panel-head"><h2>Add ingredient</h2></header>
    <form method="post" class="inv-adjust">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="add">
      <input type="text" name="name" class="log-filter-input" required minlength="2" maxlength="100" placeholder="Ingredient name" aria-label="Ingredient name">
      <select name="unit" class="log-filter-input" aria-label="Unit">
        <?php foreach (inventory_units() as $u): ?><option value="<?= e($u) ?>"><?= e($u) ?></option><?php endforeach; ?>
      </select>
      <input type="number" name="quantity" class="log-filter-input" min="0" step="0.001" placeholder="Current stock" aria-label="Current stock">
      <input type="number" name="min_stock" class="log-filter-input" min="0" step="0.001" placeholder="Minimum level" aria-label="Minimum level">
      <button type="submit" class="btn-admin-primary">Add ingredient</button>
    </form>
  </section>

  <section class="admin-panel">
    <header class="panel-head"><h2>Dishes and their ingredients</h2></header>
    <p class="muted">A dish that uses an ingredient is shown as unavailable to customers when that ingredient runs short. Dishes with no ingredients listed are not affected. Stock is deducted when the kitchen starts preparing an order.</p>
    <?php if ($canRecipes): ?>
    <form method="post" class="inv-adjust">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="recipe_set">
      <select name="menu_item_id" class="log-filter-input" required aria-label="Dish">
        <option value="">Dish&hellip;</option>
        <?php foreach ($menuItems as $mi): ?><option value="<?= (int) $mi['id'] ?>"><?= e($mi['name']) ?></option><?php endforeach; ?>
      </select>
      <select name="ingredient_id" class="log-filter-input" required aria-label="Ingredient">
        <option value="">Ingredient&hellip;</option>
        <?php foreach ($ingredients as $ing): if ((int) $ing['is_active'] !== 1) continue; ?><option value="<?= (int) $ing['id'] ?>"><?= e($ing['name']) ?> (<?= e($ing['unit']) ?>)</option><?php endforeach; ?>
      </select>
      <input type="number" name="qty_per_serving" class="log-filter-input" min="0.001" step="0.001" required placeholder="Per serving" aria-label="Amount per serving">
      <button type="submit" class="btn-admin-primary">Save link</button>
    </form>
    <?php endif; ?>
    <?php if (!$recipes): ?>
      <div class="empty-state"><p>No dishes are linked to ingredients yet.</p></div>
    <?php else: ?>
    <div class="admin-table-wrap"><table class="admin-table">
      <thead><tr><th>Dish</th><th>Ingredient</th><th>Per serving</th><?= $canRecipes ? '<th></th>' : '' ?></tr></thead>
      <tbody>
      <?php foreach ($recipes as $rc): ?>
        <tr>
          <td data-label="Dish"><?= e($rc['item_name']) ?></td>
          <td data-label="Ingredient"><?= e($rc['ingredient_name']) ?></td>
          <td data-label="Per serving"><?= e(inventory_fmt($rc['qty_per_serving'])) ?> <?= e($rc['unit']) ?></td>
          <?php if ($canRecipes): ?>
          <td class="col-actions" data-label="">
            <form method="post" class="inline-form" data-confirm="Remove this ingredient from the dish?">
              <?= csrf_field() ?>
              <input type="hidden" name="action" value="recipe_remove">
              <input type="hidden" name="menu_item_id" value="<?= (int) $rc['menu_item_id'] ?>">
              <input type="hidden" name="ingredient_id" value="<?= (int) $rc['ingredient_id'] ?>">
              <button type="submit" class="log-btn-ghost">Remove</button>
            </form>
          </td>
          <?php endif; ?>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table></div>
    <?php endif; ?>
  </section>

  <section class="admin-panel">
    <header class="panel-head"><h2>Recent stock movements</h2></header>
    <?php if (!$movements): ?>
      <div class="empty-state"><p>No stock movements recorded yet.</p></div>
    <?php else: ?>
    <div class="admin-table-wrap"><table class="admin-table">
      <thead><tr><th>When</th><th>Ingredient</th><th>Type</th><th>Change</th><th>After</th><th>By</th><th>Note</th></tr></thead>
      <tbody>
      <?php foreach ($movements as $mv): ?>
        <tr>
          <td data-label="When"><?= e(date('M j, g:i A', strtotime((string) $mv['created_at']))) ?></td>
          <td data-label="Ingredient"><?= e($mv['ingredient_name']) ?></td>
          <td data-label="Type"><?= e($reasonLabels[$mv['reason']] ?? $mv['reason']) ?></td>
          <td data-label="Change"><?= ((float) $mv['change_qty'] > 0 ? '+' : '') . e(inventory_fmt($mv['change_qty'])) ?> <?= e($mv['unit']) ?></td>
          <td data-label="After"><?= e(inventory_fmt($mv['quantity_after'])) ?> <?= e($mv['unit']) ?></td>
          <td data-label="By"><?= e($mv['user_name'] ?? 'System') ?></td>
          <td data-label="Note"><?= e($mv['note'] ?? '') ?></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table></div>
    <?php endif; ?>
  </section>
</div>
<?php include __DIR__ . '/../includes/footer.php'; ?>
