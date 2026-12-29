<?php
require __DIR__ . '/includes/bootstrap.php';
$active = 'academy';
$title = 'Academy — Courses';
$cat = trim($_GET['cat'] ?? '');
$s = trim($_GET['q'] ?? '');
$where = 'is_published = 1';
$params = [];
if ($cat !== '') { $where .= ' AND category = ?'; $params[] = $cat; }
if ($s !== '') { $where .= ' AND (title LIKE ? OR summary LIKE ?)'; $params[] = "%$s%"; $params[] = "%$s%"; }
$courses = rows("SELECT * FROM courses WHERE $where ORDER BY sort_order, id", $params);
$cats = rows("SELECT DISTINCT category FROM courses WHERE is_published = 1 AND category <> '' ORDER BY category");
require __DIR__ . '/includes/header.php';
?>
<section class="page-hero"><div class="container">
  <span class="eyebrow">360 Academy</span>
  <h1>Courses that build real skills</h1>
  <p>Learn online at your pace, then join our practical sessions at the hub. Earn a verifiable certificate when you finish.</p>
  <form class="search-bar" method="get">
    <input name="q" value="<?= e($s) ?>" placeholder="Search courses…">
    <select name="cat"><option value="">All categories</option>
      <?php foreach ($cats as $c): ?><option <?= $cat === $c['category'] ? 'selected' : '' ?>><?= e($c['category']) ?></option><?php endforeach; ?>
    </select>
    <button class="btn btn-primary"><i class="bi bi-search"></i></button>
  </form>
</div></section>
<section class="section"><div class="container">
  <?php if (!$courses): ?><p class="muted">No courses match your search.</p><?php endif; ?>
  <div class="card-grid"><?php foreach ($courses as $c) include __DIR__ . '/includes/course-card.php'; ?></div>
</div></section>
<?php require __DIR__ . '/includes/footer.php'; ?>
