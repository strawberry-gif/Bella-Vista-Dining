<?php

$user    = current_user();
$role    = $user['role'];
$selfUrl = msg_page_url($role);

$convId  = (int) get('c');
$newMode = get('new') === '1';
$filters = [
    'status' => get('status'),
    'q'      => get('q'),
    'unread' => get('unread') === '1',
    'box'    => get('box'),
];

function msg_back_url(string $selfUrl, array $filters, int $convId = 0): string {
    $q = array_filter([
        'c'      => $convId ?: null,
        'status' => $filters['status'] ?: null,
        'q'      => $filters['q'] ?: null,
        'unread' => $filters['unread'] ? '1' : null,
        'box'    => $filters['box'] ?: null,
    ], static fn($v) => $v !== null && $v !== '');
    return $selfUrl . ($q ? '?' . http_build_query($q) : '');
}


if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = post('action');
    $pcid   = (int) post('conversation_id');

    if ($action === 'new') {
        $data = [
            'subject'        => post('subject'),
            'body'           => post('body'),
            'audience'       => post('audience'),
            'recipient_role' => post('recipient_role'),
            'to'             => post('to', 'customer'),
            'staff_id'       => post('staff_id'),
            'recipient_id'   => post('recipient_id'),
            'reservation_id' => (int) ltrim(post('reservation_id'), '#'),
        ];
        if ($role !== 'customer') {
            $cust = msg_find_user_by_email(post('customer_email'), 'customer');
            $data['customer_id'] = $cust ? (int) $cust['id'] : 0;
        }
        $r = msg_create_conversation($user, $data);
        if (!empty($r['ok'])) {
            set_flash('success', 'Message sent.');
            redirect($selfUrl . '?c=' . (int) $r['id']);
        }
        set_flash('error', $r['error']);
        $_SESSION['msg_draft'] = ['subject' => post('subject'), 'body' => post('body'), 'email' => post('customer_email'),
                                  'res' => post('reservation_id'), 'to' => post('to'), 'audience' => post('audience'),
                                  'recipient_id' => post('recipient_id'), 'role' => post('recipient_role')];
        redirect($selfUrl . '?new=1');
    }

    if ($action === 'send') {
        $r = bv_msg_send($user, $pcid, post('body'));
        if (empty($r['ok'])) {
            set_flash('error', $r['error']);
            $_SESSION['msg_reply_draft'] = [$pcid, post('body')];
        }
        redirect($selfUrl . '?c=' . $pcid . '#end');
    }

    if ($action === 'status') {
        $r = msg_set_status($user, $pcid, post('status'));
        set_flash(!empty($r['ok']) ? 'success' : 'error', !empty($r['ok']) ? 'Status updated.' : $r['error']);
        redirect($selfUrl . '?c=' . $pcid);
    }

    if ($action === 'assign') {
        $sid = post('staff_id') === '' ? null : (int) post('staff_id');
        $r   = msg_assign($user, $pcid, $sid);
        set_flash(!empty($r['ok']) ? 'success' : 'error', !empty($r['ok']) ? 'Assignment updated.' : $r['error']);
        redirect($selfUrl . '?c=' . $pcid);
    }

    if ($action === 'escalate') {
        $r = msg_escalate($user, $pcid, post('reason'));
        set_flash(!empty($r['ok']) ? 'success' : 'error', !empty($r['ok']) ? 'Escalated to an administrator.' : $r['error']);
        redirect($selfUrl . '?c=' . $pcid);
    }

    redirect($selfUrl);
}


$conversations = msg_list_conversations($user, $filters);
$conv          = null;
$messages      = [];
$seenUpto      = 0;

if ($convId > 0) {
    $conv = msg_get_conversation($user, $convId);   
    if (!$conv) {
        set_flash('error', 'Conversation not found.');
        redirect($selfUrl);
    }
    $messages = msg_get_messages($convId);
    $seenUpto = msg_other_side_read_upto($conv, $user);
    msg_mark_read($convId, (int) $user['id']);
}

$draft      = $_SESSION['msg_draft'] ?? [];
unset($_SESSION['msg_draft']);
$replyDraft = '';
if (!empty($_SESSION['msg_reply_draft']) && (int) $_SESSION['msg_reply_draft'][0] === $convId) {
    $replyDraft = (string) $_SESSION['msg_reply_draft'][1];
}
unset($_SESSION['msg_reply_draft']);


