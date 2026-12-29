<?php
require dirname(__DIR__) . '/includes/bootstrap.php';
$me = require_login();
$cid = (int)($_GET['course'] ?? $_POST['course'] ?? 0);
$c = row('SELECT * FROM courses WHERE id = ?', [$cid]);
$enr = $c ? enrollment($me['id'], $cid) : null;
$staff = is_admin(); // admins/instructors can preview any course
if (!$c || (!$staff && (!$enr || !in_array($enr['status'], ['active', 'completed'], true)))) {
    flash('You need an active enrolment to access this course.', 'danger');
    redirect($c ? 'course.php?slug=' . urlencode($c['slug']) : 'student/');
}
$overview = learn_path($cid);
$learner = $enr && !$staff;

/* A learner who has finished everything (e.g. after an instructor marked their last lab) is completed here. */
$finishNote = null;
if ($learner && $enr['status'] === 'active') {
    $fin = course_try_finish($me, $enr, $cid);
    if ($fin['done']) {
        flash('Congratulations! You have completed this course.');
        redirect('student/certificate.php?id=' . $enr['id']);
    }
    $finishNote = $fin['reason'];
}

$unlockAll = $staff || ($enr && $enr['status'] === 'completed');
$flow = course_flow((int)$me['id'], $cid, $unlockAll);

/* ---------- Which lesson is open? ---------- */
$lid = (int)($_GET['lesson'] ?? $_POST['lesson'] ?? 0);
$curMod = null;
$curIdx = null;
if ($lid) {
    foreach ($flow['modules'] as $m) {
        foreach ($m['lessons'] as $i => $l) if ((int)$l['id'] === $lid) { $curMod = $m; $curIdx = $i; }
    }
    if (!$curMod) { flash('That lesson was not found.', 'danger'); redirect($overview); }
    if (!$curMod['unlocked']) { flash($curMod['lock_reason'], 'info'); redirect($overview); }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $curMod && $learner) {
    csrf_check();
    q('INSERT IGNORE INTO lesson_progress (user_id, lesson_id) VALUES (?, ?)', [$me['id'], $lid]);
    $next = $curMod['lessons'][$curIdx + 1] ?? null;
    if ($next) redirect(learn_path($cid, 'lesson=' . (int)$next['id']));

    // that was the last lesson of the module
    $fin = course_try_finish($me, $enr, $cid);
    if ($fin['done']) {
        flash('Congratulations! You have completed this course.');
        redirect('student/certificate.php?id=' . $enr['id']);
    }
    $now = course_flow((int)$me['id'], $cid);
    foreach ($now['modules'] as $m) {
        if ((int)$m['id'] !== (int)$curMod['id']) continue;
        $todo = module_remaining($m);
        flash($todo
            ? 'Lessons done. To finish "' . $m['title'] . '" and unlock the next module you still need: ' . implode(', ', $todo) . '.'
            : 'Module "' . $m['title'] . '" is complete.', $todo ? 'info' : 'success');
    }
    redirect(learn_path($cid, 'module=' . (int)$curMod['id']) . '#m' . (int)$curMod['id']);
}

$lesson = $curMod ? row('SELECT * FROM lessons WHERE id = ?', [$lid]) : null;
$focus = (int)($_GET['module'] ?? 0);
$T = $flow['totals'];
$pct = $enr && $enr['status'] === 'completed' ? 100 : $T['percent'];
$title = $lesson ? $lesson['title'] : $c['title'];
require ROOT . '/includes/header.php';

