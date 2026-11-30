</main>

<script src="<?= e($base ?? '') ?>assets/bootstrap/bootstrap.bundle.min.js"></script>
<script src="<?= e($base ?? '') ?>assets/js/bella.js?v=<?= e($bellaJsVer ?? '1') ?>" defer></script>
<script src="<?= e($base ?? '') ?>assets/js/mobile-nav.js"></script>
<script src="<?= e($base ?? '') ?>assets/js/polish.js"></script>
<script src="<?= e($base ?? '') ?>assets/js/ui-actions.js"></script>
<script src="<?= e($base ?? '') ?>assets/js/password-toggle.js" defer></script>

<?php if (function_exists('current_user') && current_user() && in_array(current_user()['role'], ['customer', 'staff', 'admin', 'manager', 'kitchen'], true)): ?>
  <script src="<?= e($base ?? '') ?>assets/js/messages.js" defer></script>
  <script src="<?= e($base ?? '') ?>assets/js/notifications.js" defer></script>
<?php endif; ?>

<?php foreach (($extraJs ?? []) as $js): ?>
  <script src="<?= e($base ?? '') ?>assets/<?= e($js) ?>" defer></script>
<?php endforeach; ?>

</body>
</html>