<?php

require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/table-qr.php';

$token = strtolower(get('t'));
$table = table_by_qr_token($token);
$valid = $table && (int) $table['is_active'] === 1;

$menu = [];
if ($valid) {
    $items = $pdo->query("SELECT name, description, price, category FROM menu_items WHERE status = 'available' ORDER BY category ASC, name ASC")->fetchAll();
    foreach ($items as $it) {
        $menu[$it['category']][] = $it;
    }
}
$viewer = current_user();

$base      = '';
$pageTitle = $valid ? 'Table ' . $table['table_number'] : 'Table';
$extraJs   = ['js/table-guest.js'];
http_response_code($valid ? 200 : 404);
include __DIR__ . '/includes/header.php';
?>
<main class="tg-shell">
  <header class="tg-head">
    <span class="tg-logo bv-logo bv-logo--lockup">
      <img class="bv-logo__img bv-logo__img--monogram" src="<?= e(brand_logo_url('logo-monogram.png')) ?>" alt="" aria-hidden="true" decoding="async">
      <img class="bv-logo__img bv-logo__img--wordmark" src="<?= e(brand_logo_url('logo-wordmark.png')) ?>" alt="<?= e(brand_name()) ?>" decoding="async">
    </span>
  </header>

  <?php if (!$valid): ?>
    <section class="tg-card">
      <h1>This table code isn't valid</h1>
      <p>The code may have been replaced. Please ask a team member for help.</p>
    </section>
  <?php else: ?>
    <section class="tg-card">
      <p class="tg-eyebrow">You are at</p>
      <h1>Table <?= e($table['table_number']) ?></h1>
      <p class="tg-sub"><?= e(ucfirst($table['table_type'])) ?> · seats up to <?= (int) $table['capacity'] ?></p>
    </section>

    <section class="tg-card" aria-labelledby="tg-help">
      <h2 id="tg-help">Need something?</h2>
      <form id="tg-form" data-endpoint="<?= e(BASE_URL) ?>/api/table-request.php">
        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
        <input type="hidden" name="t" value="<?= e($token) ?>">
        <div class="tg-types" role="group" aria-label="Request type">
          <?php foreach (TABLE_REQUEST_TYPES as $k => $label): ?>
            <label class="tg-type"><input type="radio" name="type" value="<?= e($k) ?>"<?= $k === 'assistance' ? ' checked' : '' ?>><span><?= e($label) ?></span></label>
          <?php endforeach; ?>
        </div>
        <label class="tg-note" for="tg-note">Note for the team <span>(optional)</span></label>
        <input id="tg-note" type="text" name="note" maxlength="200" autocomplete="off">
        <button type="submit" class="tg-btn">Send request</button>
        <p class="tg-status" id="tg-status" role="status" aria-live="polite"></p>
      </form>
      <?php if ($viewer && $viewer['role'] === 'customer'): ?>
        <p class="tg-alt"><a href="<?= e(BASE_URL) ?>/customer/messages.php?new=1">Send the restaurant a message instead</a></p>
      <?php else: ?>
        <p class="tg-alt">Prefer to talk? <a href="<?= e(BASE_URL) ?>/?auth=signin">Sign in</a> to message the team about a booking.</p>
      <?php endif; ?>
    </section>

    <section class="tg-card" aria-labelledby="tg-menu">
      <h2 id="tg-menu">Menu</h2>
      <?php if (!$menu): ?>
        <p>No menu items are available right now.</p>
      <?php else: foreach ($menu as $cat => $list): ?>
        <h3 class="tg-cat"><?= e($cat) ?></h3>
        <ul class="tg-menu">
          <?php foreach ($list as $it): ?>
            <li>
              <span class="tg-item"><strong><?= e($it['name']) ?></strong><?php if (!empty($it['description'])): ?><small><?= e($it['description']) ?></small><?php endif; ?></span>
              <span class="tg-price">₱<?= number_format((float) $it['price'], 2) ?></span>
            </li>
          <?php endforeach; ?>
        </ul>
      <?php endforeach; endif; ?>
    </section>
  <?php endif; ?>
</main>
<?php include __DIR__ . '/includes/footer.php'; ?>
