<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/reservation.php';


require_role('manager');
$user = current_user();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $id     = (int) post('id');
    $desc   = post('description');
    $price  = post('price');
    $status = post('status');

    $st = $pdo->prepare("SELECT id, name, description, price, status FROM menu_items WHERE id = ?");
    $st->execute([$id]);
    $old = $st->fetch();

    if (!$old) {
        set_flash('error', 'Menu item not found.');
    } elseif (!preg_match('/^\d{1,6}(\.\d{1,2})?$/', $price) || (float) $price <= 0) {
        set_flash('error', 'Price must be a positive amount such as 350 or 350.50.');
    } elseif (mb_strlen($desc) > 2000) {
        set_flash('error', 'Description is too long.');
    } elseif (!in_array($status, ['available', 'unavailable'], true)) {
        set_flash('error', 'Invalid availability.');
    } else {
        $pdo->prepare("UPDATE menu_items SET description = ?, price = ?, status = ? WHERE id = ?")
            ->execute([$desc, number_format((float) $price, 2, '.', ''), $status, $id]);
        $changes = [];
        if (round((float) $old['price'], 2) !== round((float) $price, 2)) $changes[] = 'price ' . number_format((float) $old['price'], 2) . ' to ' . number_format((float) $price, 2);
        if ($old['status'] !== $status) $changes[] = 'availability ' . $old['status'] . ' to ' . $status;
        if ((string) $old['description'] !== $desc) $changes[] = 'description';
        log_activity('menu_manager_update', 'Menu #' . $id . ' ' . $old['name'] . ': ' . ($changes ? implode(', ', $changes) : 'no change'));
        set_flash('success', $old['name'] . ' updated.');
    }
    redirect(BASE_URL . '/manager/menu.php');
}

$groups = get_menu_grouped();

$base      = '../';
$pageTitle = 'Manager - Menu';
include __DIR__ . '/../includes/header.php';
include __DIR__ . '/../includes/manager-nav.php';
?>
<div class="admin-shell">
  <header class="admin-page-head">
    <div>
      <h1>Menu and prices</h1>
      <p class="admin-page-sub">Changes appear on the customer menu and in the ordering cart immediately. Existing orders keep the price they were placed at.</p>
    </div>
  </header>

  <?php foreach ($groups as $category => $items): ?>
    <section class="admin-panel">
      <header class="panel-head"><h2><?= e($category) ?></h2></header>
      <?php if (!$items): ?><div class="empty-state"><p>No dishes in this category.</p></div><?php endif; ?>
      <?php foreach ($items as $it): ?>
        <form method="post" class="menu-form menu-row">
          <?= csrf_field() ?>
          <input type="hidden" name="id" value="<?= (int) $it['id'] ?>">
          <div class="menu-form-grid">
            <div class="log-filter"><span class="log-filter-label">Dish</span><strong><?= e($it['name']) ?></strong></div>
            <div class="log-filter">
              <label class="log-filter-label" for="p<?= (int) $it['id'] ?>">Price (₱)</label>
              <input class="log-filter-input" id="p<?= (int) $it['id'] ?>" name="price" inputmode="decimal" required value="<?= e(number_format((float) $it['price'], 2, '.', '')) ?>">
            </div>
            <div class="log-filter">
              <label class="log-filter-label" for="s<?= (int) $it['id'] ?>">Availability</label>
              <select class="log-filter-input" id="s<?= (int) $it['id'] ?>" name="status">
                <option value="available" <?= $it['status'] === 'available' ? 'selected' : '' ?>>Available</option>
                <option value="unavailable" <?= $it['status'] === 'unavailable' ? 'selected' : '' ?>>Unavailable</option>
              </select>
            </div>
          </div>
          <div class="menu-form-grid">
            <div class="log-filter log-filter-grow">
              <label class="log-filter-label" for="d<?= (int) $it['id'] ?>">Description</label>
              <textarea class="log-filter-input" id="d<?= (int) $it['id'] ?>" name="description" rows="2" maxlength="2000"><?= e((string) $it['description']) ?></textarea>
            </div>
            <div class="log-filter"><button type="submit" class="log-btn-primary">Save</button></div>
          </div>
        </form>
      <?php endforeach; ?>
    </section>
  <?php endforeach; ?>
</div>
<?php include __DIR__ . '/../includes/footer.php'; ?>
