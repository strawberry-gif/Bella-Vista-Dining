<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';

require_role('admin');
$user = current_user();

$validStatuses = ['all', 'new', 'read', 'replied'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();

    $action = post('action');
    $id     = (int) post('message_id');
    $status = post('status');

    if ($action === 'set_status') {
        if ($id <= 0 || !in_array($status, ['new', 'read', 'replied'], true)) {
            set_flash('error', 'Invalid message or status.');
            redirect(BASE_URL . '/admin/inbox.php');
        }

        $stmt = $pdo->prepare("SELECT id, subject FROM contact_messages WHERE id = ? LIMIT 1");
        $stmt->execute([$id]);
        $row = $stmt->fetch();

        if (!$row) {
            set_flash('error', 'Message not found.');
            redirect(BASE_URL . '/admin/inbox.php');
        }

        $upd = $pdo->prepare("UPDATE contact_messages SET status = ? WHERE id = ?");
        $upd->execute([$status, $id]);

        log_activity('inbox_status', 'Marked message #' . $id . ' as ' . $status, (int) $user['id']);
        set_flash('success', 'Message marked as ' . $status . '.');
        redirect(BASE_URL . '/admin/inbox.php' . (get('status') !== '' ? '?status=' . urlencode(get('status')) : ''));
    }

    if ($action === 'delete') {
        if ($id <= 0) {
            set_flash('error', 'Invalid message.');
            redirect(BASE_URL . '/admin/inbox.php');
        }

        $stmt = $pdo->prepare("SELECT subject FROM contact_messages WHERE id = ? LIMIT 1");
        $stmt->execute([$id]);
        $row = $stmt->fetch();

        if (!$row) {
            set_flash('error', 'Message not found.');
            redirect(BASE_URL . '/admin/inbox.php');
        }

        $del = $pdo->prepare("DELETE FROM contact_messages WHERE id = ?");
        $del->execute([$id]);

        log_activity('inbox_delete', 'Deleted message #' . $id . ' (' . $row['subject'] . ')', (int) $user['id']);
        set_flash('success', 'Message deleted.');
        redirect(BASE_URL . '/admin/inbox.php');
    }
}

$statusFilter = get('status', 'all');
if (!in_array($statusFilter, $validStatuses, true)) $statusFilter = 'all';

$search = get('search', '');

$where  = [];
$params = [];

if ($statusFilter !== 'all') {
    $where[] = "cm.status = :status";
    $params[':status'] = $statusFilter;
}
if ($search !== '') {
    $where[] = "(cm.name LIKE :s1 OR cm.email LIKE :s2 OR cm.subject LIKE :s3 OR cm.message LIKE :s4)";
    $params[':s1'] = $params[':s2'] = $params[':s3'] = $params[':s4'] = '%' . $search . '%';
}

$sql = "
    SELECT cm.id, cm.user_id, cm.name, cm.email, cm.subject, cm.message,
           cm.status, cm.created_at,
           u.role AS user_role
    FROM contact_messages cm
    LEFT JOIN users u ON u.id = cm.user_id
";
if ($where) $sql .= " WHERE " . implode(' AND ', $where);
$sql .= " ORDER BY (cm.status = 'new') DESC, cm.created_at DESC, cm.id DESC";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$messages = $stmt->fetchAll();

$counts = ['all' => 0, 'new' => 0, 'read' => 0, 'replied' => 0];
$countStmt = $pdo->query("SELECT status, COUNT(*) AS n FROM contact_messages GROUP BY status");
while ($r = $countStmt->fetch()) {
    if (isset($counts[$r['status']])) $counts[$r['status']] = (int) $r['n'];
}
$counts['all'] = array_sum($counts);

$base      = '../';
$pageTitle = 'Inbox';
include __DIR__ . '/../includes/header.php';
include __DIR__ . '/../includes/admin-nav.php';
?>

