<?php
if (!function_exists('e')) {
    require_once __DIR__ . '/functions.php';
}

if (empty($breadcrumbs) || !is_array($breadcrumbs)) {
    return;
}
?>
<style>
  .breadcrumbs {
    max-width: 1200px;
    margin: 1rem auto 0;
    padding: 0 1.25rem;
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: .25rem;
    font-size: .82rem;
    color: var(--c-text-muted);
    letter-spacing: .02em;
  }
  @media (min-width: 992px) {
    .breadcrumbs { padding: 0 2rem; }
  }
  .breadcrumbs-list {
    list-style: none;
    margin: 0;
    padding: 0;
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: .35rem;
  }
  .breadcrumbs-item {
    display: inline-flex;
    align-items: center;
    gap: .35rem;
  }
  .breadcrumbs-item + .breadcrumbs-item::before {
    content: '/';
    color: var(--c-border);
    margin-right: .35rem;
  }
  .breadcrumbs-link {
    color: var(--c-text-muted);
    transition: color .15s ease;
  }
  .breadcrumbs-link:hover {
    color: var(--c-accent);
  }
  .breadcrumbs-current {
    color: var(--c-text);
    font-weight: 500;
  }
  @media (max-width: 575.98px) {
    .breadcrumbs { font-size: .78rem; }
  }
</style>

<nav class="breadcrumbs" aria-label="Breadcrumb">
  <ol class="breadcrumbs-list">
    <?php
    $lastIndex = count($breadcrumbs) - 1;
    foreach ($breadcrumbs as $i => $crumb):
        $label = (string) ($crumb['label'] ?? '');
        $url   = (string) ($crumb['url']   ?? '');
        if ($label === '') continue;
        $isLast = ($i === $lastIndex);
    ?>
      <li class="breadcrumbs-item">
        <?php if (!$isLast && $url !== ''): ?>
          <a class="breadcrumbs-link" href="<?= e($url) ?>"><?= e($label) ?></a>
        <?php else: ?>
          <span class="breadcrumbs-current" aria-current="page"><?= e($label) ?></span>
        <?php endif; ?>
      </li>
    <?php endforeach; ?>
  </ol>
</nav>