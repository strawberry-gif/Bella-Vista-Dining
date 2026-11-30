<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/reservation.php';
require_once __DIR__ . '/../includes/operations-reports.php';
require_once __DIR__ . '/../includes/dash-widgets.php';
require_once __DIR__ . '/../includes/dash-ops.php';

require_role('admin');
$user = current_user();

$range = get_insights_range();
$from  = $range['from'];
$to    = $range['to'];

$kpis     = get_insights_kpis($from, $to);
$prev     = get_insights_kpis($range['prev_from'], $range['prev_to']);
$volume   = get_insights_volume($from, $to);
$hours    = get_insights_hour_buckets($from, $to);
$weekdays = get_insights_weekdays($from, $to);
$tables   = get_insights_tables($from, $to, 10);
$types    = get_insights_table_types($from, $to);
$status   = get_insights_status($from, $to);

$observations = get_insights_observations($kpis, $prev, $weekdays, $hours, $tables, $types);

$kpiDeltas = [
    'total'             => kpi_delta($kpis['total'],             $prev['total'],             'total'),
    'guests'            => kpi_delta($kpis['guests'],            $prev['guests'],            'guests'),
    'avg_party_size'    => kpi_delta($kpis['avg_party_size'],    $prev['avg_party_size'],    'avg_party_size'),
    'cancellation_rate' => kpi_delta($kpis['cancellation_rate'], $prev['cancellation_rate'], 'cancellation_rate'),
    'no_show_rate'      => kpi_delta($kpis['no_show_rate'],      $prev['no_show_rate'],      'no_show_rate'),
];

$maxVolume  = !empty($volume)   ? max(array_values($volume)) : 1;
$maxHour    = !empty($hours)    ? max(array_values($hours))  : 1;
$maxWeekday = !empty($weekdays) ? max($weekdays)             : 1;
$maxTable   = 1;
foreach ($tables as $t) {
    if ((int) $t['reservations'] > $maxTable) $maxTable = (int) $t['reservations'];
}

$dowLabels = ['Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat'];

$statusLabels = [
    'pending'    => 'Pending',
    'confirmed'  => 'Confirmed',
    'checked_in' => 'Checked in',
    'completed'  => 'Completed',
    'cancelled'  => 'Cancelled',
    'rejected'   => 'Rejected',
    'no_show'    => 'No-show',
];

$statusColors = [
    'pending'    => '#e0b24a',
    'confirmed'  => '#6cbf7a',
    'checked_in' => '#6b8ecf',
    'completed'  => '#d99b5a',
    'cancelled'  => '#d95555',
    'rejected'   => '#8b3a3a',
    'no_show'    => '#b87c3d',
];

$statusTotal = array_sum($status);
$segments = [];
$cumulative = 0.0;
if ($statusTotal > 0) {
    foreach ($status as $key => $count) {
        if ($count <= 0) continue;
        $pct = $count / $statusTotal * 100;
        $segments[] = $statusColors[$key] . ' ' . round($cumulative, 2) . '% ' . round($cumulative + $pct, 2) . '%';
        $cumulative += $pct;
    }
}
$donutGradient = $segments ? 'conic-gradient(' . implode(', ', $segments) . ')' : 'conic-gradient(#3a322d 0% 100%)';

$typeLabels = [
    'standard' => 'Standard',
    'family'   => 'Family',
    'vip'      => 'VIP',
];

$typeColors = [
    'standard' => '#cbb89a',
    'family'   => '#e0b24a',
    'vip'      => '#d99b5a',
];

$typeTotal = array_sum($types);
$typeSegments = [];
$typeCumulative = 0.0;
if ($typeTotal > 0) {
    foreach ($types as $key => $count) {
        if ($count <= 0) continue;
        $pct = $count / $typeTotal * 100;
        $typeSegments[] = $typeColors[$key] . ' ' . round($typeCumulative, 2) . '% ' . round($typeCumulative + $pct, 2) . '%';
        $typeCumulative += $pct;
    }
}
$typeGradient = $typeSegments ? 'conic-gradient(' . implode(', ', $typeSegments) . ')' : 'conic-gradient(#3a322d 0% 100%)';

