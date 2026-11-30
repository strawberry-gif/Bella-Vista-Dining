<?php

require_once __DIR__ . '/ordering.php';
$cartRaw = isset($cartRaw) && is_string($cartRaw) ? $cartRaw : '[]';
?>
<div class="cart" data-cart>
  <div class="cart__menu">
    <?php foreach ($menuGroups as $category => $items): ?>
      <?php if (empty($items)) continue; ?>
      <h3 class="cart__category"><?= e($category) ?></h3>
      <div class="cart__grid">
        <?php foreach ($items as $it): $ok = $it['status'] === 'available'; ?>
          <article class="cart-dish<?= $ok ? '' : ' is-unavailable' ?>" data-dish
                   data-id="<?= (int) $it['id'] ?>" data-name="<?= e($it['name']) ?>"
                   data-price="<?= e(number_format((float) $it['price'], 2, '.', '')) ?>" data-available="<?= $ok ? '1' : '0' ?>">
            <div class="cart-dish__img"><img src="<?= e(menu_item_image($it, BASE_URL . '/')) ?>" alt="<?= e($it['name']) ?>" loading="lazy" data-img-fallback></div>
            <div class="cart-dish__body">
              <h4><?= e($it['name']) ?></h4>
              <p><?= e((string) $it['description']) ?></p>
              <div class="cart-dish__foot">
                <strong><?= e(peso((float) $it['price'])) ?></strong>
                <?php if ($ok): ?>
                  <span class="cart-qty">
                    <button type="button" data-cart-dec aria-label="Remove one <?= e($it['name']) ?>">&minus;</button>
                    <output data-qty>0</output>
                    <button type="button" data-cart-inc aria-label="Add one <?= e($it['name']) ?>">+</button>
                  </span>
                <?php else: ?>
                  <span class="cart-dish__unavail">Unavailable</span>
                <?php endif; ?>
              </div>
            </div>
          </article>
        <?php endforeach; ?>
      </div>
    <?php endforeach; ?>
  </div>

  <aside class="cart__summary" aria-label="Your order">
    <h3>Your order</h3>
    <ul class="cart__lines" data-cart-lines></ul>
    <p class="cart__subtotal"><span>Subtotal</span> <strong data-cart-subtotal>₱0.00</strong></p>
    <p class="cart__min" data-cart-min></p>
    <button type="button" class="cart__clear" data-cart-clear>Clear order</button>
    <input type="hidden" name="cart" data-cart-input value="<?= e($cartRaw) ?>">
  </aside>
</div>
