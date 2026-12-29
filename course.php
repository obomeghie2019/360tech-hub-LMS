<?php
require __DIR__ . '/includes/bootstrap.php';
$c = row('SELECT * FROM courses WHERE slug = ? AND is_published = 1', [$_GET['slug'] ?? '']);
if (!$c) { http_response_code(404); $title = 'Course not found'; require __DIR__ . '/includes/header.php'; echo '<section class="section"><div class="container"><h1>Course not found</h1><p><a href="' . url('courses.php') . '">Browse courses</a></p></div></section>'; require __DIR__ . '/includes/footer.php'; exit; }
$me = current_user();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $me = require_login();
    $enr = enrollment($me['id'], $c['id']);
    if (!$enr) {
        $status = (float)$c['price'] > 0 ? 'pending' : 'active';
        q('INSERT INTO enrollments (user_id, course_id, status, payment_ref) VALUES (?,?,?,?)',
            [$me['id'], $c['id'], $status, mb_substr(trim($_POST['payment_ref'] ?? ''), 0, 120) ?: null]);
        flash($status === 'active' ? 'You are enrolled. Start learning!' : 'Enrolment received. Your access will be activated once your payment is confirmed.');
    } elseif ($enr['status'] === 'pending' && !empty($_POST['payment_ref'])) {
        q('UPDATE enrollments SET payment_ref = ? WHERE id = ?', [mb_substr(trim($_POST['payment_ref']), 0, 120), $enr['id']]);
        flash('Payment reference updated. We will confirm it shortly.');
    }
    redirect('course.php?slug=' . urlencode($c['slug']));
}

$mods = course_modules((int)$c['id']);
$byMod = [];
foreach (rows('SELECT id, module_id, title FROM lessons WHERE course_id = ? ORDER BY sort_order, id', [$c['id']]) as $l) $byMod[(int)$l['module_id']]['lessons'][] = $l;
foreach (rows('SELECT module_id, kind, title FROM labs WHERE course_id = ? AND is_published = 1 ORDER BY sort_order, id', [$c['id']]) as $l) $byMod[(int)$l['module_id']]['labs'][] = $l;
foreach (rows('SELECT module_id, COUNT(*) AS n FROM questions WHERE course_id = ? GROUP BY module_id', [$c['id']]) as $l) $byMod[(int)$l['module_id']]['qs'] = (int)$l['n'];
$nLessons = $nLabs = $nAssess = 0;
foreach ($mods as $m) {
    $x = $byMod[(int)$m['id']] ?? [];
    $nLessons += count($x['lessons'] ?? []);
    $nLabs += count($x['labs'] ?? []);
    $nAssess += !empty($x['qs']) ? 1 : 0;
}
$enr = $me ? enrollment($me['id'], $c['id']) : null;
$active = 'academy';
$title = $c['title'];
$meta_desc = $c['summary'];
require __DIR__ . '/includes/header.php';
?>
<section class="page-hero course-hero"><div class="container">
  <a class="crumb" href="<?= url('courses.php') ?>"><i class="bi bi-arrow-left"></i> All courses</a>
  <span class="eyebrow"><?= e($c['category']) ?></span>
  <h1><?= e($c['title']) ?></h1>
  <p><?= e($c['summary']) ?></p>
  <div class="chips">
    <span><i class="bi bi-bar-chart"></i> <?= e($c['level']) ?></span>
    <span><i class="bi bi-clock"></i> <?= e($c['duration']) ?></span>
    <span><i class="bi bi-layers"></i> <?= count($mods) ?> <?= count($mods) === 1 ? 'module' : 'modules' ?></span>
    <span><i class="bi bi-collection-play"></i> <?= $nLessons ?> lessons</span>
    <?php if ($nLabs): ?><span><i class="bi bi-terminal"></i> <?= $nLabs ?> tasks &amp; labs</span><?php endif; ?>
    <?php if ($nAssess): ?><span><i class="bi bi-patch-check"></i> <?= $nAssess ?> <?= $nAssess === 1 ? 'assessment' : 'assessments' ?> + certificate</span><?php endif; ?>
  </div>
