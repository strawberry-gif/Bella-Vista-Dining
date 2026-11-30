<?php
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/notifications.php';

require_login();
$user = current_user();


$openId = (int) get('open', '0');
if ($openId > 0) {
    $notification = notif_get($openId, $user);
    if ($notification) {
        notif_mark_read($openId, $user);
        $target = (string) ($notification['link'] ?? '');
        if ($target !== '' && strpos($target, BASE_URL . '/') === 0) {
            redirect($target);
        }
    }
    redirect(BASE_URL . '/notifications.php');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    if (post('action') === 'read_all') {
        $n = notif_mark_all_read($user);
        set_flash('success', $n . ' notification' . ($n === 1 ? '' : 's') . ' marked read.');
    }
    redirect(BASE_URL . '/notifications.php');
}

$unreadOnly = get('unread') === '1';
$page       = max(1, (int) get('page', '1'));
$perPage    = 25;
$rows       = notif_list($user, $perPage, ($page - 1) * $perPage, $unreadOnly);
$unread     = notif_unread_count($user);

$home = BASE_URL . '/';
switch ($user['role']) {
    case 'customer': $home = BASE_URL . '/customer/home.php'; break;
    case 'staff':    $home = BASE_URL . '/staff/index.php'; break;
    case 'admin':    $home = BASE_URL . '/admin/insights.php'; break;
    case 'manager':  $home = BASE_URL . '/manager/index.php'; break;
    case 'kitchen':  $home = BASE_URL . '/kitchen/index.php'; break;
}

$base      = '';
$pageTitle = 'Notifications';
include __DIR__ . '/includes/header.php';
?>
<main class="notif-page">
  <div class="notif-page__head">
    <div>
      <a class="notif-page__back" href="<?= e($home) ?>">&larr; Back</a>
      <h1>Notifications</h1>
      <p class="muted"><?= $unread ?> unread</p>
    </div>
    <div class="notif-page__actions">
      <a class="notif-page__btn<?= $unreadOnly ? ' is-on' : '' ?>" href="?unread=<?= $unreadOnly ? '0' : '1' ?>">
        <?= $unreadOnly ? 'Show all' : 'Unread only' ?>
      </a>
      <?php if ($unread > 0): ?>
        <form method="post" class="notif-page__form">
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="read_all">
          <button type="submit" class="notif-page__btn">Mark all read</button>
        </form>
      <?php endif; ?>
    </div>
  </div>

  <?php if (!$rows): ?>
    <div class="notif-page__empty">
      <p><?= $unreadOnly ? 'Nothing unread.' : 'No notifications yet.' ?></p>
    </div>
  <?php else: ?>
    <ul class="notif-history">
      <?php foreach ($rows as $n): ?>
        <li class="notif-history__item<?= (int) $n['is_read'] === 0 ? ' is-unread' : '' ?>">
          <span class="notif-history__icon" aria-hidden="true"><?= notif_type_icon((string) $n['type']) ?></span>
          <div class="notif-history__main">
            <a class="notif-history__title" href="<?= e(BASE_URL . '/notifications.php?open=' . (int) $n['id']) ?>">
              <?= e($n['title']) ?>
            </a>
            <?php if (!empty($n['body'])): ?><p><?= e($n['body']) ?></p><?php endif; ?>
            <time datetime="<?= e($n['created_at']) ?>"><?= e(date('M j, Y g:i A', strtotime((string) $n['created_at']))) ?></time>
          </div>
          <?php if ((int) $n['is_read'] === 0): ?>
            <span class="notif-history__dot" aria-label="Unread"></span>
          <?php endif; ?>
        </li>
      <?php endforeach; ?>
    </ul>

    <nav class="notif-page__pager" aria-label="Pages">
      <?php if ($page > 1): ?>
        <a class="notif-page__btn" href="?page=<?= $page - 1 ?><?= $unreadOnly ? '&unread=1' : '' ?>">&larr; Newer</a>
      <?php endif; ?>
      <?php if (count($rows) === $perPage): ?>
        <a class="notif-page__btn" href="?page=<?= $page + 1 ?><?= $unreadOnly ? '&unread=1' : '' ?>">Older &rarr;</a>
      <?php endif; ?>
    </nav>
  <?php endif; ?>
</main>
<?php include __DIR__ . '/includes/footer.php'; ?>
