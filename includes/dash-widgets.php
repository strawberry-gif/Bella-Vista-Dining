<?php


if (!function_exists('e')) {
    require_once __DIR__ . '/functions.php';
}


function dash_quick_actions(array $items, string $title = 'Quick actions'): void {
    if (!$items) {
        return;
    }
    ?>
    <section class="dx-actions" aria-label="<?= e($title) ?>">
      <h2 class="dx-title"><?= e($title) ?></h2>
      <div class="dx-actions__grid">
        <?php foreach ($items as $it): ?>
          <a class="dx-action" href="<?= e(BASE_URL) ?>/<?= e(ltrim((string) $it[1], '/')) ?>">
            <span class="dx-action__label"><?= e($it[0]) ?></span>
            <?php if (!empty($it[2])): ?><span class="dx-action__sub"><?= e($it[2]) ?></span><?php endif; ?>
            <span class="dx-action__arrow" aria-hidden="true">&rarr;</span>
          </a>
        <?php endforeach; ?>
      </div>
    </section>
    <?php
}


function dash_inventory_url(string $role): ?string {
    $map = ['admin' => 'admin/inventory.php', 'manager' => 'manager/inventory.php', 'kitchen' => 'kitchen/inventory.php'];
    return $map[$role] ?? null;
}


function dash_stock_alerts(): array {
    $out = [];
    try {
        require_once __DIR__ . '/inventory.php';
        foreach (inventory_list() as $r) {
            if (isset($r['is_active']) && (int) $r['is_active'] !== 1) {
                continue;
            }
            $state = ingredient_state($r);
            if ($state !== 'ok') {
                $out[] = ['name' => (string) $r['name'], 'state' => $state, 'qty' => (float) $r['quantity'],
                          'unit' => (string) ($r['unit'] ?? ''), 'min' => (float) $r['min_stock']];
            }
        }
    } catch (Throwable $e) {
        error_log('[dash_stock_alerts] ' . $e->getMessage());
    }
    return $out;
}

function dash_stock_panel(array $alerts, ?string $inventoryPath): void {
    ?>
    <section class="dx-panel dx-stock" aria-label="Stock alerts">
      <header class="dx-panel__head">
        <h2 class="dx-title">Stock alerts</h2>
        <?php if ($inventoryPath): ?><a class="dx-link" href="<?= e(BASE_URL) ?>/<?= e($inventoryPath) ?>">Open inventory</a><?php endif; ?>
      </header>
      <?php if (!$alerts): ?>
        <p class="dx-empty">All active ingredients are above their minimum level.</p>
      <?php else: ?>
        <ul class="dx-list">
          <?php foreach (array_slice($alerts, 0, 6) as $a): ?>
            <li class="dx-list__row">
              <span class="dx-dot dx-dot--<?= $a['state'] === 'out' ? 'bad' : 'warn' ?>" aria-hidden="true"></span>
              <span class="dx-list__name"><?= e($a['name']) ?></span>
              <span class="dx-list__meta"><?= $a['state'] === 'out' ? 'Out of stock' : 'Low' ?> &middot; <?= e(rtrim(rtrim(number_format($a['qty'], 2, '.', ''), '0'), '.')) ?> <?= e($a['unit']) ?></span>
            </li>
          <?php endforeach; ?>
        </ul>
        <?php if (count($alerts) > 6): ?><p class="dx-empty"><?= (int) (count($alerts) - 6) ?> more not shown.</p><?php endif; ?>
      <?php endif; ?>
    </section>
    <?php
}


