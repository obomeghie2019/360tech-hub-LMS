<?php
require __DIR__ . '/includes/bootstrap.php';
$s = row('SELECT * FROM services WHERE slug = ? AND is_active = 1', [$_GET['slug'] ?? '']);
if (!$s) { http_response_code(404); $title = 'Not found'; require __DIR__ . '/includes/header.php'; echo '<section class="section"><div class="container"><h1>Service not found</h1><p><a href="' . url('services.php') . '">See all services</a></p></div></section>'; require __DIR__ . '/includes/footer.php'; exit; }
$active = 'services';
$title = $s['title'];
$meta_desc = $s['summary'];
$others = rows('SELECT title, slug, icon FROM services WHERE is_active = 1 AND id <> ? ORDER BY sort_order, id', [$s['id']]);
$related = rows('SELECT * FROM courses WHERE is_published = 1 AND (category LIKE ? OR title LIKE ?) ORDER BY sort_order LIMIT 3', ['%' . explode(' ', $s['title'])[0] . '%', '%' . explode(' ', $s['title'])[0] . '%']);
require __DIR__ . '/includes/header.php';
?>
<section class="page-hero"><div class="container">
  <a class="crumb" href="<?= url('services.php') ?>"><i class="bi bi-arrow-left"></i> All services</a>
  <h1><i class="bi <?= e($s['icon'] ?: 'bi-gear') ?>"></i> <?= e($s['title']) ?></h1>
  <p><?= e($s['summary']) ?></p>
</div></section>
<section class="section"><div class="container two-col">
  <article class="prose">
    <?php if ($s['image']): ?><img class="feature-img" src="<?= e(img_src($s['image'])) ?>" alt="<?= e($s['title']) ?>"><?php endif; ?>
    <?= $s['body'] /* trusted admin HTML */ ?>
    <?php if ($related): ?>
      <h3>Related courses</h3>
      <div class="card-grid small"><?php foreach ($related as $c) include __DIR__ . '/includes/course-card.php'; ?></div>
    <?php endif; ?>
  </article>
  <aside>
    <div class="panel">
      <h3>Request this service</h3>
      <?php $preset = $s['id']; include __DIR__ . '/includes/inquiry-form.php'; ?>
    </div>
    <div class="panel">
      <h4>Other services</h4>
      <?php foreach ($others as $o): ?>
        <a class="side-link" href="<?= url('service.php?slug=' . urlencode($o['slug'])) ?>"><i class="bi <?= e($o['icon'] ?: 'bi-gear') ?>"></i> <?= e($o['title']) ?></a>
      <?php endforeach; ?>
    </div>
  </aside>
</div></section>
<?php require __DIR__ . '/includes/footer.php'; ?>
