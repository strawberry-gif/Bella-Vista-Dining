<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/reservation.php';
require_once __DIR__ . '/../includes/password-recovery.php';



require_role('admin');
$user = current_user();
$me   = (int) $user['id'];

header('Cache-Control: no-store, max-age=0');

$ready = recovery_ready();


$validStatus = ['pending', 'approved', 'rejected', 'completed', 'expired', 'all'];
$status = get('status', 'pending');
if (!in_array($status, $validStatus, true)) {
    $status = 'pending';
}
$viewId = (int) get('view', '0');
$page   = max(1, (int) get('page', '1'));

$selfUrl = BASE_URL . '/admin/password-recovery.php';
$backUrl = static function (string $status, int $viewId = 0) use ($selfUrl): string {
    $q = ['status' => $status];
    if ($viewId > 0) {
        $q['view'] = $viewId;
    }
    return $selfUrl . '?' . http_build_query($q);
};

if ($ready && ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    verify_csrf();

    $action    = post('action');
    $requestId = (int) post('request_id', '0');
    $retStatus = post('return_status', 'pending');
    if (!in_array($retStatus, $validStatus, true)) {
        $retStatus = 'pending';
    }
    $retView = (int) post('return_view', '0');

    if ($action === 'approve' || $action === 'reissue') {
        if (empty($_POST['attest'])) {
            set_flash('error', 'Please confirm that you verified the person\'s identity before approving.');
        } else {
            $res = recovery_issue(
                $requestId,
                $me,
                post('verification_method'),
                post('verification_notes'),
                $action === 'reissue'
            );
            if ($res['ok']) {
                
                $_SESSION['recovery_reveal'] = [
                    'request_id' => $requestId,
                    'code'       => $res['code'],
                    'name'       => $res['user_name'],
                    'at'         => time(),
                ];
                set_flash('success', 'Request approved. The one-time recovery code is shown below. It will not be shown again.');
            } else {
                set_flash('error', $res['error']);
            }
        }
    } elseif ($action === 'reject') {
        $res = recovery_reject($requestId, $me, post('reason'));
        set_flash($res['ok'] ? 'success' : 'error', $res['ok'] ? 'Request closed. Any unused code no longer works.' : $res['error']);
    } else {
        set_flash('error', 'Unknown action.');
    }

    redirect($backUrl($retStatus, $retView));
}

$reveal = null;
if (isset($_SESSION['recovery_reveal']) && is_array($_SESSION['recovery_reveal'])) {
    $r = $_SESSION['recovery_reveal'];
    if ((int) ($r['at'] ?? 0) > time() - 300) {      
        $reveal = $r;
    }
    unset($_SESSION['recovery_reveal']);
}

$counts = ['pending' => 0, 'approved' => 0, 'rejected' => 0, 'completed' => 0, 'expired' => 0];
$rows = [];
$total = 0;
$one = null;
$events = [];
$perPage = 25;

if ($ready) {
    recovery_expire_stale();
    $counts = recovery_status_counts();
    $counts['all'] = array_sum($counts);

    if ($viewId > 0) {
        $one = recovery_get($viewId);
        if ($one) {
            $events = recovery_events($viewId);
        }
    }
    if (!$one) {
        $total = recovery_count($status);
        $rows  = recovery_list($status, $perPage, ($page - 1) * $perPage);
    }
}
$totalPages = max(1, (int) ceil($total / $perPage));

$tabLabels = [
    'pending'   => 'Pending',
    'approved'  => 'Approved',
    'rejected'  => 'Rejected',
    'completed' => 'Completed',
    'expired'   => 'Expired',
    'all'       => 'All',
];

$fmt = static function (?string $ts): string {
    return $ts ? date('M j, Y · g:i A', strtotime($ts)) : '—';
};

$eventLabels = [
    'requested'     => 'Request received',
    'approved'      => 'Approved',
    'code_reissued' => 'New code issued',
    'rejected'      => 'Rejected',
    'revoked'       => 'Approval revoked',
    'code_failed'   => 'Wrong code entered',
    'code_locked'   => 'Code locked',
    'completed'     => 'Password changed',
    'expired'       => 'Expired',
];


