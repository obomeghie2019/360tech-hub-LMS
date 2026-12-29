<?php
require __DIR__ . '/includes/bootstrap.php';
$p = row('SELECT * FROM pages WHERE slug = ? AND is_published = 1', [$_GET['slug'] ?? '']);
if (!$p) http_response_code(404);
$title = $p['title'] ?? 'Page not found';
$active = 'page-' . ($p['slug'] ?? '');
$meta_desc = $p ? excerpt($p['body']) : '';
require __DIR__ . '/includes/header.php';
?>
<section class="page-hero"><div class="container"><h1><?= e($title) ?></h1></div></section>
<section class="section"><div class="container narrow prose">
  <?php if ($p): ?>
    <?php if ($p['image']): ?><img class="feature-img" src="<?= e(img_src($p['image'])) ?>" alt=""><?php endif; ?>
    <?= $p['body'] /* trusted admin HTML */ ?>
  <?php else: ?>
    <p>Sorry, that page does not exist. <a href="<?= url() ?>">Go home</a>.</p>
  <?php endif; ?>
</div></section>
<?php require __DIR__ . '/includes/footer.php'; ?>
