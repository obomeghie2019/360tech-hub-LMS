<?php
require dirname(__DIR__) . '/includes/bootstrap.php';
$me = require_admin();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $act = $_POST['action'] ?? '';
    $id = (int)($_POST['id'] ?? 0);
    if ($act === 'mark' || $act === 'rerun') {
        $s = row('SELECT s.*, l.pass_score FROM lab_submissions s JOIN labs l ON l.id = s.lab_id WHERE s.id = ?', [$id]);
        if ($s && $act === 'rerun') {
            $r = lab_grade_submission($id);
            flash($r['ok'] ? 'AI marked it: ' . $r['score'] . '%.' : 'AI could not mark it: ' . $r['error'], $r['ok'] ? 'success' : 'danger');
        } elseif ($s) {
            $fs = trim((string)($_POST['final_score'] ?? ''));
            q("UPDATE lab_submissions SET final_score = ?, instructor_feedback = ?, graded_by = ?, status = 'graded' WHERE id = ?",
                [is_numeric($fs) ? max(0, min(100, (int)$fs)) : null, mb_substr(trim((string)($_POST['instructor_feedback'] ?? '')), 0, 3000) ?: null, $me['id'], $id]);
            flash('Marks saved.');
        }
        redirect('admin/submissions.php?id=' . $id);
    }
    if ($act === 'quiz_rerun' || $act === 'quiz_mark') {
        $a = row('SELECT * FROM quiz_attempts WHERE id = ?', [$id]);
        if ($a && $act === 'quiz_mark') {
            $sc = max(0, min(100, (int)($_POST['score'] ?? 0)));
            $pass = $sc >= (int)setting('pass_mark', '50');
            q("UPDATE quiz_attempts SET score = ?, passed = ?, status = 'graded', instructor_note = ? WHERE id = ?", [$sc, $pass ? 1 : 0, mb_substr(trim((string)($_POST['note'] ?? '')), 0, 2000) ?: null, $id]);
            $u = row('SELECT id, name, email, phone, role FROM users WHERE id = ?', [$a['user_id']]);
            if ($pass && $u) course_try_finish($u, enrollment((int)$a['user_id'], (int)$a['course_id']), (int)$a['course_id']);
            flash('Assessment marked: ' . $sc . '%.');
        }
        redirect('admin/submissions.php?view=quizzes');
    }
    redirect('admin/submissions.php');
}

$nav = 'submissions';
$view = ($_GET['view'] ?? '') === 'quizzes' ? 'quizzes' : 'labs';
$title = 'Marking & submissions';

/* ---------- One submission ---------- */
if (!empty($_GET['id'])) {
    $s = row('SELECT s.*, l.title AS lab, l.pass_score, l.course_id, u.name, u.email FROM lab_submissions s JOIN labs l ON l.id = s.lab_id JOIN users u ON u.id = s.user_id WHERE s.id = ?', [(int)$_GET['id']]);
    if (!$s) { flash('Submission not found.', 'danger'); redirect('admin/submissions.php'); }
    require __DIR__ . '/_top.php';
    $files = json_decode((string)$s['files'], true) ?: [];
?>
  <div class="toolbar"><a class="btn btn-ghost-dark" href="<?= url('admin/submissions.php?lab=' . (int)$s['lab_id']) ?>"><i class="bi bi-arrow-left"></i> Back</a></div>
  <div class="admin-grid">
    <section class="card">
      <h2><?= e($s['lab']) ?></h2>
      <p><strong><?= e($s['name']) ?></strong> <small class="muted"><?= e($s['email']) ?> · <?= e(date('j M Y, g:i A', strtotime($s['created_at']))) ?></small></p>
      <?php if ($s['answer_text']): ?><h3>Written answer / code</h3><pre class="bank" style="white-space:pre-wrap"><?= e($s['answer_text']) ?></pre><?php endif; ?>
      <?php if ($s['github_url']): ?><h3>GitHub</h3><p><a target="_blank" rel="noopener" href="<?= e($s['github_url']) ?>"><?= e($s['github_url']) ?></a></p><?php endif; ?>
      <?php if ($files): ?><h3>Files</h3><?php foreach ($files as $i => $f): ?><p><a href="<?= url('admin/submission-file.php?s=' . (int)$s['id'] . '&i=' . $i) ?>"><i class="bi bi-download"></i> <?= e($f['name']) ?></a> <small class="muted"><?= round($f['size'] / 1024) ?> KB</small></p><?php endforeach; endif; ?>
    </section>
    <section class="card">
      <h2>Marks</h2>
      <p>AI score: <?= $s['ai_score'] !== null ? '<span class="score-pill">' . (int)$s['ai_score'] . '%</span> <small class="muted">' . e($s['ai_model']) . '</small>' : '<span class="tag status-pending">not marked</span>' ?></p>
      <?php if ($s['ai_feedback']): ?><p><?= nl2br(e($s['ai_feedback'])) ?></p><?php endif; ?>
      <?php if ($s['ai_note']): ?><p class="small muted"><?= e($s['ai_note']) ?></p><?php endif; ?>
      <form method="post" class="inline"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$s['id'] ?>"><button class="btn btn-outline btn-sm" name="action" value="rerun" data-x><i class="bi bi-arrow-repeat"></i> Mark again with AI</button></form>
      <hr>
      <form method="post" class="form"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$s['id'] ?>">
        <label>Final score (%) — overrides the AI<input type="number" min="0" max="100" name="final_score" value="<?= e($s['final_score'] ?? '') ?>"></label>
        <label>Feedback to the learner<textarea name="instructor_feedback" rows="4"><?= e($s['instructor_feedback']) ?></textarea></label>
        <button class="btn btn-primary" name="action" value="mark">Save marks</button>
        <small class="help">Pass mark for this task: <?= (int)$s['pass_score'] ?>%.</small>
      </form>
    </section>
  </div>
<?php require __DIR__ . '/_bottom.php'; exit; }