function rec_admin_actions(array $r, int $meId): string {
    $id   = (int) $r['id'];
    $name = e($r['user_name']);
    $role = e($r['user_role']);
    if ((int) $r['user_id'] === $meId) {
        return '<span class="muted" style="font-size:.78rem;">Your own request: another administrator must handle it.</span>';
    }
    $out = '';
    if ($r['status'] === 'pending') {
        $out .= '<button type="button" class="btn-row" data-bs-toggle="modal" data-bs-target="#approveModal"'
              . ' data-rec-approve data-mode="approve" data-id="' . $id . '" data-name="' . $name . '" data-role="' . $role . '">Verify &amp; approve</button>';
    } elseif ($r['status'] === 'approved') {
        $out .= '<button type="button" class="btn-row" data-bs-toggle="modal" data-bs-target="#approveModal"'
              . ' data-rec-approve data-mode="reissue" data-id="' . $id . '" data-name="' . $name . '" data-role="' . $role . '">New code</button>';
    }
    if (in_array($r['status'], ['pending', 'approved'], true)) {
        $label = $r['status'] === 'approved' ? 'Revoke' : 'Reject';
        $out .= '<button type="button" class="btn-row btn-row-danger" data-bs-toggle="modal" data-bs-target="#rejectModal"'
              . ' data-rec-reject data-id="' . $id . '" data-name="' . $name . '" data-label="' . $label . '">' . $label . '</button>';
    }
    return $out;
}

$base      = '../';
$pageTitle = 'Password recovery';
include __DIR__ . '/../includes/header.php';
include __DIR__ . '/../includes/admin-nav.php';
?>

