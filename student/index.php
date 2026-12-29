<?php
require dirname(__DIR__) . '/includes/bootstrap.php';
$me = require_login();
$enrs = rows('SELECT e.*, c.title, c.slug, c.image, c.duration, c.level FROM enrollments e JOIN courses c ON c.id = e.course_id WHERE e.user_id = ? ORDER BY e.enrolled_at DESC', [$me['id']]);
$title = 'My Learning';
$myReg = (registrations_for_user($me)[0] ?? null);
if ($myReg && $_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'request_mode') {
    csrf_check();
    $to = (string)($_POST['to_mode'] ?? '');
    if (!in_array($to, LEARNING_MODES, true) || $to === $myReg['schedule']) {
        flash('Choose a different learning mode.', 'danger');
    } elseif (val("SELECT COUNT(*) FROM mode_changes WHERE registration_id = ? AND status = 'requested'", [$myReg['id']]) > 0) {
        flash('You already have a request waiting for the hub.', 'info');
    } else {
        q("INSERT INTO mode_changes (registration_id, from_mode, to_mode, status, requested_by, note) VALUES (?,?,?,'requested',?,?)", [$myReg['id'], $myReg['schedule'], $to, $me['id'], mb_substr(trim($_POST['note'] ?? ''), 0, 300)]);
        flash('Your request was sent. The hub will confirm the change.');
    }
    redirect('student/');
}
$myReq = $myReg ? row("SELECT * FROM mode_changes WHERE registration_id = ? AND status = 'requested' ORDER BY id DESC LIMIT 1", [$myReg['id']]) : null;
$certBlock = null; // the first reason that stops a certificate on one of the learner's open courses
foreach ($enrs as $x) if ($x['status'] === 'active' && ($w = certificate_block_reason($me, (int)$x['course_id']))) { $certBlock = $w; break; }
require ROOT . '/includes/header.php';
?>
<section class="page-hero slim"><div class="container row-head">
  <div><span class="eyebrow">Student portal</span><h1>Hi, <?= e(explode(' ', $me['name'])[0]) ?></h1></div>
  <div class="btn-row">
    <a class="btn btn-ghost" href="<?= url('student/profile.php') ?>"><i class="bi bi-person-gear"></i> Profile</a>
    <a class="btn btn-ghost" href="<?= url('logout.php') ?>"><i class="bi bi-box-arrow-right"></i> Log out</a>
  </div>
</div></section>
<section class="section"><div class="container">
  <?php if ($certBlock): ?><div class="notice" style="margin-bottom:1rem"><i class="bi bi-info-circle"></i> <?= e($certBlock) ?></div><?php endif; ?>
  <?php if ($myReg): ?>
    <div class="panel" style="margin-bottom:1.2rem;display:flex;gap:1rem;justify-content:space-between;align-items:center;flex-wrap:wrap">
      <div><strong><i class="bi bi-arrow-left-right"></i> Learning mode: <?= e($myReg['schedule'] ?: 'not set') ?></strong>
        <div class="small muted"><?= $myReq ? 'Your request to switch to ' . e($myReq['to_mode']) . ' is waiting for the hub.' : 'Want to change how you learn? Ask the hub to switch you.' ?></div></div>
      <?php if (!$myReq): ?>
        <form method="post" class="btn-row" style="align-items:center"><?= csrf_field() ?><input type="hidden" name="action" value="request_mode">
          <select name="to_mode" aria-label="New learning mode"><?php foreach (LEARNING_MODES as $m): if ($m === $myReg['schedule']) continue; ?><option><?= e($m) ?></option><?php endforeach; ?></select>
          <button class="btn btn-outline btn-sm">Request change</button></form>
      <?php endif; ?>
    </div>
  <?php endif; ?>
  <h2>My courses</h2>
  <?php if (!$enrs): ?>
    <div class="panel empty"><p>You haven't enrolled in any course yet.</p><a class="btn btn-primary" href="<?= url('courses.php') ?>">Browse courses</a></div>
  <?php endif; ?>
  <div class="card-grid">
    <?php foreach ($enrs as $e):
      $active = in_array($e['status'], ['active', 'completed'], true);
      if ($active && $e['status'] === 'active') { $fin = course_try_finish($me, $e, (int)$e['course_id']); if ($fin['done']) $e['status'] = 'completed'; }
      $fl = $active ? course_flow((int)$me['id'], (int)$e['course_id'], $e['status'] === 'completed') : null;
      $pct = $fl ? ($e['status'] === 'completed' ? 100 : $fl['totals']['percent']) : 0; ?>
      <div class="course-card static">
        <div class="thumb" style="background-image:url('<?= e(img_src($e['image'], 'assets/img/course.svg')) ?>')">
          <span class="badge status-<?= e($e['status']) ?>"><?= e(ucfirst($e['status'])) ?></span>
        </div>
        <div class="body">
          <h3><?= e($e['title']) ?></h3>
          <?php if (in_array($e['status'], ['active', 'completed'], true)): ?>
            <?= progress_bar($pct) ?>
            <p class="small"><strong><?= $pct ?>%</strong> complete<?= $e['quiz_score'] !== null ? ' · Assessments avg ' . (int)$e['quiz_score'] . '%' : '' ?><br><span class="muted"><?= e(flow_breakdown($fl['totals'])) ?></span></p>
            <?php if ($e['status'] === 'active' && $fl['next']): ?><p class="small muted"><i class="bi bi-arrow-right-circle"></i> Next: <?= e($fl['next']['label']) ?></p><?php endif; ?>
            <div class="btn-row">
              <a class="btn btn-primary btn-sm" href="<?= $e['status'] === 'active' && $fl['next'] ? e($fl['next']['url']) : url('student/learn.php?course=' . $e['course_id']) ?>"><?= $e['status'] === 'completed' ? 'Review' : ($pct ? 'Continue' : 'Start') ?></a>
              <a class="btn btn-ghost-dark btn-sm" href="<?= url('student/learn.php?course=' . $e['course_id']) ?>">Modules</a>
              <?php if ($e['status'] === 'completed' && !certificate_block_reason($me, (int)$e['course_id'])): ?><a class="btn btn-outline btn-sm" href="<?= url('student/certificate.php?id=' . $e['id']) ?>"><i class="bi bi-award"></i> Certificate</a><?php endif; ?>
            </div>
          <?php elseif ($e['status'] === 'pending'): ?>
            <p class="small">Awaiting payment confirmation.</p>
            <a class="btn btn-outline btn-sm" href="<?= url('course.php?slug=' . urlencode($e['slug'])) ?>">Payment details</a>
          <?php else: ?>
            <p class="small">Not approved — please contact us.</p>
          <?php endif; ?>
        </div>
      </div>
    <?php endforeach; ?>
  </div>
</div></section>
<?php require ROOT . '/includes/footer.php'; ?>
