<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/ordering.php';

require_role('admin');
$user = current_user();

$errors  = [];
$editing = null;
$form    = ['name' => '', 'description' => '', 'price' => '', 'category' => '', 'image' => '', 'status' => 'available'];

function menu_validate(array $in): array {
    $errs = [];
    $out  = [
        'name'        => trim((string) ($in['name'] ?? '')),
        'description' => trim((string) ($in['description'] ?? '')),
        'price'       => trim((string) ($in['price'] ?? '')),
        'category'    => trim((string) ($in['category'] ?? '')),
        'image'       => trim((string) ($in['image'] ?? '')),
        'status'      => (string) ($in['status'] ?? 'available'),
    ];

    if ($out['name'] === '' || mb_strlen($out['name']) > 120) {
        $errs[] = 'Name is required (max 120 characters).';
    }
    if (!in_array($out['category'], menu_category_names(), true)) {
        $errs[] = 'Choose one of the three official menu categories.';
    }
    if (!preg_match('/^\d{1,8}(\.\d{1,2})?$/', $out['price'])) {
        $errs[] = 'Price must be a number such as 350 or 350.50.';
    }
    if (mb_strlen($out['description']) > 2000) {
        $errs[] = 'Description is too long (max 2000 characters).';
    }
    if ($out['image'] !== '' && !preg_match('/^[A-Za-z0-9._-]{1,100}\.(jpg|jpeg|png|webp)$/i', $out['image'])) {
        $errs[] = 'Image must be a file name ending in .jpg, .jpeg, .png or .webp (file goes in assets/img/menu/).';
    }
    if (!in_array($out['status'], ['available', 'unavailable'], true)) {
        $errs[] = 'Invalid status.';
    }

    return [$out, $errs];
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = (string) post('action');
    $id     = (int) post('id', '0');

    if ($action === 'create' || $action === 'update') {
        [$form, $errors] = menu_validate($_POST);

        if (empty($errors)) {
            try {
                if ($action === 'create') {
                    $stmt = $pdo->prepare("
                        INSERT INTO menu_items (name, description, price, category, image, status)
                        VALUES (?, ?, ?, ?, ?, ?)
                    ");
                    $stmt->execute([$form['name'], $form['description'], $form['price'], $form['category'],
                                    $form['image'] !== '' ? $form['image'] : null, $form['status']]);
                    log_activity('menu_create', 'Added menu item: ' . $form['name']);
                    set_flash('success', 'Menu item added.');
                } else {
                    $stmt = $pdo->prepare("
                        UPDATE menu_items
                        SET name = ?, description = ?, price = ?, category = ?, image = ?, status = ?
                        WHERE id = ?
                    ");
                    $stmt->execute([$form['name'], $form['description'], $form['price'], $form['category'],
                                    $form['image'] !== '' ? $form['image'] : null, $form['status'], $id]);
                    log_activity('menu_update', 'Updated menu item #' . $id . ': ' . $form['name']);
                    set_flash('success', 'Menu item updated.');
                }
                redirect(BASE_URL . '/admin/menu.php');
            } catch (PDOException $e) {
                error_log('admin/menu.php save failed: ' . $e->getMessage());
                $errors[] = 'Could not save the menu item. Please try again.';
            }
        }
        if ($action === 'update') {
            $editing = ['id' => $id];
        }
    } elseif ($action === 'toggle' && $id > 0) {
        $pdo->prepare("UPDATE menu_items SET status = IF(status = 'available', 'unavailable', 'available') WHERE id = ?")->execute([$id]);
        log_activity('menu_toggle', 'Toggled availability of menu item #' . $id);
        set_flash('success', 'Availability updated.');
        redirect(BASE_URL . '/admin/menu.php');
    } elseif ($action === 'delete' && $id > 0) {
        $pdo->prepare("DELETE FROM menu_items WHERE id = ?")->execute([$id]);
        log_activity('menu_delete', 'Deleted menu item #' . $id);
        set_flash('success', 'Menu item deleted.');
        redirect(BASE_URL . '/admin/menu.php');
    }
}

$editId = (int) get('edit', '0');
if ($editId > 0 && $editing === null) {
    $stmt = $pdo->prepare("SELECT * FROM menu_items WHERE id = ?");
    $stmt->execute([$editId]);
    $row = $stmt->fetch();
    if ($row) {
        $editing = $row;
        $form = [
            'name' => $row['name'], 'description' => (string) $row['description'], 'price' => (string) $row['price'],
            'category' => $row['category'], 'image' => (string) ($row['image'] ?? ''), 'status' => $row['status'],
        ];
    }
}

$items = $pdo->query("SELECT * FROM menu_items ORDER BY category ASC, name ASC")->fetchAll();
$categoryList = $pdo->query("SELECT DISTINCT category FROM menu_items ORDER BY category")->fetchAll(PDO::FETCH_COLUMN);

$base      = '../';
$pageTitle = 'Menu';
include __DIR__ . '/../includes/header.php';
include __DIR__ . '/../includes/admin-nav.php';
?>

<div class="admin-shell">

  <header class="admin-page-head">
    <div>
      <h1>Menu</h1>
      <p class="admin-page-sub">Items appear on the customer menu and ordering cart. Unavailable items are shown as unavailable and cannot be ordered.</p>
    </div>
  </header>

  <?php if (!empty($errors)): ?>
    <div class="admin-panel">
      <ul class="menu-errors">
        <?php foreach ($errors as $err): ?><li><?= e($err) ?></li><?php endforeach; ?>
      </ul>
    </div>
  <?php endif; ?>

  <section class="admin-panel">
    <h2 class="menu-form-title"><?= $editing ? 'Edit menu item' : 'Add a menu item' ?></h2>
    <form method="post" class="menu-form">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="<?= $editing ? 'update' : 'create' ?>">
      <?php if ($editing): ?><input type="hidden" name="id" value="<?= (int) $editing['id'] ?>"><?php endif; ?>

      <div class="menu-form-grid">
        <div class="log-filter log-filter-grow">
          <label class="log-filter-label" for="m-name">Name</label>
          <input class="log-filter-input" id="m-name" name="name" maxlength="120" required value="<?= e($form['name']) ?>">
        </div>
        <div class="log-filter">
          <label class="log-filter-label" for="m-category">Category</label>
          <select class="log-filter-input" id="m-category" name="category" required>
            <?php foreach (menu_category_names() as $c): ?>
              <option value="<?= e($c) ?>" <?= $form['category'] === $c ? 'selected' : '' ?>><?= e($c) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="log-filter">
          <label class="log-filter-label" for="m-price">Price (₱)</label>
          <input class="log-filter-input" id="m-price" name="price" inputmode="decimal" required value="<?= e($form['price']) ?>">
        </div>
        <div class="log-filter">
          <label class="log-filter-label" for="m-status">Status</label>
          <select class="log-filter-input" id="m-status" name="status">
            <option value="available" <?= $form['status'] === 'available' ? 'selected' : '' ?>>Available</option>
            <option value="unavailable" <?= $form['status'] === 'unavailable' ? 'selected' : '' ?>>Unavailable</option>
          </select>
        </div>
      </div>

      <div class="menu-form-grid">
        <div class="log-filter log-filter-grow">
          <label class="log-filter-label" for="m-desc">Description</label>
          <textarea class="log-filter-input" id="m-desc" name="description" rows="2" maxlength="2000"><?= e($form['description']) ?></textarea>
        </div>
        <div class="log-filter">
          <label class="log-filter-label" for="m-image">Image file (optional)</label>
          <input class="log-filter-input" id="m-image" name="image" maxlength="110" placeholder="crispy-pata.jpg" value="<?= e($form['image']) ?>">
        </div>
      </div>

      <div class="log-filter-actions">
        <button type="submit" class="log-btn-primary"><?= $editing ? 'Save changes' : 'Add item' ?></button>
        <?php if ($editing): ?><a class="log-btn-ghost" href="<?= e(BASE_URL) ?>/admin/menu.php">Cancel</a><?php endif; ?>
      </div>
      <p class="menu-form-hint">Upload the photo to <code>assets/img/menu/</code> first, then enter its file name here.</p>
    </form>
  </section>

  <div class="log-summary"><strong><?= count($items) ?></strong> menu item<?= count($items) === 1 ? '' : 's' ?></div>

  <?php if (empty($items)): ?>
    <div class="admin-panel"><div class="empty-state"><p>No menu items yet.</p></div></div>
  <?php else: ?>
    <div class="log-table-wrap">
      <table class="log-table">
        <thead>
          <tr><th>Item</th><th>Category</th><th>Price</th><th>Status</th><th>Actions</th></tr>
        </thead>
        <tbody>
          <?php foreach ($items as $it): ?>
            <tr>
              <td>
                <div><?= e($it['name']) ?></div>
                <div class="log-meta-small"><?= e(mb_substr((string) $it['description'], 0, 80)) ?></div>
              </td>
              <td><?= e($it['category']) ?></td>
              <td>₱<?= number_format((float) $it['price'], 2) ?></td>
              <td><?= $it['status'] === 'available' ? 'Available' : 'Hidden' ?></td>
              <td class="menu-actions">
                <a class="log-btn-ghost" href="<?= e(BASE_URL) ?>/admin/menu.php?edit=<?= (int) $it['id'] ?>">Edit</a>
                <form method="post" class="menu-inline">
                  <?= csrf_field() ?>
                  <input type="hidden" name="action" value="toggle">
                  <input type="hidden" name="id" value="<?= (int) $it['id'] ?>">
                  <button type="submit" class="log-btn-ghost"><?= $it['status'] === 'available' ? 'Hide' : 'Show' ?></button>
                </form>
                <form method="post" class="menu-inline" data-confirm="Delete this menu item permanently?">
                  <?= csrf_field() ?>
                  <input type="hidden" name="action" value="delete">
                  <input type="hidden" name="id" value="<?= (int) $it['id'] ?>">
                  <button type="submit" class="log-btn-ghost">Delete</button>
                </form>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>

</div>

<?php include __DIR__ . '/../includes/footer.php'; ?>
