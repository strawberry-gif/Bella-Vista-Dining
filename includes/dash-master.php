<?php


if (!function_exists('e')) {
    require_once __DIR__ . '/functions.php';
}




function mx_delta(float $now, float $prev, string $suffix = 'vs previous day'): array {
    if ($prev <= 0.0) {
        return ['', $now > 0 ? 'No data for the previous day' : 'No activity yet'];
    }
    $pct = ($now - $prev) / $prev * 100;
    if (abs($pct) < 0.05) {
        return ['', 'Unchanged ' . $suffix];
    }
    return [$pct < 0 ? 'down' : 'up', ($pct < 0 ? "\u{25BC} " : "\u{25B2} ") . number_format(abs($pct), 1) . '% ' . ($pct < 0 ? 'lower ' : 'higher ') . $suffix];
}

function mx_initials(string $name): string {
    $parts = preg_split('/\s+/', trim($name)) ?: [];
    $out = '';
    foreach (array_slice($parts, 0, 2) as $p) {
        $out .= strtoupper(substr($p, 0, 1));
    }
    return $out !== '' ? $out : '?';
}

function mx_hm(string $time): string {
    return substr($time, 0, 5);
}


function mx_week(): array {
    static $cache = null;
    if ($cache !== null) {
        return $cache;
    }
    $days = [];
    for ($i = 6; $i >= 0; $i--) {
        $d = date('Y-m-d', strtotime('-' . $i . ' day'));
        $r = ops_daily_report($d);
        $days[] = [
            'date'   => $d,
            'label'  => date('D', strtotime($d)),
            'long'   => date('D M j', strtotime($d)),
            'guests' => (int) $r['guests'],
            'res'    => (int) $r['total_reservations'],
            'paid'   => (float) $r['paid_total'],
            'orders' => (int) $r['orders_total'],
            'food'   => (float) $r['ordered_total'],
            'rep'    => $r,
        ];
    }
    $cache = $days;
    return $cache;
}


function mx_table_counts(): array {
    global $pdo;
    $c = ['available' => 0, 'reserved' => 0, 'occupied' => 0, 'cleaning' => 0];
    foreach ($pdo->query("SELECT status, COUNT(*) AS n FROM tables WHERE is_active = 1 GROUP BY status")->fetchAll() as $row) {
        $c[$row['status']] = (int) $row['n'];
    }
    return $c;
}

function mx_count(string $sql, array $params = []): int {
    global $pdo;
    $st = $pdo->prepare($sql);
    $st->execute($params);
    return (int) $st->fetchColumn();
}


function mx_greeting(): string {
    $h = (int) date('G');
    return $h < 12 ? 'Good morning' : ($h < 18 ? 'Good afternoon' : 'Good evening');
}




