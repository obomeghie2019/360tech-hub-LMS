<?php
/* Module assessment: the quiz questions of one module. Passing it (with the lessons and required labs) unlocks the next module. */
require dirname(__DIR__) . '/includes/bootstrap.php';
$me = require_login();
$mid = (int)($_GET['module'] ?? $_POST['module'] ?? 0);

// older links used ?course=ID: send the learner to their next step instead
if (!$mid && ($oldCid = (int)($_GET['course'] ?? 0))) redirect('student/learn.php?course=' . $oldCid);

$m = row('SELECT * FROM modules WHERE id = ? AND is_published = 1', [$mid]);
$c = $m ? row('SELECT * FROM courses WHERE id = ?', [$m['course_id']]) : null;
if (!$c) { flash('That assessment was not found.', 'danger'); redirect('student/'); }
$cid = (int)$c['id'];
$enr = enrollment($me['id'], $cid);
if (!$enr || !in_array($enr['status'], ['active', 'completed'], true)) {
    flash('You need an active enrolment to take this assessment.', 'danger');
    redirect('student/');
}
$flow = course_flow((int)$me['id'], $cid, $enr['status'] === 'completed');
$fm = null;
foreach ($flow['modules'] as $x) if ((int)$x['id'] === $mid) $fm = $x;
if (!$fm || !$fm['unlocked']) {
    flash($fm['lock_reason'] ?? 'That module is not available yet.', 'info');
    redirect(learn_path($cid));
}
if (!$fm['assess_ready']) {
    flash('Finish all the lessons in this module before its assessment.', 'info');
    redirect(learn_path($cid, 'module=' . $mid) . '#m' . $mid);
}
$qs = rows('SELECT * FROM questions WHERE module_id = ? ORDER BY sort_order, id', [$mid]);
if (!$qs) { flash('This module has no assessment.', 'info'); redirect(learn_path($cid, 'module=' . $mid) . '#m' . $mid); }

$pass = (int)setting('pass_mark', '50');
$result = null;
$last = row('SELECT * FROM quiz_attempts WHERE user_id = ? AND module_id = ? ORDER BY id DESC LIMIT 1', [$me['id'], $mid]);

/** Turns a stored attempt into the numbers shown on screen. */
function quiz_view(array $a): array
{
    return ['score' => $a['score'], 'passed' => (bool)$a['passed'], 'pending' => $a['status'] === 'needs_review' && $a['score'] === null,
            'details' => json_decode((string)$a['details'], true) ?: [], 'note' => $a['ai_feedback']];
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $details = [];
    $earned = 0.0;
    $total = 0;
    $short = [];
    foreach ($qs as $q) {
        $pts = max(1, (int)$q['points']);
        $total += $pts;
        $ans = trim((string)($_POST['q' . $q['id']] ?? ''));
        if ($q['qtype'] === 'short') {
            $details[$q['id']] = ['type' => 'short', 'q' => $q['question'], 'answer' => mb_substr($ans, 0, 3000), 'points' => $pts, 'score' => null, 'feedback' => ''];
            $short[] = ['id' => (int)$q['id'], 'question' => $q['question'], 'guide' => (string)$q['model_answer'], 'answer' => $ans];
        } else {
            $ok = $ans === $q['answer'];
            if ($ok) $earned += $pts;
            $details[$q['id']] = ['type' => 'mcq', 'q' => $q['question'], 'answer' => $ans, 'right' => $q['answer'], 'ok' => $ok, 'points' => $pts];
        }
    }
    $status = 'graded';
    $model = null;
    $note = null;
    if ($short) {
        $r = ai_ready() ? ai_grade_answers($short) : ['ok' => false, 'error' => 'AI marking is switched off.', 'model' => null];
        if ($r['ok']) {
            $model = $r['model'];
            foreach ($r['results'] as $id => $res) {
                $details[$id]['score'] = $res['score'];
                $details[$id]['feedback'] = $res['feedback'];
                $earned += $details[$id]['points'] * $res['score'] / 100;
            }
        } else {
            $status = 'needs_review';
            $note = $r['error'];
        }
    }
    $score = $status === 'graded' ? (int)round($earned / max(1, $total) * 100) : null;
    $passed = $score !== null && $score >= $pass;
    q('INSERT INTO quiz_attempts (user_id, course_id, module_id, score, passed, status, details, ai_feedback, ai_model) VALUES (?,?,?,?,?,?,?,?,?)',
        [$me['id'], $cid, $mid, $score, $passed ? 1 : 0, $status, json_encode($details, JSON_UNESCAPED_UNICODE), $note, $model]);
    $attemptId = (int)db()->lastInsertId();
    $result = quiz_view(row('SELECT * FROM quiz_attempts WHERE id = ?', [$attemptId]));
    $last = row('SELECT * FROM quiz_attempts WHERE id = ?', [$attemptId]);
    if ($passed) {
        $fin = course_try_finish($me, $enr, $cid);
        if ($fin['done'] && $enr['status'] !== 'completed') {
            flash('Congratulations! You have completed this course.');
            redirect('student/certificate.php?id=' . $enr['id']);
        }
    }
} elseif (!isset($_GET['again']) && $last && ((int)$last['passed'] === 1 || ($last['status'] === 'needs_review' && $last['score'] === null))) {
    $result = quiz_view($last); // already passed, or still waiting to be marked
}

