<?php

require_once __DIR__ . '/reservation.php';
require_once __DIR__ . '/floor-iso.php';


$today = (isset($today) && is_string($today) && $today !== '') ? $today : date('Y-m-d');

$fpUser = current_user();
$fpRole = $fpUser['role'];
$fpArea = $fpRole === 'admin' ? 'admin' : ($fpRole === 'manager' ? 'manager' : 'staff');
$fpConfig = [
    'csrfToken'    => csrf_token(),
    'baseUrl'      => BASE_URL,
    'date'         => date('Y-m-d'),
    'pollInterval' => max(3, (int) get_setting('floor_poll_interval_seconds', 10)) * 1000,
    'messagesUrl'  => $fpRole === 'manager' ? '' : BASE_URL . '/' . $fpArea . '/messages.php',   
    'opening'      => substr(get_opening_time(), 0, 5),
    'closing'      => substr(get_closing_time(), 0, 5),
    'role'         => $fpRole,
    'detailsUrl'   => $fpRole === 'manager' ? '' : BASE_URL . '/staff/reservation-view.php',   
];
$fpHeading = $fpHeading ?? 'h1';


try {
    $fpTables = get_floor_plan_data(date('Y-m-d'));
} catch (Throwable $fpErr) {
    $fpTables = [];
}
$fpStage = array_map(static function (array $t): array {
    return [
        'id' => $t['id'], 'table_number' => $t['table_number'], 'table_type' => $t['table_type'],
        'capacity' => $t['capacity'], 'position_x' => $t['position_x'], 'position_y' => $t['position_y'],
        'status' => $t['status'],
    ];
}, $fpTables);
$fpConfig['layout'] = floor_iso_layout_hash($fpStage);
?>
<?= floor_iso_css_link(BASE_URL . '/') ?>
<div class="fp-app" id="fp-app" data-config="<?= e(json_encode($fpConfig)) ?>">

  <header class="fp-top">
    <div class="fp-title">
      <<?= $fpHeading ?>>Floor plan</<?= $fpHeading ?>>
      <p class="fp-sub"><span id="fp-view-label">Live</span> · <span id="fp-clock"><?= e(date('g:i A')) ?></span></p>
    </div>

    <form class="fp-when" id="fp-when">
      <div class="fp-field">
        <label for="fp-date">Date</label>
        <input type="date" id="fp-date" value="<?= e($today) ?>">
      </div>
      <div class="fp-field">
        <label for="fp-time">Time</label>
        <input type="time" id="fp-time" step="60" value="" aria-label="Select exact floor-plan time (any minute; blank means live now)">
      </div>
      <button type="button" class="fp-btn" id="fp-now">Now</button>
    </form>
  </header>

  <section class="fp-stats" id="fp-stats" aria-label="Table counts">
    <button type="button" class="fp-stat" data-filter-status="">All <strong data-stat="total">–</strong></button>
    <button type="button" class="fp-stat is-available" data-filter-status="available">Available <strong data-stat="available">–</strong></button>
    <button type="button" class="fp-stat is-pending-approval" data-filter-status="pending_approval">Pending approval <strong data-stat="pending_approval">–</strong></button>
    <button type="button" class="fp-stat is-reserved" data-filter-status="reserved">Reserved <strong data-stat="reserved">–</strong></button>
    <button type="button" class="fp-stat is-occupied" data-filter-status="occupied">Occupied <strong data-stat="occupied">–</strong></button>
    <button type="button" class="fp-stat is-cleaning" data-filter-status="cleaning">Clean-up <strong data-stat="cleaning">–</strong></button>
  </section>

  <section class="fp-toolbar" aria-label="Filters and view">
    <div class="fp-field fp-grow">
      <label for="fp-search">Search</label>
      <input type="search" id="fp-search" placeholder="Table or guest name" autocomplete="off">
    </div>
    <div class="fp-field">
      <label for="fp-type">Type</label>
      <select id="fp-type">
        <option value="">All types</option>
        <option value="standard">Standard</option>
        <option value="family">Family</option>
        <option value="vip">VIP</option>
      </select>
    </div>
    <div class="fp-field">
      <label for="fp-cap">Seats</label>
      <select id="fp-cap">
        <option value="0">Any</option>
        <option value="2">2+</option>
        <option value="4">4+</option>
        <option value="6">6+</option>
        <option value="8">8+</option>
      </select>
    </div>
    <div class="fp-seg" role="group" aria-label="View">
      <button type="button" class="fp-seg-btn is-on" id="fp-view-plan" aria-pressed="true">Plan</button>
      <button type="button" class="fp-seg-btn" id="fp-view-list" aria-pressed="false">List</button>
    </div>
    <div class="fp-zoom" role="group" aria-label="Zoom">
      <button type="button" class="fp-btn" id="fp-zoom-out" aria-label="Zoom out">−</button>
      <span id="fp-zoom-val" aria-live="polite">100%</span>
      <button type="button" class="fp-btn" id="fp-zoom-in" aria-label="Zoom in">+</button>
      <button type="button" class="fp-btn" id="fp-zoom-fit">Fit</button>
    </div>
  </section>

  <div class="fp-layout">
    <section class="fp-stage-wrap" aria-label="Dining room">
      <div class="fp-alert" id="fp-alert" role="alert" hidden></div>

      <div class="fp-viewport fx-scroll" id="fp-viewport" tabindex="0" aria-label="Isometric floor plan, scrollable">
        <?= floor_iso_stage_html($fpStage, ['id' => 'fp-stage', 'mode' => 'view', 'label' => 'Isometric floor plan of the restaurant']) ?>
        <div class="fp-loading" id="fp-loading" hidden>Loading floor plan…</div>
      </div>

      <div class="fp-list" id="fp-list" hidden></div>

      <footer class="fp-foot">
        <?= floor_iso_legend_html(['available', 'pending_approval', 'reserved', 'occupied', 'cleaning', 'request']) ?>
        <span class="fp-sync"><span class="fp-sync-dot" id="fp-sync-dot"></span><span id="fp-sync">Connecting…</span></span>
      </footer>
    </section>

    <aside class="fp-panel" id="fp-panel" aria-label="Selected table">
      <div class="fp-panel-empty" id="fp-panel-empty">
        <span class="fp-empty-ico" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"><path d="M4 9h16M6 9v10M18 9v10M3 9l1.5-4h15L21 9"/><path d="M9 14h6"/></svg></span>
        <p class="fp-panel-empty-title">No table selected</p>
        <p>Tap a table on the plan to see its status, bookings and actions.</p>
      </div>
      <div id="fp-panel-content" hidden></div>
    </aside>
  </div>
</div>