function mx_top(array $o, bool $openMain = true): void {
    $page = basename((string) ($_SERVER['PHP_SELF'] ?? ''));
    $user = $o['user'] ?? [];
    $name = (string) ($user['name'] ?? '');
    $role = ucfirst((string) ($user['role'] ?? ''));
    ?>
<div class="mx-root">
<header class="mx-top">
  <div class="mx-bar">
    <a class="mx-logo bv-logo bv-logo--lockup" href="<?= e($o['home']) ?>">
      <img class="bv-logo__img bv-logo__img--monogram" src="<?= e(brand_logo_url('logo-monogram.png')) ?>" alt="" aria-hidden="true" decoding="async">
      <img class="bv-logo__img bv-logo__img--wordmark" src="<?= e(brand_logo_url('logo-wordmark.png')) ?>" alt="<?= e(brand_name()) ?>" decoding="async">
    </a>

    <?php  ?>
    <button type="button" class="mx-burger" id="mx-burger" aria-label="Open menu" aria-expanded="false" aria-controls="mx-tabs">
      <span class="mx-burger__bars" aria-hidden="true"><i></i><i></i><i></i></span>
      <span class="mx-burger__label">Menu</span>
    </button>

    <nav class="mx-tabs" id="mx-tabs" aria-label="<?= e($role) ?> sections">
      <?php foreach ($o['tabs'] as $tab): ?>
        <?php if (is_array($tab[1])): ?>
          <?php
            $childActive = false;
            foreach ($tab[1] as $c) { if (in_array($page, (array) $c[2], true)) { $childActive = true; } }
          ?>
          <div class="mx-dropdown">
            <button type="button" class="mx-nav-link"<?= $childActive ? ' aria-current="page"' : '' ?> aria-haspopup="true" aria-expanded="false"><?= e($tab[0]) ?> <span class="mx-chev" aria-hidden="true">&#9662;</span></button>
            <div class="mx-dropdown-menu">
              <?php foreach ($tab[1] as $c): ?>
                <a href="<?= e($c[1]) ?>"<?= in_array($page, (array) $c[2], true) ? ' aria-current="page"' : '' ?>><?= e($c[0]) ?></a>
              <?php endforeach; ?>
            </div>
          </div>
        <?php else: ?>
          <a href="<?= e($tab[1]) ?>" class="mx-nav-link"<?= in_array($page, (array) $tab[2], true) ? ' aria-current="page"' : '' ?>><?= e($tab[0]) ?><?= $tab[3] ?? ''  ?></a>
        <?php endif; ?>
      <?php endforeach; ?>
    </nav>

    <div class="mx-tools">
      <?php if (!empty($o['search'])): ?>
        <form class="mx-search" method="get" action="<?= e($o['search']['action']) ?>" role="search">
          <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" aria-hidden="true"><circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/></svg>
          <input type="search" name="<?= e($o['search']['name']) ?>" placeholder="<?= e($o['search']['placeholder']) ?>" aria-label="<?= e($o['search']['placeholder']) ?>" autocomplete="off">
        </form>
      <?php endif; ?>
      <?php if (!empty($o['bell'])): ?>
        <a class="mx-bell" href="<?= e($o['bell']['url']) ?>" data-unread="<?= (int) $o['bell']['unread'] > 0 ? 'true' : 'false' ?>"
           aria-label="Notifications<?= (int) $o['bell']['unread'] > 0 ? ', ' . (int) $o['bell']['unread'] . ' unread' : '' ?>">
          <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M18 8A6 6 0 0 0 6 8c0 7-3 9-3 9h18s-3-2-3-9"/><path d="M13.73 21a2 2 0 0 1-3.46 0"/></svg>
          <?php if ((int) $o['bell']['unread'] > 0): ?><span class="mx-bell__n"><?= (int) min(99, $o['bell']['unread']) ?></span><?php endif; ?>
        </a>
      <?php endif; ?>
      <div class="mx-dropdown mx-account">
        <button type="button" class="mx-avatar" aria-haspopup="true" aria-expanded="false" aria-label="<?= e($name . ' account menu') ?>" title="<?= e($name) ?>"><?= e(mx_initials($name)) ?></button>
        <div class="mx-dropdown-menu is-right">
          <span class="mx-account__who"><?= e($name) ?><small><?= e($role) ?></small></span>
          <?php $mxRoleDir = strtolower((string) ($user['role'] ?? '')); ?>
          <?php if (in_array($mxRoleDir, ['admin', 'manager', 'staff', 'kitchen'], true)): ?>
            <a href="<?= e(BASE_URL) ?>/<?= e($mxRoleDir) ?>/profile.php"<?= $page === 'profile.php' ? ' aria-current="page"' : '' ?>>My profile</a>
          <?php endif; ?>
          <form method="post" action="<?= e(BASE_URL) ?>/auth/logout.php">
            <?= csrf_field() ?>
            <button type="submit" class="mx-account__out">Sign out</button>
          </form>
        </div>
      </div>
    </div>
  </div>
</header>
<?php if ($openMain): ?>
<main class="mx-wrap" id="main">
<?php else: ?>
</div>
<?php endif; ?>
<?php
}

function mx_bottom(): void {
    ?>
</main>
</div>
<?php
}


