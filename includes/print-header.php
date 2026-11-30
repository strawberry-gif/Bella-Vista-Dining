<?php

$printBrand = brand_name();
$printAddr  = (string) get_setting('restaurant_address', '');
$printPhone = (string) get_setting('restaurant_phone', '');
$printUser  = current_user();
?>
<div class="print-only print-doc-head">
  <img class="receipt-logo bv-logo__img bv-logo__img--monogram" src="<?= e(brand_logo_url('logo-monogram.png')) ?>" alt="" width="40" height="40">
  <h1 class="print-doc-brand"><?= e($printBrand) ?></h1>
  <?php if ($printAddr !== ''): ?><p><?= e($printAddr) ?></p><?php endif; ?>
  <?php if ($printPhone !== ''): ?><p><?= e($printPhone) ?></p><?php endif; ?>
  <p class="print-doc-title"><?= e($printTitle ?? 'Report') ?></p>
  <dl class="print-doc-meta">
    <div><dt>Period</dt><dd><?= e($printPeriod ?? '') ?></dd></div>
    <div><dt>Printed</dt><dd><?= e(date('M j, Y g:i A')) ?></dd></div>
    <div><dt>Printed by</dt><dd><?= e($printUser['name'] ?? '') ?></dd></div>
  </dl>
</div>