</div></section>
<section class="section"><div class="container two-col">
  <article class="prose">
    <?php if ($c['image']): ?><img class="feature-img" src="<?= e(img_src($c['image'])) ?>" alt=""><?php endif; ?>
    <?= $c['description'] /* trusted admin HTML */ ?>
    <h3>Course content</h3>
    <p class="muted small">You study one module at a time. To unlock the next module, finish the lessons, the required practical labs and the module assessment.</p>
    <?php foreach ($mods as $mi => $m): $x = $byMod[(int)$m['id']] ?? []; ?>
      <div class="outline-mod">
        <h4><span class="mod-no"><?= $mi + 1 ?></span> <?= e($m['title']) ?></h4>
        <?php if ($m['summary']): ?><p class="muted small"><?= e($m['summary']) ?></p><?php endif; ?>
        <ol class="lesson-list">
          <?php foreach ($x['lessons'] ?? [] as $l): ?><li><i class="bi bi-play-circle"></i> <?= e($l['title']) ?></li><?php endforeach; ?>
          <?php foreach ($x['labs'] ?? [] as $l): ?><li><i class="bi <?= $l['kind'] === 'lab' ? 'bi-terminal' : 'bi-pencil-square' ?>"></i> <?= e($l['title']) ?> <small class="muted">(<?= $l['kind'] === 'lab' ? 'practical lab' : 'task' ?>)</small></li><?php endforeach; ?>
          <?php if (!empty($x['qs'])): ?><li><i class="bi bi-patch-question"></i> Module assessment</li><?php endif; ?>
          <?php if (!$x): ?><li class="muted">Content is being prepared.</li><?php endif; ?>
        </ol>
      </div>
    <?php endforeach; ?>
    <?php if (!$mods): ?><p class="muted">Modules are being prepared.</p><?php endif; ?>
  </article>
  <aside>
    <div class="panel enrol-box">
      <div class="price-big"><?= e(money($c['price'])) ?></div>
      <?php if (!$me): ?>
        <a class="btn btn-primary btn-block" href="<?= url('register.php?next=' . urlencode('course.php?slug=' . $c['slug'])) ?>">Create account to enrol</a>
        <p class="muted center">Already have an account? <a href="<?= url('login.php') ?>">Log in</a></p>
      <?php elseif (!$enr): ?>
        <form method="post" class="form">
          <?= csrf_field() ?>
          <?php if ((float)$c['price'] > 0): ?>
            <p class="small">Pay by bank transfer, then enter your payment reference or sender name:</p>
            <pre class="bank"><?= e(setting('bank_details')) ?></pre>
            <label>Payment reference / sender name<input name="payment_ref" maxlength="120" placeholder="e.g. TRF-123456 / John Okoro"></label>
          <?php endif; ?>
          <button class="btn btn-primary btn-block"><i class="bi bi-mortarboard"></i> Enrol now</button>
        </form>
      <?php elseif ($enr['status'] === 'pending'): ?>
        <div class="alert alert-info">Enrolment pending payment confirmation.</div>
        <pre class="bank"><?= e(setting('bank_details')) ?></pre>
        <form method="post" class="form"><?= csrf_field() ?>
          <label>Payment reference<input name="payment_ref" value="<?= e($enr['payment_ref']) ?>" maxlength="120" required></label>
          <button class="btn btn-outline btn-block">Update reference</button>
        </form>
      <?php elseif ($enr['status'] === 'rejected'): ?>
        <div class="alert alert-danger">This enrolment was not approved. Please <a href="<?= url('contact.php') ?>">contact us</a>.</div>
      <?php else: ?>
        <div class="progress"><span style="width:<?= course_progress($me['id'], $c['id']) ?>%"></span></div>
        <p class="small"><?= course_progress($me['id'], $c['id']) ?>% complete</p>
        <a class="btn btn-primary btn-block" href="<?= url('student/learn.php?course=' . $c['id']) ?>"><?= $enr['status'] === 'completed' ? 'Review course' : 'Continue learning' ?></a>
        <?php if ($enr['status'] === 'completed'): ?><a class="btn btn-outline btn-block" href="<?= url('student/certificate.php?id=' . $enr['id']) ?>"><i class="bi bi-award"></i> View certificate</a><?php endif; ?>
      <?php endif; ?>
    </div>
  </aside>
</div></section>
<?php require __DIR__ . '/includes/footer.php'; ?>