function mx_filters(string $showing, array $segments, string $pill = ''): void {
    ?>
<section class="mx-filters" aria-label="Date range">
  <?php if ($segments): ?>
  <div class="mx-seg" role="group" aria-label="Choose a date">
    <?php foreach ($segments as $s): ?>
      <a href="<?= e($s[1]) ?>"<?= $s[2] ? ' aria-pressed="true" aria-current="true"' : ' aria-pressed="false"' ?>><?= e($s[0]) ?></a>
    <?php endforeach; ?>
  </div>
  <?php endif; ?>
  <p class="mx-range-label">Showing <b><?= e($showing) ?></b></p>

</section>
<?php
}



function mx_hero(string $name, string $message, string $note = 'Better tables,<br>better nights.', string $img = 'assets/img/redesign/interior-1.jpg'): void {
    ?>
<article class="mx-card mx-hero">
  <span class="mx-blob mx-a"></span><span class="mx-blob mx-b"></span>
  <div>
    <h1><span class="mx-greet"><?= e(mx_greeting()) ?></span><span class="mx-comma">,</span><em><?= e($name) ?></em></h1>
    <p><?= e($message) ?></p>
  </div>
  <div style="padding:0 1.5rem">
    <div class="mx-arch"><img src="<?= e(BASE_URL) ?>/<?= e($img) ?>" alt="" loading="lazy"></div>
  </div>
  <p class="mx-note mx-script"><?= $note  ?></p>
</article>
<?php
}


function mx_focus(string $title, string $dateLabel, array $items): void {
    ?>
<article class="mx-card mx-focus">
  <h2>Bella Vista Quote</h2>
  <p class="mx-quote">“Every meal tells a story. Every guest becomes part of ours.”</p>
  <span class="mx-blob"></span><span class="mx-stamp mx-script">Bella<br>Vista &#9825;</span>
</article>
<?php
}


function mx_stats(array $stats): void {
    ?>
<div class="mx-card mx-stats" aria-label="Key numbers">
  <?php foreach ($stats as $s): ?>
    <div class="mx-stat">
      <span class="mx-ico"<?= $s[4] ? ' style="background:var(' . e($s[4]) . ')"' : '' ?> aria-hidden="true"><?= $s[0]  ?></span>
      <b class="mx-num"><?= e((string) $s[1]) ?></b>
      <span class="mx-lbl"><?= e($s[2]) ?></span>
      <span class="mx-delta<?= $s[3][0] !== '' ? ' mx-' . e($s[3][0]) : '' ?>"><?= e($s[3][1]) ?></span>
    </div>
  <?php endforeach; ?>
</div>
<?php
}


function mx_big(string $title, string $tag, string $value, string $sub): void {
    ?>
<article class="mx-card mx-dark mx-kitchen mx-arpg">
  <h2><?= e($title) ?> <span class="mx-v"><?= e($tag) ?></span></h2>
  <div class="mx-big mx-num"><?= e($value) ?></div>
  <p><?= e($sub) ?></p>
  <span class="mx-blob"></span>
</article>
<?php
}


function mx_bars(string $title, string $range, array $days, string $unit = 'guests'): void {
    $vals = array_map(static function ($d) { return (float) $d[2]; }, $days);
    $max = max($vals) > 0 ? max($vals) : 1;
    $hiIdx = array_search(max($vals), $vals, true);
    $loIdx = array_search(min($vals), $vals, true);
    $hasSpread = max($vals) !== min($vals);
    $note = max($vals) > 0
        ? 'Highest: ' . $days[$hiIdx][1] . ' (' . (int) max($vals) . ') · Lowest: ' . $days[$loIdx][1] . ' (' . (int) min($vals) . '). Bars start at zero.'
        : 'Nothing recorded in this period yet.';
    ?>
<article class="mx-card mx-dark mx-week">
  <h2><span><?= e($title) ?></span> <span class="mx-v"><?= e($range) ?></span></h2>
  <div class="mx-bars" role="img" aria-label="<?= e($title . '. ' . $note) ?>">
    <?php foreach ($days as $i => $d): $v = (float) $d[2]; $h = round($v / $max * 100, 2); ?>
      <div>
        <em><?= $hasSpread && $i === $loIdx ? "\u{25BC} " : ($hasSpread && $i === $hiIdx ? "\u{25B2} " : '') ?><?= (int) $v ?></em>
        <i class="<?= $hasSpread && $i === $hiIdx ? 'mx-hi' : ($hasSpread && $i === $loIdx ? 'mx-lo' : '') ?>" style="height:<?= e((string) $h) ?>%" aria-label="<?= e($d[1] . ': ' . (int) $v . ' ' . $unit) ?>"></i>
        <?= e($d[0]) ?>
      </div>
    <?php endforeach; ?>
  </div>
  <p class="mx-chart-note"><?= e($note) ?></p>
</article>
<?php
}