$mostReservedType = get_insights_most_reserved_type($types);
$rev = get_insights_revenue($from, $to);
$mostReservedLabel = $mostReservedType !== null ? ($typeLabels[$mostReservedType] ?? ucfirst($mostReservedType)) : '—';

$base      = '../';
$pageTitle = 'Restaurant Insights';
$extraJs   = ['js/auto-refresh.js'];
include __DIR__ . '/../includes/header.php';
include __DIR__ . '/../includes/admin-nav.php';
?>

<div data-live-region="ops-hero"><?php mx_ops_dashboard('admin'); ?></div>

<div class="admin-shell mx-below" data-auto-refresh="30">

  <header class="admin-page-head">
    <div>
      <h1>Restaurant insights</h1>
      <p class="admin-page-sub">
        <?= (int) $range['days'] ?>-day window · <?= e(date('M j, Y', strtotime($from))) ?> – <?= e(date('M j, Y', strtotime($to))) ?>
      </p>
    </div>
  </header>

  <form class="insights-range" method="get">
    <div class="insights-range-field">
      <label class="insights-range-label" for="date_from">From</label>
      <input type="date" id="date_from" name="date_from" class="insights-range-input" value="<?= e($from) ?>">
    </div>
    <div class="insights-range-field">
      <label class="insights-range-label" for="date_to">To</label>
      <input type="date" id="date_to" name="date_to" class="insights-range-input" value="<?= e($to) ?>">
    </div>
    <div class="insights-range-actions">
      <button type="submit" class="insights-btn-primary">Apply</button>
      <a class="insights-btn-ghost" href="?date_from=<?= e(date('Y-m-d', strtotime('-6 days'))) ?>&date_to=<?= e(date('Y-m-d')) ?>">7d</a>
      <a class="insights-btn-ghost" href="?date_from=<?= e(date('Y-m-d', strtotime('-29 days'))) ?>&date_to=<?= e(date('Y-m-d')) ?>">30d</a>
      <a class="insights-btn-ghost" href="?date_from=<?= e(date('Y-m-d', strtotime('-89 days'))) ?>&date_to=<?= e(date('Y-m-d')) ?>">90d</a>
      <a class="insights-btn-ghost" href="?date_from=<?= e(date('Y-m-01')) ?>&date_to=<?= e(date('Y-m-d')) ?>">This month</a>
    </div>
  </form>

  <?php if ($kpis['total'] === 0): ?>
    <div class="insights-empty">
      <p class="insights-empty-title">No reservations in this period.</p>
      <p class="insights-empty-sub">Try a wider date range or check back after some bookings have been made.</p>
    </div>
  <?php else: ?>

    <section class="insights-kpis insights-kpis-6">

      <div class="kpi-card">
        <span class="kpi-label">Reservations</span>
        <span class="kpi-value"><?= (int) $kpis['total'] ?></span>
        <?php if ($kpiDeltas['total']['show']): ?>
          <span class="kpi-delta is-<?= e($kpiDeltas['total']['tone']) ?>">
            <?= $kpiDeltas['total']['dir'] === 'up' ? '↑' : ($kpiDeltas['total']['dir'] === 'down' ? '↓' : '→') ?>
            <?= e($kpiDeltas['total']['pct']) ?>%
          </span>
        <?php endif; ?>
      </div>

      <div class="kpi-card">
        <span class="kpi-label">Guests served</span>
        <span class="kpi-value"><?= (int) $kpis['guests'] ?></span>
        <?php if ($kpiDeltas['guests']['show']): ?>
          <span class="kpi-delta is-<?= e($kpiDeltas['guests']['tone']) ?>">
            <?= $kpiDeltas['guests']['dir'] === 'up' ? '↑' : ($kpiDeltas['guests']['dir'] === 'down' ? '↓' : '→') ?>
            <?= e($kpiDeltas['guests']['pct']) ?>%
          </span>
        <?php endif; ?>
      </div>

      <div class="kpi-card">
        <span class="kpi-label">Avg party size</span>
        <span class="kpi-value"><?= e($kpis['avg_party_size']) ?></span>
        <?php if ($kpiDeltas['avg_party_size']['show']): ?>
          <span class="kpi-delta is-<?= e($kpiDeltas['avg_party_size']['tone']) ?>">
            <?= $kpiDeltas['avg_party_size']['dir'] === 'up' ? '↑' : ($kpiDeltas['avg_party_size']['dir'] === 'down' ? '↓' : '→') ?>
            <?= e($kpiDeltas['avg_party_size']['pct']) ?>%
          </span>
        <?php endif; ?>
      </div>

      <div class="kpi-card">
        <span class="kpi-label">Cancellation rate</span>
        <span class="kpi-value"><?= e($kpis['cancellation_rate']) ?><span class="kpi-unit">%</span></span>
        <?php if ($kpiDeltas['cancellation_rate']['show']): ?>
          <span class="kpi-delta is-<?= e($kpiDeltas['cancellation_rate']['tone']) ?>">
            <?= $kpiDeltas['cancellation_rate']['dir'] === 'up' ? '↑' : ($kpiDeltas['cancellation_rate']['dir'] === 'down' ? '↓' : '→') ?>
            <?= e($kpiDeltas['cancellation_rate']['pct']) ?>%
          </span>
        <?php endif; ?>
      </div>

      <div class="kpi-card">
        <span class="kpi-label">No-show rate</span>
        <span class="kpi-value"><?= e($kpis['no_show_rate']) ?><span class="kpi-unit">%</span></span>
        <?php if ($kpiDeltas['no_show_rate']['show']): ?>
          <span class="kpi-delta is-<?= e($kpiDeltas['no_show_rate']['tone']) ?>">
            <?= $kpiDeltas['no_show_rate']['dir'] === 'up' ? '↑' : ($kpiDeltas['no_show_rate']['dir'] === 'down' ? '↓' : '→') ?>
            <?= e($kpiDeltas['no_show_rate']['pct']) ?>%
          </span>
        <?php endif; ?>
      </div>

      <div class="kpi-card">
        <span class="kpi-label">Most reserved type</span>
        <span class="kpi-value kpi-value-text"><?= e($mostReservedLabel) ?></span>
        <?php if ($mostReservedType !== null): ?>
          <span class="kpi-delta is-neutral"><?= (int) $types[$mostReservedType] ?> booking<?= $types[$mostReservedType] === 1 ? '' : 's' ?></span>
        <?php endif; ?>
      </div>

    </section>

    <section class="insights-kpis">
      <div class="kpi-card">
        <span class="kpi-label">Food orders placed</span>
        <span class="kpi-value kpi-value-text"><?= e(peso($rev['food_sales'])) ?></span>
        <span class="kpi-delta is-neutral"><?= (int) $rev['food_orders'] ?> order<?= $rev['food_orders'] === 1 ? '' : 's' ?>; placed-order value, not collected payments<?= $rev['best_day'] ? '; highest order-value day ' . e(date('M j', strtotime($rev['best_day']['date']))) . ' (' . e(peso($rev['best_day']['sales'])) . ')' : '' ?></span>
      </div>
      <div class="kpi-card">
        <span class="kpi-label">Reservation fees</span>
        <span class="kpi-value kpi-value-text"><?= e(peso($rev['fees_booked'])) ?></span>
        <span class="kpi-delta is-neutral">consumable; <?= e(peso($rev['fees_forfeited'])) ?> forfeited</span>
      </div>
      <div class="kpi-card">
        <span class="kpi-label">Payments collected</span>
        <span class="kpi-value kpi-value-text"><?= e(peso($rev['collected'])) ?></span>
        <span class="kpi-delta is-neutral"><?= e(peso($rev['awaiting'])) ?> awaiting confirmation</span>
      </div>
    </section>

    <?php if ($rev['payments']): ?>
    <section class="insight-card insight-card-wide">
      <header class="insight-card-head"><h2>Payment summary</h2><span class="insight-card-sub">By method and status</span></header>
      <div class="admin-table-wrap"><table class="admin-table">
        <thead><tr><th>Method</th><th>Status</th><th>Payments</th><th>Total</th></tr></thead>
        <tbody>
        <?php foreach ($rev['payments'] as $p): ?>
          <tr>
            <td data-label="Method"><?= e(payment_method_label($p['method'])) ?></td>
            <td data-label="Status"><?= e(ucwords(str_replace('_', ' ', $p['status']))) ?></td>
            <td data-label="Payments"><?= (int) $p['n'] ?></td>
            <td data-label="Total"><?= e(peso((float) $p['total'])) ?></td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table></div>
    </section>
    <?php endif; ?>

    <section class="insights-observations">
      <div class="insights-observations-head">
        <span class="insights-observations-icon">◆</span>
        <span class="insights-observations-title">What stands out</span>
      </div>
      <ul class="insights-observations-list">
        <?php foreach ($observations as $o): ?>
          <li><?= e($o) ?></li>
        <?php endforeach; ?>
      </ul>
    </section>

    <section class="insights-grid">

      <div class="insight-card insight-card-wide">
        <header class="insight-card-head">
          <h2>Reservation volume</h2>
          <span class="insight-card-sub">Bookings per day</span>
        </header>
        <div class="vchart">
          <?php foreach ($volume as $date => $count): ?>
            <?php
              $pct = $maxVolume > 0 ? ($count / $maxVolume) * 100 : 0;
              $isToday = $date === date('Y-m-d');
              $cls = 'vchart-col' . ($isToday ? ' is-today' : '');
            ?>
            <div class="<?= e($cls) ?>" title="<?= e(date('M j, Y', strtotime($date))) ?> · <?= (int) $count ?> booking<?= $count === 1 ? '' : 's' ?>">
              <div class="vchart-track">
                <div class="vchart-fill" style="height: <?= round($pct, 2) ?>%;"></div>
              </div>
            </div>
          <?php endforeach; ?>
        </div>
        <div class="vchart-footer">
          <span><?= e(date('M j', strtotime($from))) ?></span>
          <span class="vchart-footer-peak">Peak: <?= (int) $maxVolume ?> in a day</span>
          <span><?= e(date('M j', strtotime($to))) ?></span>
        </div>
      </div>

      <div class="insight-card">
        <header class="insight-card-head">
          <h2>Status distribution</h2>
          <span class="insight-card-sub"><?= (int) $statusTotal ?> total</span>
        </header>
        <div class="donut-wrap">
          <div class="donut" style="background: <?= e($donutGradient) ?>;">
            <div class="donut-hole">
              <span class="donut-total"><?= (int) $statusTotal ?></span>
              <span class="donut-label">total</span>
            </div>
          </div>
          <ul class="donut-legend">
            <?php foreach ($status as $key => $count): ?>
              <?php if ($count <= 0) continue; ?>
              <li class="donut-legend-item">
                <span class="donut-dot" style="background: <?= e($statusColors[$key]) ?>;"></span>
                <span class="donut-legend-label"><?= e($statusLabels[$key]) ?></span>
                <span class="donut-legend-value"><?= (int) $count ?></span>
              </li>
            <?php endforeach; ?>
          </ul>
        </div>
      </div>

      <div class="insight-card">
        <header class="insight-card-head">
          <h2>Table type usage</h2>
          <span class="insight-card-sub"><?= (int) $typeTotal ?> bookings</span>
        </header>
        <?php if ($typeTotal === 0): ?>
          <div class="insight-empty">No bookings in this period.</div>
        <?php else: ?>
          <div class="donut-wrap">
            <div class="donut" style="background: <?= e($typeGradient) ?>;">
              <div class="donut-hole">
                <span class="donut-total"><?= (int) $typeTotal ?></span>
                <span class="donut-label">total</span>
              </div>
            </div>
            <ul class="donut-legend">
              <?php foreach ($types as $key => $count): ?>
                <?php if ($count <= 0) continue; ?>
                <li class="donut-legend-item">
                  <span class="donut-dot" style="background: <?= e($typeColors[$key]) ?>;"></span>
                  <span class="donut-legend-label"><?= e($typeLabels[$key]) ?></span>
                  <span class="donut-legend-value"><?= (int) $count ?></span>
                </li>
              <?php endforeach; ?>
            </ul>
          </div>
        <?php endif; ?>
      </div>

      <div class="insight-card">
        <header class="insight-card-head">
          <h2>Peak booking times</h2>
          <span class="insight-card-sub">All confirmed+ slots</span>
        </header>
        <div class="hbars">
          <?php foreach ($hours as $slot => $count): ?>
            <?php $pct = $maxHour > 0 ? ($count / $maxHour) * 100 : 0; ?>
            <div class="hbar">
              <span class="hbar-label"><?= e(format_time_display($slot . ':00')) ?></span>
              <div class="hbar-track"><div class="hbar-fill" style="width: <?= round($pct, 2) ?>%;"></div></div>
              <span class="hbar-value"><?= (int) $count ?></span>
            </div>
          <?php endforeach; ?>
        </div>
      </div>

      <div class="insight-card">
        <header class="insight-card-head">
          <h2>Busiest days</h2>
          <span class="insight-card-sub">Confirmed+ by day of week</span>
        </header>
        <div class="hbars">
          <?php foreach ($weekdays as $dow => $count): ?>
            <?php if ($dow === 1 && $count === 0) continue; ?>
            <?php $pct = $maxWeekday > 0 ? ($count / $maxWeekday) * 100 : 0; ?>
            <div class="hbar">
              <span class="hbar-label"><?= e($dowLabels[$dow]) ?></span>
              <div class="hbar-track"><div class="hbar-fill" style="width: <?= round($pct, 2) ?>%;"></div></div>
              <span class="hbar-value"><?= (int) $count ?></span>
            </div>
          <?php endforeach; ?>
        </div>
      </div>

      <div class="insight-card insight-card-wide">
        <header class="insight-card-head">
          <h2>Top tables by bookings</h2>
          <span class="insight-card-sub">Top 10 by bookings in period</span>
        </header>
        <?php if (empty($tables)): ?>
          <div class="insight-empty">No table data yet.</div>
        <?php else: ?>
          <div class="hbars">
            <?php foreach ($tables as $t): ?>
              <?php
                $count = (int) $t['reservations'];
                $pct   = $maxTable > 0 ? ($count / $maxTable) * 100 : 0;
              ?>
              <div class="hbar">
                <span class="hbar-label hbar-label-table">
                  <?= e($t['table_number']) ?>
                  <span class="hbar-sublabel"><?= e($t['table_type']) ?></span>
                </span>
                <div class="hbar-track">
                  <div class="hbar-fill hbar-fill-<?= e($t['table_type']) ?>" style="width: <?= round($pct, 2) ?>%;"></div>
                </div>
                <span class="hbar-value"><?= $count ?></span>
              </div>
            <?php endforeach; ?>
          </div>
        <?php endif; ?>
      </div>

    </section>

  <?php endif; ?>

</div>

<style>
@media (min-width: 1200px) {
  .insights-kpis-6 { grid-template-columns: repeat(6, 1fr); }
}

.kpi-value-text {
  font-size: 1.4rem;
  letter-spacing: .01em;
}
</style>

<?php include __DIR__ . '/../includes/footer.php'; ?>