$prefillEmail = (string) ($draft['email'] ?? '');
$prefillRes   = (string) ($draft['res'] ?? '');
if ($newMode && $role !== 'customer' && $prefillRes === '' && (int) get('reservation') > 0) {
    $st = $pdo->prepare("SELECT r.id, u.email FROM reservations r JOIN users u ON u.id = r.user_id WHERE r.id = ? LIMIT 1");
    $st->execute([(int) get('reservation')]);
    if ($row = $st->fetch()) {
        $prefillRes   = (string) $row['id'];
        $prefillEmail = (string) $row['email'];
    }
}
if ($newMode && $role === 'customer' && $prefillRes === '' && (int) get('reservation') > 0) {
    $prefillRes = (string) (int) get('reservation');
}

$myReservations = ($newMode && $role === 'customer') ? msg_customer_reservations((int) $user['id']) : [];
$staffList      = ($newMode && $role === 'admin') ? msg_active_staff_list() : [];
$staffForAssign = ($conv && in_array($role, ['admin', 'manager'], true) && $conv['kind'] === 'customer') ? msg_active_staff_list() : [];
$recipientsByRole = ($newMode) ? msg_recipients_by_role($user) : [];

$resLink = '';
if ($conv && !empty($conv['reservation_id'])) {
    $resLink = $role === 'customer'
        ? BASE_URL . '/customer/reservation-details.php?id=' . (int) $conv['reservation_id']
        : BASE_URL . '/staff/reservation-view.php?id=' . (int) $conv['reservation_id'];
}

function msg_fmt_time(string $ts): string {
    $t = strtotime($ts);
    return date('Y-m-d', $t) === date('Y-m-d') ? date('g:i A', $t) : date('M j, g:i A', $t);
}

$base      = '../';
$pageTitle = 'Messages';
include __DIR__ . '/header.php';
include $msgNav;
?>