<div class="admin-shell rec-admin">

  <header class="admin-page-head">
    <div>
      <h1>Password recovery</h1>
      <p class="admin-page-sub">
        Admin-assisted resets for every account type. No e-mail is sent: you verify the person yourself, then give them a one-time code.
      </p>
    </div>
  </header>

  <?php if (!$ready): ?>
    <div class="admin-panel rec-notice rec-notice--warn" role="alert">
      <strong>The recovery tables are not in this database yet.</strong>
      Re-import <code>database/restaurant.sql</code> in phpMyAdmin (it is safe to import over an existing database; it adds the
      new tables and never deletes anything), then reload this page.
    </div>
  <?php else: ?>

    <?php if ($reveal): ?>
      <section class="admin-panel rec-reveal" aria-live="polite">
        <p class="rec-reveal__kicker">One-time recovery code &middot; request #<?= (int) $reveal['request_id'] ?></p>
        <p class="rec-reveal__for">For <strong><?= e($reveal['name']) ?></strong>. Valid for <?= (int) RECOVERY_CODE_TTL_MIN ?> minutes, usable once.</p>
        <p class="rec-reveal__code" id="rec-code" translate="no"><?= e($reveal['code']) ?></p>
        <div class="rec-reveal__actions">
          <button type="button" class="btn-admin-ghost" id="rec-copy">Copy code</button>
          <span class="muted" id="rec-copy-note" role="status"></span>
        </div>
        <p class="rec-reveal__warn">
          This is the only time the code is displayed; the system keeps just a hash. Give it to the verified person directly
          (in person if possible). Do not send it by chat or e-mail. Lost it? Use &ldquo;New code&rdquo; on the request.
        </p>
      </section>
    <?php endif; ?>

    <section class="admin-panel rec-notice">
      <strong>Before you approve:</strong> confirm the requester really owns the account by a method that does not rely on
      this website: in person, or a trusted channel already on file (for example a phone number you already know).
      Knowing a username or an e-mail address is <em>not</em> proof. You cannot approve your own request, and an
      administrator&rsquo;s request must be handled by a different administrator.
    </section>

    <?php if ($one): ?>
      <?php
        $st = (string) $one['status'];
        $methodLabel = RECOVERY_METHODS[$one['verification_method'] ?? ''] ?? '—';
      ?>
      <p><a class="log-btn-ghost" href="<?= e($backUrl($status)) ?>">&larr; Back to requests</a></p>

      <section class="admin-panel rec-detail">
        <div class="rec-detail__head">
          <h2>Request #<?= (int) $one['id'] ?> &middot; <?= e($one['user_name']) ?></h2>
          <span class="pill rec-status rec-status--<?= e($st) ?>"><?= e(ucfirst($st)) ?></span>
        </div>
        <dl class="rec-dl">
          <div><dt>Account</dt><dd><?= e($one['user_name']) ?><?php if ((int) $one['user_id'] === $me): ?> <span class="pill pill-on">you</span><?php endif; ?></dd></div>
          <div><dt>Role</dt><dd><span class="pill <?= $one['user_role'] === 'admin' ? 'pill-on' : '' ?>"><?= e($one['user_role']) ?></span></dd></div>
          <div><dt>Email</dt><dd><?= e($one['user_email']) ?></dd></div>
          <div><dt>Username</dt><dd><?= e($one['user_username'] ?? '—') ?></dd></div>
          <div><dt>Contact number</dt><dd><?= e($one['user_contact'] ?? '—') ?></dd></div>
          <div><dt>Account status</dt><dd><?= (int) $one['user_active'] === 1 ? 'Active' : 'Deactivated' ?></dd></div>
          <div><dt>Requested</dt><dd><?= e($fmt($one['requested_at'])) ?></dd></div>
          <div><dt>Reviewed by</dt><dd><?= e($one['reviewer_name'] ?? '—') ?><?= !empty($one['reviewed_at']) ? ' · ' . e($fmt($one['reviewed_at'])) : '' ?></dd></div>
          <div><dt>Identity verified by</dt><dd><?= e($methodLabel) ?></dd></div>
          <div><dt>Completed</dt><dd><?= e($fmt($one['completed_at'])) ?></dd></div>
        </dl>
        <?php if (!empty($one['verification_notes'])): ?>
          <p class="rec-note"><strong>Verification notes:</strong> <?= e($one['verification_notes']) ?></p>
        <?php endif; ?>
        <?php if (!empty($one['decision_note'])): ?>
          <p class="rec-note"><strong>Decision note:</strong> <?= e($one['decision_note']) ?></p>
        <?php endif; ?>
        <?php if ($st === 'approved' && !empty($one['code_expires_at'])): ?>
          <p class="rec-note"><strong>Code:</strong>
            <?= (int) ($one['code_live'] ?? 0) === 1 ? 'valid until ' . e($fmt($one['code_expires_at'])) : 'expired ' . e($fmt($one['code_expires_at'])) ?>
            (the code itself cannot be shown again).</p>
        <?php endif; ?>
        <div class="rec-actions"><?= rec_admin_actions($one, $me) ?></div>
      </section>

      <section class="admin-panel rec-history">
        <h2>History</h2>
        <?php if (!$events): ?>
          <p class="muted">No events recorded.</p>
        <?php else: ?>
          <ol class="rec-timeline">
            <?php foreach ($events as $ev): ?>
              <li>
                <div class="rec-timeline__head">
                  <strong><?= e($eventLabels[$ev['event']] ?? $ev['event']) ?></strong>
                  <span class="muted"><?= e($fmt($ev['created_at'])) ?></span>
                </div>
                <div class="muted rec-timeline__meta">
                  <?= $ev['actor_name'] ? e($ev['actor_name']) . ' (' . e($ev['actor_role']) . ')' : 'Requester / system' ?>
                  <?= !empty($ev['ip_address']) ? ' · ' . e($ev['ip_address']) : '' ?>
                </div>
                <?php if (!empty($ev['note'])): ?><div class="rec-timeline__note"><?= e($ev['note']) ?></div><?php endif; ?>
              </li>
            <?php endforeach; ?>
          </ol>
        <?php endif; ?>
      </section>

    <?php elseif ($viewId > 0): ?>
      <div class="admin-panel"><div class="empty-state"><p>That request was not found.</p></div></div>

    <?php else: ?>
      <div class="log-tabs" role="tablist">
        <?php foreach ($tabLabels as $key => $label): ?>
          <a class="log-tab <?= $status === $key ? 'is-active' : '' ?>" href="<?= e($backUrl($key)) ?>">
            <?= e($label) ?> <span class="rec-count"><?= (int) ($counts[$key] ?? 0) ?></span>
          </a>
        <?php endforeach; ?>
      </div>

      <div class="log-summary">
        <strong><?= (int) $total ?></strong> request<?= $total === 1 ? '' : 's' ?>
        <?php if ($total > 0): ?> · showing <?= (int) (($page - 1) * $perPage + 1) ?>–<?= (int) min($page * $perPage, $total) ?><?php endif; ?>
      </div>

      <?php if (!$rows): ?>
        <div class="admin-panel"><div class="empty-state"><p>No <?= $status === 'all' ? '' : e($status) . ' ' ?>recovery requests.</p></div></div>
      <?php else: ?>
        <div class="log-table-wrap">
          <table class="log-table rec-table">
            <thead>
              <tr>
                <th>#</th>
                <th>Requested</th>
                <th>Account</th>
                <th>Role</th>
                <th>Status</th>
                <th>Reviewed</th>
                <th class="col-actions">Actions</th>
              </tr>
            </thead>
            <tbody>
              <?php foreach ($rows as $r): ?>
                <tr>
                  <td>#<?= (int) $r['id'] ?></td>
                  <td class="log-cell-time">
                    <div><?= e(date('M j, Y', strtotime($r['requested_at']))) ?></div>
                    <div class="log-time-small"><?= e(date('g:i A', strtotime($r['requested_at']))) ?></div>
                  </td>
                  <td>
                    <strong><?= e($r['user_name']) ?></strong>
                    <?php if ((int) $r['user_id'] === $me): ?><span class="pill pill-on" style="margin-left:.4rem;">you</span><?php endif; ?>
                    <div class="muted rec-sub"><?= e($r['user_email']) ?><?= !empty($r['user_username']) ? ' · @' . e($r['user_username']) : '' ?></div>
                    <?php if ((int) $r['user_active'] !== 1): ?><div class="muted rec-sub">account deactivated</div><?php endif; ?>
                  </td>
                  <td><span class="pill <?= $r['user_role'] === 'admin' ? 'pill-on' : '' ?>"><?= e($r['user_role']) ?></span></td>
                  <td>
                    <span class="pill rec-status rec-status--<?= e($r['status']) ?>"><?= e(ucfirst($r['status'])) ?></span>
                    <?php if ($r['status'] === 'approved' && !empty($r['code_expires_at'])): ?>
                      <div class="muted rec-sub"><?= (int) ($r['code_live'] ?? 0) === 1 ? 'code valid until ' . e(date('g:i A', strtotime($r['code_expires_at']))) : 'code expired' ?></div>
                    <?php endif; ?>
                  </td>
                  <td class="muted">
                    <?php if (!empty($r['reviewer_name'])): ?>
                      <?= e($r['reviewer_name']) ?>
                      <div class="rec-sub"><?= e($fmt($r['reviewed_at'])) ?></div>
                    <?php else: ?>—<?php endif; ?>
                  </td>
                  <td class="col-actions">
                    <?= rec_admin_actions($r, $me) ?>
                    <a class="btn-row" href="<?= e($backUrl($status, (int) $r['id'])) ?>">History</a>
                  </td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>

        <?php if ($totalPages > 1): ?>
          <nav class="log-pager" aria-label="Pages">
            <?php if ($page > 1): ?><a class="log-btn-ghost" href="<?= e($selfUrl . '?' . http_build_query(['status' => $status, 'page' => $page - 1])) ?>">&larr; Newer</a><?php endif; ?>
            <span class="muted">Page <?= (int) $page ?> of <?= (int) $totalPages ?></span>
            <?php if ($page < $totalPages): ?><a class="log-btn-ghost" href="<?= e($selfUrl . '?' . http_build_query(['status' => $status, 'page' => $page + 1])) ?>">Older &rarr;</a><?php endif; ?>
          </nav>
        <?php endif; ?>
      <?php endif; ?>
    <?php endif; ?>

  <?php endif; ?>