/** One row of the checklist for a module (lessons, labs, assessment). */
function learn_items(array $m, int $cid, ?int $currentLesson = null): void
{
    $open = $m['unlocked'];
    foreach ($m['lessons'] as $l) {
        $cls = ($l['done'] ? 'done ' : '') . ($currentLesson === (int)$l['id'] ? 'on' : '');
        $ic = $l['done'] ? 'bi-check-circle-fill' : ($open ? 'bi-circle' : 'bi-lock');
        echo '<li class="' . $cls . '">' . ($open ? '<a href="' . learn_url($cid, 'lesson=' . (int)$l['id']) . '">' : '<span class="off">') .
            '<i class="bi ' . $ic . '"></i> ' . e($l['title']) . ($open ? '</a>' : '</span>') . '</li>';
    }
    foreach ($m['labs'] as $x) {
        $lab = $x['lab'];
        $r = $x['res'];
        $ic = $r['passed'] ? 'bi-check-circle-fill' : (!$open ? 'bi-lock' : ($lab['kind'] === 'lab' ? 'bi-terminal' : 'bi-pencil-square'));
        $st = $r['passed'] ? 'Passed ' . (int)$r['best'] . '%' : ($r['pending'] ? 'Waiting for marking' : ($r['best'] !== null ? 'Best ' . (int)$r['best'] . '% · pass ' . (int)$lab['pass_score'] . '%' : ''));
        echo '<li class="lab-item ' . ($r['passed'] ? 'done' : '') . '">' . ($open ? '<a href="' . url('student/lab.php?id=' . (int)$lab['id']) . '">' : '<span class="off">') .
            '<i class="bi ' . $ic . '"></i> <span>' . e($lab['title']) . ($x['required'] ? '' : ' <small>(optional)</small>') .
            ($st && $open ? '<small class="st">' . e($st) . '</small>' : '') . '</span>' . ($open ? '</a>' : '</span>') . '</li>';
    }
    $a = $m['assess'];
    if ($a['questions'] > 0) {
        $ready = $open && $m['assess_ready'];
        $ic = $a['passed'] ? 'bi-check-circle-fill' : ($ready ? 'bi-patch-question' : 'bi-lock');
        $st = $a['passed'] ? 'Passed ' . (int)$a['best'] . '%' : ($a['pending'] ? 'Waiting for marking' : ($ready ? ($a['best'] !== null ? 'Best ' . (int)$a['best'] . '%' : '') : 'Opens when all lessons are done'));
        echo '<li class="assess-item ' . ($a['passed'] ? 'done' : '') . '">' . ($ready ? '<a href="' . url('student/quiz.php?module=' . (int)$m['id']) . '">' : '<span class="off">') .
            '<i class="bi ' . $ic . '"></i> <span>Module assessment<small class="st">' . e($st) . '</small></span>' . ($ready ? '</a>' : '</span>') . '</li>';
    }
}
?>
<div class="learn">
  <aside class="learn-side">
    <a class="crumb" href="<?= url('student/') ?>"><i class="bi bi-arrow-left"></i> My courses</a>
    <h3><a href="<?= url($overview) ?>" style="color:inherit"><?= e($c['title']) ?></a></h3>
    <?= progress_bar($pct) ?>
    <p class="small"><strong><?= $pct ?>%</strong> complete<?= $T['steps_total'] ? ' · ' . $T['steps_done'] . ' of ' . $T['steps_total'] . ' steps' : '' ?></p>
    <?php foreach ($flow['modules'] as $m): $isCur = $curMod && (int)$curMod['id'] === (int)$m['id']; ?>
      <details class="side-mod <?= e($m['state']) ?>" <?= $isCur || ($m['unlocked'] && !$m['complete'] && !$curMod) || $focus === (int)$m['id'] ? 'open' : '' ?>>
        <summary>
          <i class="bi <?= $m['state'] === 'locked' ? 'bi-lock-fill' : ($m['state'] === 'done' && $m['steps_total'] ? 'bi-check-circle-fill' : 'bi-circle-half') ?>"></i>
          <span><?= e($m['title']) ?><small><?= $m['state'] === 'locked' ? 'Locked' : $m['percent'] . '%' ?></small></span>
        </summary>
        <ol class="learn-nav"><?php learn_items($m, $cid, $lesson ? (int)$lesson['id'] : null); ?></ol>
      </details>
    <?php endforeach; ?>
  </aside>

  <section class="learn-main">
  <?php if ($lesson): ?>
    <a class="crumb" href="<?= learn_url($cid, 'module=' . (int)$curMod['id']) . '#m' . (int)$curMod['id'] ?>"><i class="bi bi-arrow-left"></i> Module <?= (int)$curMod['number'] ?>: <?= e($curMod['title']) ?></a>
    <h1><?= e($lesson['title']) ?></h1>
    <?php if ($emb = embed_url($lesson['video_url'])): ?>
      <div class="video"><iframe src="<?= e($emb) ?>" allowfullscreen loading="lazy" title="Lesson video"></iframe></div>
    <?php elseif ($lesson['video_url']): ?>
      <p><a class="btn btn-outline" href="<?= e($lesson['video_url']) ?>" target="_blank" rel="noopener"><i class="bi bi-play-btn"></i> Watch lesson video</a></p>
    <?php endif; ?>
    <div class="prose"><?= $lesson['content'] /* trusted admin HTML */ ?></div>
    <?php $isDone = $curMod['lessons'][$curIdx]['done']; $hasNext = isset($curMod['lessons'][$curIdx + 1]); ?>
    <?php if ($learner): ?>
      <form method="post" class="learn-actions">
        <?= csrf_field() ?>
        <input type="hidden" name="course" value="<?= $cid ?>">
        <input type="hidden" name="lesson" value="<?= (int)$lesson['id'] ?>">
        <button class="btn btn-primary"><?= $isDone ? ($hasNext ? 'Next lesson' : 'Back to the module') : ($hasNext ? 'Mark complete & continue' : 'Mark complete & finish lessons') ?> <i class="bi bi-arrow-right"></i></button>
      </form>
    <?php else: ?>
      <p class="muted small">Preview mode (staff).</p>
    <?php endif; ?>

  <?php else: ?>
    <span class="eyebrow"><?= e($c['category']) ?></span>
    <h1><?= e($c['title']) ?></h1>
    <?php if (!$flow['modules']): ?>
      <div class="panel empty"><p>The modules for this course are being prepared. Check back soon.</p></div>
    <?php else: ?>
      <div class="panel progress-card">
        <div class="pc-top"><div><strong class="pc-pct"><?= $pct ?>%</strong><span>of the course completed</span></div>
          <?php if ($flow['next'] && $learner): ?><a class="btn btn-primary" href="<?= e($flow['next']['url']) ?>"><i class="bi bi-play-fill"></i> <?= $T['steps_done'] ? 'Continue' : 'Start learning' ?></a><?php endif; ?></div>
        <?= progress_bar($pct, 'lg') ?>
        <p class="small muted"><?= $T['steps_done'] ?> of <?= $T['steps_total'] ?> steps done · Modules <?= (int)$T['modules_done'] ?>/<?= (int)$T['modules_total'] ?></p>
        <div class="pc-parts">
          <?php foreach ([['lessons', 'Lessons', 'bi-collection-play'], ['labs', 'Practical labs', 'bi-terminal'], ['assess', 'Assessments', 'bi-patch-question']] as [$k, $lbl, $ic]): if (!$T[$k][1]) continue; $pp = (int)round($T[$k][0] / $T[$k][1] * 100); ?>
            <div><span><i class="bi <?= $ic ?>"></i> <?= $lbl ?></span><strong><?= $T[$k][0] ?>/<?= $T[$k][1] ?></strong><?= progress_bar($pp, 'sm') ?></div>
          <?php endforeach; ?>
        </div>
        <?php if ($flow['next'] && $flow['next']['kind'] === 'wait' && $learner): ?><p class="small muted"><i class="bi bi-hourglass-split"></i> <?= e($flow['next']['label']) ?>. Your instructor will mark it, or try again later.</p><?php endif; ?>
      </div>
      <?php if ($finishNote): ?><div class="notice" style="margin:1rem 0"><i class="bi bi-info-circle"></i> You have finished every module. <?= e($finishNote) ?></div><?php endif; ?>
      <p class="muted small"><i class="bi bi-info-circle"></i> To unlock the next module, finish the current one: every lesson, every required practical lab or task, and the module assessment.</p>
      <?php foreach ($flow['modules'] as $m): ?>
        <details class="mod <?= e($m['state']) ?>" id="m<?= (int)$m['id'] ?>" <?= $m['unlocked'] && (!$m['complete'] || $focus === (int)$m['id']) ? 'open' : '' ?>>
          <summary>
            <span class="mod-no"><?= $m['state'] === 'locked' ? '<i class="bi bi-lock-fill"></i>' : ($m['state'] === 'done' && $m['steps_total'] ? '<i class="bi bi-check-lg"></i>' : (int)$m['number']) ?></span>
            <span class="mod-title"><strong><?= e($m['title']) ?></strong><small><?= $m['state'] === 'locked' ? 'Locked' : ($m['steps_total'] ? $m['steps_done'] . ' of ' . $m['steps_total'] . ' steps' : 'Coming soon') ?></small></span>
            <span class="mod-bar"><?= $m['state'] === 'locked' ? '' : progress_bar($m['percent'], 'sm') . '<b>' . $m['percent'] . '%</b>' ?></span>
          </summary>
          <div class="mod-body">
            <?php if ($m['summary']): ?><p class="muted"><?= e($m['summary']) ?></p><?php endif; ?>
            <?php if ($m['state'] === 'locked'): ?><p class="lock-note"><i class="bi bi-lock"></i> <?= e($m['lock_reason']) ?></p><?php endif; ?>
            <ul class="check-list"><?php learn_items($m, $cid); ?></ul>
            <?php if (!$m['steps_total']): ?><p class="muted small">Content for this module is being prepared.</p><?php endif; ?>
          </div>
        </details>
      <?php endforeach; ?>
    <?php endif; ?>
  <?php endif; ?>
  </section>
</div>
<?php require ROOT . '/includes/footer.php'; ?>
