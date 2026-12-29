<a class="course-card" href="<?= url('course.php?slug=' . urlencode($c['slug'])) ?>">
  <div class="thumb" style="background-image:url('<?= e(img_src($c['image'], 'assets/img/course.svg')) ?>')">
    <span class="badge"><?= e($c['level']) ?></span>
  </div>
  <div class="body">
    <span class="cat"><?= e($c['category']) ?></span>
    <h3><?= e($c['title']) ?></h3>
    <p><?= e($c['summary']) ?></p>
    <div class="meta">
      <span><i class="bi bi-clock"></i> <?= e($c['duration']) ?></span>
      <strong class="price"><?= e(money($c['price'])) ?></strong>
    </div>
  </div>
</a>