function dash_order_pipeline(array $counts): void {
    $labels = ['pending' => 'Pending', 'preparing' => 'Preparing', 'ready' => 'Ready', 'served' => 'Served'];
    $total = 0;
    foreach ($labels as $k => $_) { $total += (int) ($counts[$k] ?? 0); }
    ?>
    <section class="dx-panel dx-pipeline" aria-label="Order pipeline">
      <header class="dx-panel__head"><h2 class="dx-title">Order pipeline</h2><span class="dx-link"><?= (int) $total ?> order<?= $total === 1 ? '' : 's' ?></span></header>
      <div class="dx-bar" role="img" aria-label="Orders by status">
        <?php foreach ($labels as $k => $_): $n = (int) ($counts[$k] ?? 0); if ($total > 0 && $n > 0): ?>
          <span class="dx-bar__seg dx-bar__seg--<?= e($k) ?>" style="flex:<?= $n ?> 1 0"></span>
        <?php endif; endforeach; ?>
        <?php if ($total === 0): ?><span class="dx-bar__seg dx-bar__seg--empty" style="flex:1"></span><?php endif; ?>
      </div>
      <ul class="dx-legend">
        <?php foreach ($labels as $k => $label): ?>
          <li><span class="dx-dot dx-dot--<?= e($k) ?>" aria-hidden="true"></span><?= e($label) ?> <strong><?= (int) ($counts[$k] ?? 0) ?></strong></li>
        <?php endforeach; ?>
      </ul>
    </section>
    <?php
}


function dash_business_overview(array $rep, string $heading = 'Business overview'): void {
    $util = max(0, min(100, (float) $rep['utilization_pct']));
    $counts = [];
    foreach (['pending', 'preparing', 'ready', 'served'] as $k) {
        $counts[$k] = (int) ($rep['order_status'][$k]['orders'] ?? 0);
    }
    $topMax = 1;
    foreach ($rep['top_dishes'] as $d) { $topMax = max($topMax, (int) $d['qty']); }
    ?>
    <section class="dx-overview" aria-label="<?= e($heading) ?>">
      <h2 class="dx-title"><?= e($heading) ?> <span class="dx-title__date"><?= e(date('D, M j', strtotime((string) $rep['date']))) ?></span></h2>
      <div class="dx-kpis">
        <div class="dx-kpi dx-kpi--lead">
          <span class="dx-kpi__label">Net payments retained</span>
          <span class="dx-kpi__value"><?= e(peso((float) $rep['paid_total'])) ?></span>
          <span class="dx-kpi__sub"><?= e(peso((float) $rep['pending_total'])) ?> not yet paid</span>
        </div>
        <div class="dx-kpi">
          <span class="dx-kpi__label">Food ordered</span>
          <span class="dx-kpi__value"><?= e(peso((float) $rep['ordered_total'])) ?></span>
          <span class="dx-kpi__sub"><?= (int) $rep['orders_total'] ?> order<?= (int) $rep['orders_total'] === 1 ? '' : 's' ?> &middot; <?= e(peso((float) $rep['served_total'])) ?> served</span>
        </div>
        <div class="dx-kpi">
          <span class="dx-kpi__label">Reservations</span>
          <span class="dx-kpi__value"><?= (int) $rep['total_reservations'] ?></span>
          <span class="dx-kpi__sub"><?= (int) $rep['guests'] ?> guests expected</span>
        </div>
        <div class="dx-kpi">
          <span class="dx-kpi__label">Table utilization</span>
          <span class="dx-kpi__value"><?= e((string) $rep['utilization_pct']) ?>%</span>
          <span class="dx-meter" role="img" aria-label="Utilization <?= e((string) $rep['utilization_pct']) ?> percent"><span class="dx-meter__fill" style="width:<?= e((string) $util) ?>%"></span></span>
        </div>
      </div>
      <div class="dx-split">
        <?php dash_order_pipeline($counts); ?>
        <section class="dx-panel" aria-label="Top dishes">
          <header class="dx-panel__head"><h2 class="dx-title">Top dishes</h2></header>
          <?php if (empty($rep['top_dishes'])): ?>
            <p class="dx-empty">No dishes ordered on this date yet.</p>
          <?php else: ?>
            <ul class="dx-list">
              <?php foreach ($rep['top_dishes'] as $d): ?>
                <li class="dx-list__row dx-list__row--bar">
                  <span class="dx-list__name"><?= e($d['item_name']) ?></span>
                  <span class="dx-list__meta"><?= (int) $d['qty'] ?> &times; &middot; <?= e(peso((float) $d['amount'])) ?></span>
                  <span class="dx-meter dx-meter--thin"><span class="dx-meter__fill" style="width:<?= (int) round(100 * (int) $d['qty'] / $topMax) ?>%"></span></span>
                </li>
              <?php endforeach; ?>
            </ul>
          <?php endif; ?>
        </section>
      </div>
    </section>
    <?php
}