require __DIR__ . '/_top.php';
?>
<div class="toolbar">
  <a class="btn <?= $view === 'labs' ? 'btn-primary' : 'btn-ghost-dark' ?>" href="?view=labs">Tasks &amp; labs</a>
  <a class="btn <?= $view === 'quizzes' ? 'btn-primary' : 'btn-ghost-dark' ?>" href="?view=quizzes">Module assessments</a>
  <?php if (!ai_ready()): ?><span class="notice"><i class="bi bi-exclamation-triangle"></i> AI marking is off. <a href="<?= url('admin/settings.php') ?>">Set it up</a></span><?php endif; ?>
</div>
<?php if ($view === 'labs'):
    $lab = (int)($_GET['lab'] ?? 0);
    $st = $_GET['status'] ?? '';
    $w = '1=1'; $p = [];
    if ($lab) { $w .= ' AND s.lab_id = ?'; $p[] = $lab; }
    if ($st === 'needs_review') $w .= " AND s.status = 'needs_review' AND s.final_score IS NULL";
    $list = rows("SELECT s.*, l.title AS lab, u.name FROM lab_submissions s JOIN labs l ON l.id = s.lab_id JOIN users u ON u.id = s.user_id WHERE $w ORDER BY s.id DESC LIMIT 300", $p); ?>
  <div class="toolbar"><a class="btn btn-ghost-dark btn-sm" href="?view=labs&status=needs_review">Waiting for marking</a><a class="btn btn-ghost-dark btn-sm" href="?view=labs">All</a></div>
  <div class="card"><?php if (!$list): ?><p class="muted">No submissions yet.</p><?php else: ?>
    <div class="table-wrap"><table class="table"><tr><th>Learner</th><th>Task / lab</th><th>When</th><th>Score</th><th></th></tr>
    <?php foreach ($list as $s): $sc = sub_score($s); ?>
      <tr><td><?= e($s['name']) ?></td><td><?= e($s['lab']) ?></td><td><small><?= e(date('j M, g:i A', strtotime($s['created_at']))) ?></small></td>
        <td><?= $sc !== null ? '<span class="score-pill">' . $sc . '%</span>' : '<span class="tag status-pending">Waiting</span>' ?></td>
        <td class="right"><a class="btn btn-xs btn-ghost-dark" href="?id=<?= (int)$s['id'] ?>">Open</a></td></tr>
    <?php endforeach; ?></table></div><?php endif; ?></div>
<?php else:
    $list = rows('SELECT a.*, u.name, c.title, m.title AS module FROM quiz_attempts a JOIN users u ON u.id = a.user_id JOIN courses c ON c.id = a.course_id LEFT JOIN modules m ON m.id = a.module_id ORDER BY a.id DESC LIMIT 200'); ?>
  <div class="card"><?php if (!$list): ?><p class="muted">No assessment attempts yet.</p><?php else: ?>
    <div class="table-wrap"><table class="table"><tr><th>Learner</th><th>Course · module</th><th>When</th><th>Score</th><th class="right">Mark</th></tr>
    <?php foreach ($list as $a): ?>
      <tr><td><?= e($a['name']) ?></td><td><?= e($a['title']) ?><?= $a['module'] ? ' <small class="muted">· ' . e($a['module']) . '</small>' : '' ?></td><td><small><?= e(date('j M, g:i A', strtotime($a['created_at']))) ?></small></td>
        <td><?= $a['score'] !== null ? '<span class="score-pill">' . (int)$a['score'] . '%</span>' : '<span class="tag status-pending">Waiting</span>' ?></td>
        <td class="right"><form method="post" class="inline"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$a['id'] ?>"><input type="hidden" name="action" value="quiz_mark">
          <input type="number" name="score" min="0" max="100" value="<?= e($a['score'] ?? '') ?>" style="width:5rem" required> <button class="btn btn-xs btn-primary">Set</button></form></td></tr>
    <?php endforeach; ?></table></div><?php endif; ?></div>
<?php endif;
require __DIR__ . '/_bottom.php';