<div class="admin-shell">

  <header class="admin-page-head">
    <div>
      <h1>Guest inbox (legacy)</h1>
      <p class="admin-page-sub">Older contact-form messages. Two-way conversations with customers and staff now live under <a href="<?= e(BASE_URL) ?>/admin/messages.php">Messages</a>; signed-in customers' earlier messages are kept there.</p>
      <p class="admin-page-sub">Contact messages sent from the customer site.</p>
    </div>
  </header>

  <section class="admin-stats">
    <div class="stat-card">
      <span class="stat-label">Total</span>
      <span class="stat-value"><?= (int) $counts['all'] ?></span>
    </div>
    <div class="stat-card">
      <span class="stat-label">New</span>
      <span class="stat-value"><?= (int) $counts['new'] ?></span>
    </div>
    <div class="stat-card">
      <span class="stat-label">Read</span>
      <span class="stat-value"><?= (int) $counts['read'] ?></span>
    </div>
    <div class="stat-card">
      <span class="stat-label">Replied</span>
      <span class="stat-value"><?= (int) $counts['replied'] ?></span>
    </div>
  </section>

  <form class="log-filters" method="get">
    <div class="log-filter log-filter-grow">
      <label class="log-filter-label" for="search">Search</label>
      <input type="text" id="search" name="search" class="log-filter-input"
             value="<?= e($search) ?>" placeholder="Name, email, subject, or message…">
    </div>

    <div class="log-filter">
      <label class="log-filter-label" for="status">Status</label>
      <select id="status" name="status" class="log-filter-input">
        <option value="all"     <?= $statusFilter === 'all'     ? 'selected' : '' ?>>All</option>
        <option value="new"     <?= $statusFilter === 'new'     ? 'selected' : '' ?>>New</option>
        <option value="read"    <?= $statusFilter === 'read'    ? 'selected' : '' ?>>Read</option>
        <option value="replied" <?= $statusFilter === 'replied' ? 'selected' : '' ?>>Replied</option>
      </select>
    </div>

    <div class="log-filter-actions">
      <button type="submit" class="log-btn-primary">Filter</button>
      <a class="log-btn-ghost" href="<?= e(BASE_URL) ?>/admin/inbox.php">Reset</a>
    </div>
  </form>

  <?php if (empty($messages)): ?>
    <div class="admin-panel">
      <div class="empty-state">
        <p>No messages match those filters.</p>
      </div>
    </div>
  <?php else: ?>

    <div class="inbox-list">
      <?php foreach ($messages as $m): ?>
        <article class="inbox-item inbox-item-<?= e($m['status']) ?>">

          <header class="inbox-item-head">
            <div class="inbox-item-meta">
              <span class="inbox-item-status inbox-item-status-<?= e($m['status']) ?>">
                <?= e($m['status']) ?>
              </span>
              <span class="inbox-item-subject"><?= e($m['subject']) ?></span>
            </div>
            <time class="inbox-item-time" datetime="<?= e($m['created_at']) ?>">
              <?= e(date('M j, Y · g:i A', strtotime($m['created_at']))) ?>
            </time>
          </header>

          <div class="inbox-item-from">
            <strong><?= e($m['name']) ?></strong>
            <a href="mailto:<?= e($m['email']) ?>" class="inbox-item-email"><?= e($m['email']) ?></a>
            <?php if (!empty($m['user_role'])): ?>
              <span class="pill pill-type-<?= e($m['user_role'] === 'customer' ? 'standard' : ($m['user_role'] === 'staff' ? 'family' : 'vip')) ?>" style="margin-left:.4rem;">
                <?= e($m['user_role']) ?>
              </span>
            <?php else: ?>
              <span class="pill" style="margin-left:.4rem;">guest</span>
            <?php endif; ?>
          </div>

          <div class="inbox-item-body"><?= nl2br(e($m['message'])) ?></div>

          <footer class="inbox-item-foot">
            <form method="post" class="inbox-status-form">
              <?= csrf_field() ?>
              <input type="hidden" name="action" value="set_status">
              <input type="hidden" name="message_id" value="<?= (int) $m['id'] ?>">
              <input type="hidden" name="status" value="<?= $m['status'] === 'new' ? 'read' : ($m['status'] === 'read' ? 'replied' : 'new') ?>">
              <button type="submit" class="btn-row">
                <?php if ($m['status'] === 'new'): ?>
                  Mark as read
                <?php elseif ($m['status'] === 'read'): ?>
                  Mark as replied
                <?php else: ?>
                  Reopen (mark new)
                <?php endif; ?>
              </button>
            </form>

            <form method="post" class="inbox-status-form" data-confirm="Delete this message permanently?">
              <?= csrf_field() ?>
              <input type="hidden" name="action" value="delete">
              <input type="hidden" name="message_id" value="<?= (int) $m['id'] ?>">
              <button type="submit" class="btn-row btn-row-danger">Delete</button>
            </form>
          </footer>

        </article>
      <?php endforeach; ?>
    </div>

  <?php endif; ?>

</div>

<?php include __DIR__ . '/../includes/footer.php'; ?>