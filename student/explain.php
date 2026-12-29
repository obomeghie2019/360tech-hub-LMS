<?php
/* Instructor profile → explain each task and practical lab to learners */
require dirname(__DIR__) . '/includes/bootstrap.php';
$me = require_admin();
$id = (int)($_GET['lab'] ?? $_POST['lab'] ?? 0);
$lab = $id ? row('SELECT l.*, c.title AS course FROM labs l JOIN courses c ON c.id = l.course_id WHERE l.id = ?', [$id]) : null;

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $lab) {
    csrf_check();
    $video = trim((string)($_POST['explanation_video'] ?? ''));
    if ($video !== '' && !preg_match('#^https?://#i', $video)) {
        flash('The video link must start with http:// or https://', 'danger');
    } else {
        q('UPDATE labs SET explanation = ?, explanation_video = ?, explained_by = ?, explained_at = NOW() WHERE id = ?',
            [trim((string)($_POST['explanation'] ?? '')) ?: null, $video ?: null, $me['id'], $id]);
        flash('Explanation saved. Learners can see it on the task page now.');
        redirect('student/explain.php');
    }
}
$title = $lab ? 'Explain: ' . $lab['title'] : 'Explain tasks and labs';
require ROOT . '/includes/header.php';
?>
<section class="section"><div class="container narrow">
  <a class="crumb" href="<?= url($lab ? 'student/explain.php' : 'student/profile.php') ?>"><i class="bi bi-arrow-left"></i> <?= $lab ? 'All tasks and labs' : 'My profile' ?></a>
<?php if ($lab): ?>
  <h1><?= e($lab['title']) ?></h1>
  <p class="muted"><?= e($lab['course']) ?> · <?= $lab['kind'] === 'lab' ? 'Practical lab' : 'Task' ?></p>
  <details class="panel"><summary><strong>What learners are asked to do</strong></summary><div class="prose"><?= $lab['instructions'] ?></div></details>
  <form method="post" class="form panel">
    <?= csrf_field() ?><input type="hidden" name="lab" value="<?= (int)$lab['id'] ?>">
    <label>Your explanation — say clearly what to do, step by step, what the finished work should look like, and common mistakes
      <textarea name="explanation" class="rich" rows="12"><?= e($lab['explanation']) ?></textarea></label>
    <label>Video explanation (optional YouTube or Vimeo link)<input type="url" name="explanation_video" value="<?= e($lab['explanation_video']) ?>" placeholder="https://youtu.be/…"></label>
    <p class="small muted">Learners will see this with your name and photo from your profile.</p>
    <button class="btn btn-primary"><i class="bi bi-check2"></i> Save explanation</button>
  </form>
  <script src="<?= asset('assets/vendor/quill/quill.js') ?>"></script>
<?php else:
  $all = rows('SELECT l.id, l.title, l.kind, l.explained_at, l.explained_by, c.title AS course, m.title AS module, u.name AS tutor FROM labs l JOIN courses c ON c.id = l.course_id LEFT JOIN modules m ON m.id = l.module_id LEFT JOIN users u ON u.id = l.explained_by ORDER BY c.title, m.sort_order, l.sort_order, l.id'); ?>
  <h1>Explain tasks and labs</h1>
  <p class="muted">Every task and practical lab should have a clear explanation from you. Pick one to write or update it.</p>
  <?php if (!$all): ?><div class="panel empty"><p>No tasks or labs yet. Add them under Courses → Modules → Tasks &amp; labs.</p></div><?php endif; ?>
  <?php $cur = null; foreach ($all as $l): if ($cur !== $l['course']) { if ($cur !== null) echo '</div>'; $cur = $l['course']; echo '<h3>' . e($cur) . '</h3><div class="panel">'; } ?>
    <div class="bar-row" style="grid-template-columns:1fr auto auto;gap:1rem;align-items:center;padding:.4rem 0">
      <span><?= $l['kind'] === 'lab' ? '<i class="bi bi-terminal"></i>' : '<i class="bi bi-pencil-square"></i>' ?> <?= e($l['title']) ?><?= $l['module'] ? ' <small class="muted">· ' . e($l['module']) . '</small>' : '' ?></span>
      <?= $l['explained_at'] ? '<small class="muted">by ' . e($l['tutor'] ?: '—') . ', ' . e(date('j M Y', strtotime($l['explained_at']))) . '</small>' : '<span class="tag status-pending">Not explained</span>' ?>
      <a class="btn btn-xs btn-ghost-dark" href="<?= url('student/explain.php?lab=' . (int)$l['id']) ?>"><i class="bi bi-pencil"></i> <?= $l['explained_at'] ? 'Edit' : 'Explain' ?></a>
    </div>
  <?php endforeach; if ($cur !== null) echo '</div>'; ?>
<?php endif; ?>
</div></section>
<?php require ROOT . '/includes/footer.php'; ?>