<div class="msg-shell<?= ($conv || $newMode) ? ' has-pane' : '' ?>">

  <aside class="msg-list" aria-label="Conversations">
    <div class="msg-list-head">
      <h1>Messages</h1>
      <a class="msg-btn msg-btn-primary" href="<?= e($selfUrl) ?>?new=1">New message</a>
    </div>

    <form class="msg-filters" method="get" action="<?= e($selfUrl) ?>" role="search">
      <label class="visually-hidden" for="msg-q">Search conversations</label>
      <input id="msg-q" type="search" name="q" value="<?= e($filters['q']) ?>" placeholder="Search conversations" maxlength="80">
      <label class="visually-hidden" for="msg-status">Status</label>
      <select id="msg-status" name="status" data-autosubmit="1">
        <option value="">Active</option>
        <?php foreach (msg_statuses() as $k => $label): ?>
          <option value="<?= e($k) ?>"<?= $filters['status'] === $k ? ' selected' : '' ?>><?= e($label) ?></option>
        <?php endforeach; ?>
      </select>
      <?php if ($role !== 'customer'): ?>
        <label class="visually-hidden" for="msg-box">Folder</label>
        <select id="msg-box" name="box" data-autosubmit="1">
          <option value="">All folders</option>
          <option value="customer"<?= $filters['box'] === 'customer' ? ' selected' : '' ?>>Customers</option>
          <option value="internal"<?= $filters['box'] === 'internal' ? ' selected' : '' ?>><?= $role === 'admin' ? 'Staff' : 'Management' ?></option>
          <option value="escalated"<?= $filters['box'] === 'escalated' ? ' selected' : '' ?>>Escalated</option>
          <option value="mine"<?= $filters['box'] === 'mine' ? ' selected' : '' ?>>Assigned to me</option>
        </select>
      <?php endif; ?>
      <label class="msg-check"><input type="checkbox" name="unread" value="1" data-autosubmit="1"<?= $filters['unread'] ? ' checked' : '' ?>> Unread only</label>
      <noscript><button class="msg-btn" type="submit">Apply</button></noscript>
    </form>

    <div id="msg-new-banner" class="msg-banner" hidden>
      New messages arrived. <a href="<?= e(msg_back_url($selfUrl, $filters, $convId)) ?>">Refresh list</a>
    </div>

    <?php if (!$conversations): ?>
      <div class="msg-empty">
        <p><strong>No conversations<?= ($filters['q'] !== '' || $filters['status'] !== '' || $filters['unread'] || $filters['box'] !== '') ? ' match these filters' : ' yet' ?>.</strong></p>
        <p><?= $role === 'customer' ? 'Questions about a booking or the menu? Send us a message.' : 'Customer and internal messages will appear here.' ?></p>
      </div>
    <?php else: ?>
      <ul class="msg-items">
        <?php foreach ($conversations as $c): ?>
          <?php $peer = msg_peer($c, $user); $who = $peer['name']; $whoRole = $peer['role']; ?>
          <li>
            <a class="msg-item<?= (int) $c['id'] === $convId ? ' is-active' : '' ?><?= (int) $c['unread_count'] > 0 ? ' is-unread' : '' ?>"
               href="<?= e(msg_back_url($selfUrl, $filters, (int) $c['id'])) ?>">
              <?= msg_avatar_html($who, $whoRole) ?>
              <span class="msg-item-main">
                <span class="msg-item-who"><?= e($who) ?> <span class="msg-item-role"><?= e(msg_role_label($whoRole)) ?></span></span>
                <span class="msg-item-subject"><?= e($c['subject']) ?></span>
                <span class="msg-item-snippet"><?= e(msg_snippet($c['last_body'], 70)) ?></span>
                <?php if (in_array($c['kind'], ['internal', 'direct'], true) || (int) $c['escalated'] === 1 || $c['status'] !== 'open'): ?>
                <span class="msg-item-tags">
                  <?php if ($c['status'] !== 'open'): ?><span class="msg-pill msg-pill-<?= e($c['status']) ?>"><?= e(msg_statuses()[$c['status']] ?? $c['status']) ?></span><?php endif; ?>
                  <?php if ($c['kind'] === 'internal'): ?><span class="msg-pill msg-pill-internal">Internal</span><?php endif; ?>
                  <?php if ($c['kind'] === 'direct'): ?><span class="msg-pill msg-pill-internal">Direct</span><?php endif; ?>
                  <?php if ((int) $c['escalated'] === 1): ?><span class="msg-pill msg-pill-escalated">Escalated</span><?php endif; ?>
                </span>
                <?php endif; ?>
              </span>
              <span class="msg-item-side">
                <span class="msg-item-time"><?= e(msg_fmt_time($c['last_message_at'])) ?></span>
                <?php if ((int) $c['unread_count'] > 0): ?><span class="msg-unread-count" aria-label="<?= (int) $c['unread_count'] ?> unread"><?= (int) $c['unread_count'] ?></span><?php endif; ?>
              </span>
            </a>
          </li>
        <?php endforeach; ?>
      </ul>
    <?php endif; ?>
  </aside>

  <section class="msg-pane" aria-live="polite">

    <?php if ($newMode): ?>
      <a class="msg-back" href="<?= e($selfUrl) ?>">&larr; All conversations</a>
      <h2 class="msg-pane-title">New message</h2>

      <form method="post" action="<?= e($selfUrl) ?>" class="msg-compose" data-msg-new>
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="new">

        <?php if ($role === 'customer'): ?>
          <div class="msg-field">
            <label for="f-to">Recipient role</label>
            <select id="f-to" name="recipient_role" data-msg-to required>
              <option value="admin"<?= ($draft['role'] ?? '') === 'admin' ? ' selected' : '' ?>>Admin</option>
              <option value="manager"<?= ($draft['role'] ?? '') === 'manager' ? ' selected' : '' ?>>Manager</option>
            </select>
          </div>
          <?php foreach (['admin','manager'] as $rkey): if (empty($recipientsByRole[$rkey])) continue; ?>
            <div class="msg-field" data-show-for="<?= e($rkey) ?>" hidden>
              <label for="f-rcpt-<?= e($rkey) ?>">Choose <?= e(msg_role_label($rkey)) ?></label>
              <select id="f-rcpt-<?= e($rkey) ?>" name="recipient_id" required>
                <option value="">Choose&hellip;</option>
                <?php foreach ($recipientsByRole[$rkey] as $rcpt): ?>
                  <option value="<?= (int) $rcpt['id'] ?>"<?= (string) ($draft['recipient_id'] ?? '') === (string) $rcpt['id'] ? ' selected' : '' ?>><?= e($rcpt['name']) ?></option>
                <?php endforeach; ?>
              </select>
            </div>
          <?php endforeach; ?>
          <div class="msg-field">
            <label for="f-res">Related booking <span class="msg-opt">(optional)</span></label>
            <select id="f-res" name="reservation_id">
              <option value="">None</option>
              <?php foreach ($myReservations as $r): ?>
                <option value="<?= (int) $r['id'] ?>"<?= $prefillRes === (string) $r['id'] ? ' selected' : '' ?>>
                  #<?= (int) $r['id'] ?> · <?= e(date('M j, Y', strtotime($r['reservation_date']))) ?> <?= e(format_time_display($r['reservation_time'])) ?> · Table <?= e($r['table_number']) ?> (<?= e(str_replace('_', ' ', $r['status'])) ?>)
                </option>
              <?php endforeach; ?>
            </select>
          </div>

        <?php else: ?>
          <div class="msg-field">
            <label for="f-to">To</label>
            <select id="f-to" name="to" data-msg-to>
              <?php if (in_array($role, ['admin', 'manager'], true)): ?>
                <option value="customer"<?= ($draft['to'] ?? 'customer') === 'customer' ? ' selected' : '' ?>>A customer</option>
              <?php endif; ?>
              <?php
                $peerRoles = ['admin' => 'An administrator', 'manager' => 'A manager', 'staff' => 'A staff member', 'kitchen' => 'Kitchen'];
                foreach ($peerRoles as $rkey => $rlabel):
                    if ($rkey === $role) continue;
              ?>
                <option value="<?= e($rkey) ?>"<?= ($draft['to'] ?? '') === $rkey ? ' selected' : '' ?>><?= e($rlabel) ?></option>
              <?php endforeach; ?>
            </select>
          </div>

          <?php if ($role !== 'kitchen'): ?>
            <div class="msg-field" data-show-for="customer">
              <label for="f-email">Customer e-mail</label>
              <input id="f-email" type="email" name="customer_email" value="<?= e($prefillEmail) ?>" maxlength="150" autocomplete="off">
            </div>
            <div class="msg-field" data-show-for="customer">
              <label for="f-res2">Booking number <span class="msg-opt">(optional, must belong to that customer)</span></label>
              <input id="f-res2" type="text" name="reservation_id" value="<?= e($prefillRes) ?>" inputmode="numeric" maxlength="10" placeholder="e.g. 123">
            </div>
          <?php endif; ?>

          <?php foreach (['admin', 'manager', 'staff', 'kitchen'] as $rkey): ?>
            <?php if ($rkey === $role || empty($recipientsByRole[$rkey])) continue; ?>
            <div class="msg-field" data-show-for="<?= e($rkey) ?>" hidden>
              <label for="f-rcpt-<?= e($rkey) ?>"><?= e(msg_role_label($rkey)) ?> recipient</label>
              <select id="f-rcpt-<?= e($rkey) ?>" name="recipient_id">
                <option value="">Choose&hellip;</option>
                <?php foreach ($recipientsByRole[$rkey] as $rcpt): ?>
                  <option value="<?= (int) $rcpt['id'] ?>"<?= (string) ($draft['recipient_id'] ?? '') === (string) $rcpt['id'] ? ' selected' : '' ?>><?= e($rcpt['name']) ?></option>
                <?php endforeach; ?>
              </select>
            </div>
          <?php endforeach; ?>
        <?php endif; ?>

        <div class="msg-field">
          <label for="f-subject">Subject</label>
          <input id="f-subject" type="text" name="subject" value="<?= e($draft['subject'] ?? '') ?>" maxlength="<?= MSG_MAX_SUBJECT ?>" required>
        </div>
        <div class="msg-field">
          <label for="f-body">Message</label>
          <textarea id="f-body" name="body" rows="6" maxlength="<?= MSG_MAX_BODY ?>" required><?= e($draft['body'] ?? '') ?></textarea>
          <div class="msg-count"><span data-count-for="f-body">0</span> / <?= MSG_MAX_BODY ?></div>
        </div>
        <button class="msg-btn msg-btn-primary" type="submit">Send</button>
      </form>

    <?php elseif ($conv): ?>
      <?php
        $allowedStatus = msg_allowed_status_changes($user, $conv);
        $lastMsgId     = $messages ? (int) end($messages)['id'] : 0;
        $canReply      = msg_can_reply($user, $conv);
        $headerPeer    = msg_peer($conv, $user);
      ?>
      <a class="msg-back" href="<?= e(msg_back_url($selfUrl, $filters)) ?>">&larr; All conversations</a>

      <?php
        $headWho  = $headerPeer['name'];
        $headRole = $headerPeer['role'];
      ?>
      <header class="msg-thread-head">
        <div class="msg-thread-who">
          <?= msg_avatar_html($headWho, $headRole, 'lg') ?>
          <div>
            <h2 class="msg-pane-title"><?= e($headWho) ?> <span class="msg-item-role"><?= e(msg_role_label($headRole)) ?></span></h2>
            <p class="msg-meta msg-subject"><?= e($conv['subject']) ?></p>
            <p class="msg-meta">
              <?php if ($conv['kind'] === 'customer' && $role !== 'customer' && !empty($conv['customer_email'])): ?><?= e($conv['customer_email']) ?> · <?php endif; ?>
              <?php if ($conv['kind'] === 'customer'): ?>
                Handled by <?= e($conv['staff_name'] ?: ($conv['audience'] === 'admin' ? 'Management' : ($conv['audience'] === 'manager' ? 'Manager' : 'Unassigned'))) ?>
              <?php elseif ($conv['kind'] === 'direct'): ?>
                Direct conversation
              <?php else: ?>
                Internal thread
              <?php endif; ?>
              <span class="msg-pill msg-pill-<?= e($conv['status']) ?>" data-thread-status><?= e(msg_statuses()[$conv['status']]) ?></span>
              <?php if ((int) $conv['escalated'] === 1): ?><span class="msg-pill msg-pill-escalated">Escalated</span><?php endif; ?>
              <?php if ($resLink !== ''): ?>
                <a class="msg-reslink" href="<?= e($resLink) ?>">Booking #<?= (int) $conv['reservation_id'] ?>
                  · <?= e(date('M j', strtotime($conv['reservation_date']))) ?> <?= e(format_time_display($conv['reservation_time'])) ?>
                  <?= $conv['table_number'] ? '· Table ' . e($conv['table_number']) : '' ?></a>
              <?php endif; ?>
            </p>
          </div>
        </div>

        <div class="msg-tools">
          <?php if ($allowedStatus): ?>
            <form method="post" action="<?= e($selfUrl) ?>" class="msg-inline">
              <?= csrf_field() ?>
              <input type="hidden" name="action" value="status">
              <input type="hidden" name="conversation_id" value="<?= (int) $conv['id'] ?>">
              <label class="visually-hidden" for="t-status">Change status</label>
              <select id="t-status" name="status">
                <?php foreach ($allowedStatus as $s): ?>
                  <option value="<?= e($s) ?>"><?= $role === 'customer' ? 'Mark resolved' : e(msg_statuses()[$s]) ?></option>
                <?php endforeach; ?>
              </select>
              <button class="msg-btn" type="submit">Update</button>
            </form>
          <?php endif; ?>

          <?php if ($role === 'staff' && $conv['kind'] === 'customer' && (int) $conv['assigned_staff_id'] !== (int) $user['id']): ?>
            <form method="post" action="<?= e($selfUrl) ?>" class="msg-inline">
              <?= csrf_field() ?>
              <input type="hidden" name="action" value="assign">
              <input type="hidden" name="conversation_id" value="<?= (int) $conv['id'] ?>">
              <input type="hidden" name="staff_id" value="<?= (int) $user['id'] ?>">
              <button class="msg-btn" type="submit">Assign to me</button>
            </form>
          <?php endif; ?>

          <?php if (in_array($role, ['admin', 'manager'], true) && $conv['kind'] === 'customer'): ?>
            <form method="post" action="<?= e($selfUrl) ?>" class="msg-inline">
              <?= csrf_field() ?>
              <input type="hidden" name="action" value="assign">
              <input type="hidden" name="conversation_id" value="<?= (int) $conv['id'] ?>">
              <label class="visually-hidden" for="t-assign">Assign to staff</label>
              <select id="t-assign" name="staff_id">
                <option value="">Unassigned</option>
                <?php foreach ($staffForAssign as $s): ?>
                  <option value="<?= (int) $s['id'] ?>"<?= (int) $conv['assigned_staff_id'] === (int) $s['id'] ? ' selected' : '' ?>><?= e($s['name']) ?></option>
                <?php endforeach; ?>
              </select>
              <button class="msg-btn" type="submit">Assign</button>
            </form>
          <?php endif; ?>

          <?php if ($role === 'staff' && $conv['kind'] === 'customer' && (int) $conv['escalated'] === 0): ?>
            <details class="msg-escalate">
              <summary class="msg-btn">Escalate to admin</summary>
              <form method="post" action="<?= e($selfUrl) ?>">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="escalate">
                <input type="hidden" name="conversation_id" value="<?= (int) $conv['id'] ?>">
                <label for="t-reason">Note for management <span class="msg-opt">(optional)</span></label>
                <textarea id="t-reason" name="reason" rows="2" maxlength="300"></textarea>
                <button class="msg-btn msg-btn-primary" type="submit">Escalate</button>
              </form>
            </details>
          <?php endif; ?>
        </div>
      </header>

      <div class="msg-thread" id="msg-thread"
           data-endpoint="<?= e(BASE_URL) ?>/api/messages.php"
           data-conversation="<?= (int) $conv['id'] ?>"
           data-last-id="<?= (int) $lastMsgId ?>"
           data-self="<?= (int) $user['id'] ?>">
        <?php foreach ($messages as $m): ?>
          <?php $mine = (int) $m['sender_id'] === (int) $user['id'] && $m['sender_role'] !== 'system'; ?>
          <?php if ($m['sender_role'] === 'system'): ?>
            <div class="msg-system" data-id="<?= (int) $m['id'] ?>"><?= e($m['body']) ?> <time><?= e(msg_fmt_time($m['created_at'])) ?></time></div>
          <?php else: ?>
            <article class="msg-bubble<?= $mine ? ' is-mine' : '' ?> role-<?= e($m['sender_role']) ?>" data-id="<?= (int) $m['id'] ?>">
              <?= $mine ? '' : msg_avatar_html($m['sender_name'] ?? 'Former user', $m['sender_role']) ?>
              <div class="msg-bubble-body">
                <?php if (!$mine): ?><div class="msg-sender"><strong><?= e($m['sender_name'] ?? 'Former user') ?></strong> <span class="msg-role"><?= e(msg_role_label($m['sender_role'])) ?></span></div><?php endif; ?>
                <p><?= nl2br(e($m['body'])) ?></p>
                <time datetime="<?= e($m['created_at']) ?>"><?= e(msg_fmt_time($m['created_at'])) ?></time>
                <?php if ($mine && (int) $m['id'] <= $seenUpto): ?><footer class="msg-seen">Seen</footer><?php endif; ?>
              </div>
            </article>
          <?php endif; ?>
        <?php endforeach; ?>
        <div id="end"></div>
      </div>

      <?php if ($canReply): ?>
        <form method="post" action="<?= e($selfUrl) ?>" class="msg-reply" id="msg-reply">
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="send">
          <input type="hidden" name="conversation_id" value="<?= (int) $conv['id'] ?>">
          <div class="msg-reply-row">
            <label class="visually-hidden" for="reply-body">Message</label>
            <textarea id="reply-body" name="body" rows="1" maxlength="<?= MSG_MAX_BODY ?>" placeholder="Write a message…" required><?= e($replyDraft) ?></textarea>
            <button class="msg-send" type="submit" aria-label="Send message"><span aria-hidden="true">&#10148;</span></button>
          </div>
          <div class="msg-reply-foot">
            <span class="msg-error" id="msg-reply-error" role="alert" hidden></span>
            <span class="msg-count"><span data-count-for="reply-body">0</span> / <?= MSG_MAX_BODY ?></span>
          </div>
        </form>
      <?php else: ?>
        <p class="msg-archived">This conversation is archived<?= $role === 'admin' ? '. Change its status to reopen it.' : '.' ?></p>
      <?php endif; ?>

    <?php else: ?>
      <div class="msg-placeholder">
        <span class="msg-placeholder-icon" aria-hidden="true">&#9993;</span>
        <h2>Select a conversation</h2>
        <p>Choose a conversation on the left, or start a new message.</p>
      </div>
    <?php endif; ?>

  </section>
</div>

<?php include __DIR__ . '/footer.php'; ?>
