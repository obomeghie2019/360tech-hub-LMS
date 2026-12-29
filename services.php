<?php
require __DIR__ . '/includes/bootstrap.php';
$active = 'services';
$title = 'Our Services';
$services = rows('SELECT * FROM services WHERE is_active = 1 ORDER BY sort_order, id');
require __DIR__ . '/includes/header.php';
?>
<section class="page-hero"><div class="container">
  <span class="eyebrow">Services</span>
  <h1>Technology solutions, all the way around</h1>
  <p>Training, software, infrastructure, security, power and automation — delivered by one accountable team.</p>
</div></section>
<section class="section"><div class="container card-grid">
  <?php foreach ($services as $s): ?>
    <a class="service-card" href="<?= url('service.php?slug=' . urlencode($s['slug'])) ?>">
      <span class="icon"><i class="bi <?= e($s['icon'] ?: 'bi-gear') ?>"></i></span>
      <h3><?= e($s['title']) ?></h3>
      <p><?= e($s['summary']) ?></p>
      <span class="more">Learn more <i class="bi bi-arrow-right"></i></span>
    </a>
  <?php endforeach; ?>
</div></section>
<?php require __DIR__ . '/includes/footer.php'; ?>