function mx_schedule(string $title, array $items, ?array $link = null, string $empty = 'Nothing scheduled.'): void {
    ?>
<article class="mx-card mx-sched">
  <h2><?= e($title) ?> <?php if ($link): ?><a class="mx-link" href="<?= e($link[1]) ?>"><?= e($link[0]) ?></a><?php endif; ?></h2>
  <ul class="mx-tl">
    <?php if (!$items): ?><li class="mx-empty"><div><?= e($empty) ?></div></li><?php endif; ?>
    <?php foreach ($items as $it): ?>
      <li>
        <time><?= e($it[0]) ?></time><i></i>
        <div><?php if (!empty($it[3])): ?><a href="<?= e($it[3]) ?>" class="mx-tl__a"><?= e($it[1]) ?></a><?php else: ?><?= e($it[1]) ?><?php endif; ?><?php if ($it[2] !== ''): ?><small><?= e($it[2]) ?></small><?php endif; ?></div>
      </li>
    <?php endforeach; ?>
  </ul>
</article>
<?php
}


function mx_notes(array $a, array $b): void {
    ?>
<div class="mx-card mx-notes">
  <?php foreach ([$a, $b] as $n): ?>
    <div class="mx-note-card<?= !empty($n[3]) ? ' mx-q' : '' ?>">
      <h2><?= e($n[0]) ?> <?php if (!empty($n[2])): ?><a class="mx-link" href="<?= e($n[2][1]) ?>"><?= e($n[2][0]) ?></a><?php endif; ?></h2>
      <p class="mx-script"><?= e($n[1]) ?></p>
    </div>
  <?php endforeach; ?>
</div>
<?php
}


function mx_quick(array $items): void {
    ?>
<article class="mx-card mx-quick" aria-label="Quick actions">
  <?php foreach ($items as $it): ?>
    <a href="<?= e($it[2]) ?>"><span class="mx-ico" aria-hidden="true"><?= $it[0] ?></span><?= e($it[1]) ?></a>
  <?php endforeach; ?>
</article>
<?php
}


function mx_insights(string $range, array $items): void {
    ?>
<article class="mx-card mx-insights" style="grid-column:span 12">
  <h2>Insights <span class="mx-v"><?= e($range) ?></span></h2>
  <ul class="mx-ins">
    <?php if (!$items): ?><li>Not enough activity yet to draw insights.</li><?php endif; ?>
    <?php foreach ($items as $t): ?><li><?= e($t) ?></li><?php endforeach; ?>
  </ul>
</article>
<?php
}