</div>

<?php if ($ready): ?>
<div class="modal fade" id="approveModal" tabindex="-1" aria-labelledby="approveModalLabel" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered">
    <div class="modal-content admin-modal">
      <form method="post" action="<?= e($selfUrl) ?>">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="approve" id="rec-approve-action">
        <input type="hidden" name="request_id" value="" id="rec-approve-id">
        <input type="hidden" name="return_status" value="<?= e($status) ?>">
        <input type="hidden" name="return_view" value="<?= (int) $viewId ?>">

        <div class="modal-header">
          <h5 class="modal-title" id="approveModalLabel">Verify identity &amp; approve</h5>
          <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
        </div>

        <div class="modal-body">
          <p class="modal-hint" id="rec-approve-who"></p>

          <div class="mb-3">
            <label class="form-label" for="rec-method">How did you verify this person?</label>
            <select class="form-select" id="rec-method" name="verification_method" required>
              <option value="">Choose…</option>
              <?php foreach (RECOVERY_METHODS as $key => $label): ?>
                <option value="<?= e($key) ?>"><?= e($label) ?></option>
              <?php endforeach; ?>
            </select>
          </div>

          <div class="mb-3">
            <label class="form-label" for="rec-notes">Verification notes</label>
            <textarea class="form-control" id="rec-notes" name="verification_notes" rows="3" minlength="10" maxlength="400" required
                      placeholder="e.g. Customer came to the counter and showed a valid ID matching the account name."></textarea>
          </div>

          <div class="form-check mb-1">
            <input class="form-check-input" type="checkbox" id="rec-attest" name="attest" value="1" required>
            <label class="form-check-label" for="rec-attest">
              I independently verified that this person owns the account. A username or e-mail address alone is not proof.
            </label>
          </div>
          <p class="modal-hint">A one-time code valid for <?= (int) RECOVERY_CODE_TTL_MIN ?> minutes will be shown once on the next screen.</p>
        </div>

        <div class="modal-footer">
          <button type="button" class="btn-admin-ghost" data-bs-dismiss="modal">Cancel</button>
          <button type="submit" class="btn-admin-primary" id="rec-approve-submit">Approve &amp; create code</button>
        </div>
      </form>
    </div>
  </div>