/* What the learner should do next, after seeing a result */
$after = course_flow((int)$me['id'], $cid, $enr['status'] === 'completed');
$thisMod = null;
$nextMod = null;
foreach ($after['modules'] as $i => $x) {
    if ((int)$x['id'] === $mid) { $thisMod = $x; $nextMod = $after['modules'][$i + 1] ?? null; }
}
$todo = $thisMod ? module_remaining($thisMod) : [];

$title = 'Module assessment — ' . $m['title'];
require ROOT . '/includes/header.php';
?>
<section class="section"><div class="container narrow">
  <a class="crumb" href="<?= learn_url($cid, 'module=' . $mid) . '#m' . $mid ?>"><i class="bi bi-arrow-left"></i> Back to <?= e($c['title']) ?></a>
  <span class="eyebrow">Module <?= (int)$fm['number'] ?> assessment</span>
  <h1><?= e($m['title']) ?></h1>
  <p class="muted"><?= count($qs) ?> questions · pass mark <?= $pass ?>%</p>
  <?php if ($result): ?>
    <?php if ($result['pending']): ?>
      <div class="alert alert-info">Your answers were received. The written answers could not be marked automatically just now (<?= e($result['note'] ?: 'waiting for marking') ?>). Your instructor will mark them, and your result will appear here.</div>
    <?php else: ?>
      <div class="alert alert-<?= $result['passed'] ? 'success' : 'danger' ?>">
        You scored <strong><?= (int)$result['score'] ?>%</strong>.
        <?= $result['passed'] ? 'Well done, you passed this assessment!' : 'Not quite. Review the lessons and try again.' ?>
      </div>
      <?php foreach ($result['details'] as $d): if ($d['type'] !== 'short') continue; ?>
        <div class="panel"><strong><?= e($d['q']) ?></strong><p class="small muted"><?= e($d['answer']) ?></p>
          <p><span class="tag"><?= (int)$d['score'] ?>%</span> <?= e($d['feedback']) ?></p></div>
      <?php endforeach; ?>
      <?php if ($result['passed']): ?>
        <?php if ($thisMod && $thisMod['complete']): ?>
          <div class="panel"><strong><i class="bi bi-check-circle-fill" style="color:var(--primary)"></i> Module <?= (int)$thisMod['number'] ?> is complete.</strong>
            <?= $nextMod ? 'Module ' . (int)$nextMod['number'] . ', “' . e($nextMod['title']) . '”, is now unlocked.' : '' ?></div>
          <?php if ($after['next']): ?><a class="btn btn-primary" href="<?= e($after['next']['url']) ?>">Continue <i class="bi bi-arrow-right"></i></a><?php endif; ?>
        <?php else: ?>
          <div class="panel"><strong>You passed the assessment.</strong> To finish this module and unlock the next one you still need: <?= e(implode(', ', $todo)) ?>.</div>
          <?php if ($after['next']): ?><a class="btn btn-primary" href="<?= e($after['next']['url']) ?>">Go to the next step <i class="bi bi-arrow-right"></i></a><?php endif; ?>
        <?php endif; ?>
        <a class="btn btn-outline" href="<?= url("student/quiz.php?module=$mid&again=1") ?>">Retake to improve my score</a>
      <?php else: ?><a class="btn btn-outline" href="<?= url("student/quiz.php?module=$mid&again=1") ?>">Retake assessment</a><?php endif; ?>
    <?php endif; ?>
  <?php else: ?>
    <form method="post" class="quiz" data-loading="Marking your answers… this can take up to a minute.">
      <?= csrf_field() ?><input type="hidden" name="module" value="<?= $mid ?>">
      <?php foreach ($qs as $i => $q): ?>
        <fieldset class="panel">
          <legend><?= ($i + 1) ?>. <?= e($q['question']) ?></legend>
          <?php if ($q['qtype'] === 'short'): ?>
            <textarea name="q<?= (int)$q['id'] ?>" rows="4" required maxlength="3000" placeholder="Write your answer in your own words…" style="width:100%"></textarea>
          <?php else: foreach (['a', 'b', 'c', 'd'] as $o): if ($q['option_' . $o] === null || $q['option_' . $o] === '') continue; ?>
            <label class="opt"><input type="radio" name="q<?= (int)$q['id'] ?>" value="<?= $o ?>" required> <?= e($q['option_' . $o]) ?></label>
          <?php endforeach; endif; ?>
        </fieldset>
      <?php endforeach; ?>
      <button class="btn btn-primary btn-lg">Submit answers</button>
    </form>
  <?php endif; ?>
</div></section>
<?php require ROOT . '/includes/footer.php'; ?>