function mx_line(string $title, string $range, string $amount, array $delta, array $series): void {
    $n = count($series);
    $max = max($series) > 0 ? max($series) : 1;
    $pts = [];
    foreach ($series as $i => $v) {
        $x = $n > 1 ? round($i * 400 / ($n - 1), 1) : 0;
        $y = round(105 - ($v / $max) * 95, 1);
        $pts[] = $x . ' ' . $y;
    }
    $line = 'M' . implode(' L', $pts);
    $area = $line . ' V110 H0Z';
    ?>
<article class="mx-card mx-dark mx-rev">
  <h2><?= e($title) ?> <span class="mx-v"><?= e($range) ?></span></h2>
  <div class="mx-amt mx-num"><?= e($amount) ?></div>
  <p class="mx-d<?= $delta[0] !== '' ? ' mx-' . e($delta[0]) : '' ?>"><?= e($delta[1]) ?></p>
  <svg viewBox="0 0 400 110" preserveAspectRatio="none" role="img" aria-label="<?= e($title) ?> over the last 7 days">
    <defs>
      <linearGradient id="mxrg" x1="0" x2="0" y1="0" y2="1"><stop offset="0" stop-color="#f7b32b" stop-opacity=".4"/><stop offset="1" stop-color="#f7b32b" stop-opacity="0"/></linearGradient>
    </defs>
    <path d="<?= e($area) ?>" fill="url(#mxrg)"/>
    <path d="<?= e($line) ?>" fill="none" stroke="#ffd47a" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" vector-effect="non-scaling-stroke"/>
  </svg>
</article>
<?php
}


function mx_donut(string $title, string $tag, array $parts, string $unit = 'tables'): void {
    $total = 0;
    foreach ($parts as $p) { $total += (int) $p[1]; }
    $r = 46; $c = 2 * M_PI * $r; $offset = 0.0;
    ?>
<article class="mx-card mx-tables">
  <h2><?= e($title) ?> <span class="mx-v mx-num"><?= e($tag) ?></span></h2>
  <div class="mx-donut">
    <svg viewBox="0 0 120 120" role="img" aria-label="<?= e($title) ?>">
      <g transform="rotate(-90 60 60)" fill="none" stroke-width="14">
        <?php foreach ($parts as $p): if ($total <= 0 || (int) $p[1] <= 0) { continue; } $len = $p[1] / $total * $c; ?>
          <circle cx="60" cy="60" r="<?= $r ?>" style="stroke:var(<?= e($p[2]) ?>)" stroke-dasharray="<?= e((string) round(max(0, $len - 3), 2)) ?> <?= e((string) round($c, 2)) ?>" stroke-dashoffset="<?= e((string) round(-$offset, 2)) ?>" stroke-linecap="round"/>
        <?php $offset += $len; endforeach; ?>
        <?php if ($total <= 0): ?><circle cx="60" cy="60" r="<?= $r ?>" style="stroke:var(--mx-c3)"/><?php endif; ?>
      </g>
      <text x="60" y="58" text-anchor="middle" font-family="Cormorant Garamond" font-size="28" font-weight="500" class="mx-ring-n"><?= (int) $total ?></text>
      <text x="60" y="74" text-anchor="middle" font-size="9" font-family="Jost" class="mx-ring-u"><?= e($unit) ?></text>
    </svg>
    <ul class="mx-legend">
      <?php foreach ($parts as $p): ?>
        <li><i style="background:var(<?= e($p[2]) ?>)"></i><?= e($p[0]) ?><b><?= (int) $p[1] ?> &middot; <?= $total > 0 ? (int) round($p[1] / $total * 100) : 0 ?>%</b></li>
      <?php endforeach; ?>
    </ul>
  </div>
</article>
<?php
}


function mx_feed(string $title, string $tag, array $items, string $empty = 'No recent activity.'): void {
    $bgs = ['var(--honey)', 'var(--sage)', 'var(--blush)', '#e4d7f0'];
    ?>
<article class="mx-card mx-feed">
  <h2><?= e($title) ?> <span class="mx-v"><?= e($tag) ?></span></h2>
  <ul>
    <?php if (!$items): ?><li class="mx-empty"><div><?= e($empty) ?></div></li><?php endif; ?>
    <?php foreach ($items as $i => $it): ?>
      <li>
        <span class="mx-av" style="background:<?= e($bgs[$i % 4]) ?>" aria-hidden="true"><?= e(mx_initials($it[0])) ?></span>
        <div><?= e($it[1]) ?><small><b><?= e($it[2][0]) ?></b><?= $it[2][1] !== '' ? ' &middot; ' . e($it[2][1]) : '' ?></small></div>
        <time><?= e($it[3]) ?></time>
      </li>
    <?php endforeach; ?>
  </ul>
</article>
<?php
}