</div>

<div class="modal fade" id="rejectModal" tabindex="-1" aria-labelledby="rejectModalLabel" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered">
    <div class="modal-content admin-modal">
      <form method="post" action="<?= e($selfUrl) ?>">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="reject">
        <input type="hidden" name="request_id" value="" id="rec-reject-id">
        <input type="hidden" name="return_status" value="<?= e($status) ?>">
        <input type="hidden" name="return_view" value="<?= (int) $viewId ?>">

        <div class="modal-header">
          <h5 class="modal-title" id="rejectModalLabel">Reject request</h5>
          <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
        </div>
        <div class="modal-body">
          <p class="modal-hint" id="rec-reject-who"></p>
          <div class="mb-3">
            <label class="form-label" for="rec-reason">Reason</label>
            <textarea class="form-control" id="rec-reason" name="reason" rows="3" minlength="3" maxlength="400" required
                      placeholder="e.g. Could not verify the requester's identity."></textarea>
          </div>
          <p class="modal-hint">Any unused recovery code for this request stops working immediately. The reason is kept in the history.</p>
        </div>
        <div class="modal-footer">
          <button type="button" class="btn-admin-ghost" data-bs-dismiss="modal">Cancel</button>
          <button type="submit" class="btn-admin-primary" id="rec-reject-submit">Reject request</button>
        </div>
      </form>
    </div>
  </div>
</div>

<script<?= nonce_attr() ?>>
(function () {
  'use strict';

  var approve = document.getElementById('approveModal');
  if (approve) {
    approve.addEventListener('show.bs.modal', function (ev) {
      var t = ev.relatedTarget;
      if (!t) return;
      var reissue = t.getAttribute('data-mode') === 'reissue';
      document.getElementById('rec-approve-id').value = t.getAttribute('data-id') || '';
      document.getElementById('rec-approve-action').value = reissue ? 'reissue' : 'approve';
      document.getElementById('approveModalLabel').textContent = reissue ? 'Issue a new code' : 'Verify identity & approve';
      document.getElementById('rec-approve-who').textContent =
        (reissue ? 'Replace the unused code for ' : 'Request from ') + (t.getAttribute('data-name') || '') +
        ' (' + (t.getAttribute('data-role') || '') + '). ' +
        (reissue ? 'The old code stops working.' : 'Verify them first, then record how.');
      document.getElementById('rec-approve-submit').textContent = reissue ? 'Create new code' : 'Approve & create code';
      document.getElementById('rec-method').value = '';
      document.getElementById('rec-notes').value = '';
      document.getElementById('rec-attest').checked = false;
    });
  }

  var reject = document.getElementById('rejectModal');
  if (reject) {
    reject.addEventListener('show.bs.modal', function (ev) {
      var t = ev.relatedTarget;
      if (!t) return;
      var label = t.getAttribute('data-label') || 'Reject';
      document.getElementById('rec-reject-id').value = t.getAttribute('data-id') || '';
      document.getElementById('rejectModalLabel').textContent = label + ' request';
      document.getElementById('rec-reject-submit').textContent = label + ' request';
      document.getElementById('rec-reject-who').textContent = 'Account: ' + (t.getAttribute('data-name') || '');
      document.getElementById('rec-reason').value = '';
    });
  }

  var copy = document.getElementById('rec-copy');
  if (copy) {
    copy.addEventListener('click', function () {
      var code = (document.getElementById('rec-code') || {}).textContent || '';
      var note = document.getElementById('rec-copy-note');
      var done = function (ok) { if (note) note.textContent = ok ? 'Copied.' : 'Select the code and copy it manually.'; };
      if (navigator.clipboard && navigator.clipboard.writeText) {
        navigator.clipboard.writeText(code.trim()).then(function () { done(true); }, function () { done(false); });
      } else { done(false); }
    });
  }
})();
</script>
<?php endif; ?>

<?php include __DIR__ . '/../includes/footer.php'; ?>
