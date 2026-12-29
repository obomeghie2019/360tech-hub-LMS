<?php
require dirname(__DIR__) . '/includes/bootstrap.php';
$me = require_login();
$lab = row('SELECT * FROM labs WHERE id = ?', [(int)($_GET['id'] ?? $_POST['id'] ?? 0)]);
$staff = is_admin();
if (!$lab || (!$lab['is_published'] && !$staff)) { flash('That task was not found.', 'danger'); redirect('student/'); }
$cid = (int)$lab['course_id'];
$c = row('SELECT * FROM courses WHERE id = ?', [$cid]);
$enr = enrollment($me['id'], $cid);
if (!$staff && (!$enr || !in_array($enr['status'], ['active', 'completed'], true))) {
    flash('You need an active enrolment to open this task.', 'danger');
    redirect('course.php?slug=' . urlencode($c['slug']));
}
$mode = $lab['submit_mode'];
$errors = [];
$module = $lab['module_id'] ? row('SELECT * FROM modules WHERE id = ?', [$lab['module_id']]) : null;
if (!$staff) {
    // a lab belongs to a module, and the module must be unlocked
    $flow = course_flow((int)$me['id'], $cid, $enr['status'] === 'completed');
    [$ok, $why] = module_gate($flow, (int)$lab['module_id']);
    if (!$ok) { flash($why, 'info'); redirect(learn_path($cid)); }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && !$staff) {
    csrf_check();
    $today = (int)val('SELECT COUNT(*) FROM lab_submissions WHERE lab_id = ? AND user_id = ? AND created_at > (NOW() - INTERVAL 1 DAY)', [$lab['id'], $me['id']]);
    if ($today >= 10) $errors[] = 'You have reached 10 attempts for today. Please try again tomorrow.';
    $text = in_array($mode, ['any', 'text'], true) ? trim((string)($_POST['answer_text'] ?? '')) : '';
    $gh = in_array($mode, ['any', 'github'], true) ? trim((string)($_POST['github_url'] ?? '')) : '';
    if ($gh !== '' && !github_parse($gh)) $errors[] = 'Enter a GitHub repository link like https://github.com/yourname/your-repo.';
    $files = [];
    if (!$errors && in_array($mode, ['any', 'upload'], true)) [$files, $upErr] = lab_store_uploads((int)$me['id']) + [1 => []];
    if (!empty($upErr)) $errors = array_merge($errors, $upErr);
    if (!$errors && $text === '' && $gh === '' && !$files) $errors[] = 'Add your answer, a file or a GitHub link first.';
    if (!$errors) {
        q('INSERT INTO lab_submissions (lab_id, user_id, answer_text, github_url, files) VALUES (?,?,?,?,?)',
            [$lab['id'], $me['id'], mb_substr($text, 0, 30000) ?: null, $gh ?: null, $files ? json_encode($files, JSON_UNESCAPED_UNICODE) : null]);
        $sid = (int)db()->lastInsertId();
        $r = lab_grade_submission($sid);
        flash($r['ok'] ? 'Marked! You scored ' . $r['score'] . '%.' : 'Your work was received. It could not be marked automatically (' . $r['error'] . ') — your instructor will mark it.', $r['ok'] ? 'success' : 'info');
        $fin = course_try_finish($me, $enr, $cid);
        if ($fin['done'] && $enr['status'] !== 'completed') {
            flash('Congratulations! You have completed this course.');
            redirect('student/certificate.php?id=' . $enr['id']);
        }
        redirect('student/lab.php?id=' . $lab['id']);
    }
}

$res = lab_result($lab, (int)$me['id']);
$subs = rows('SELECT * FROM lab_submissions WHERE lab_id = ? AND user_id = ? ORDER BY id DESC', [$lab['id'], $me['id']]);
$tutor = $lab['explained_by'] ? row('SELECT id, name, headline, bio, photo FROM users WHERE id = ?', [$lab['explained_by']]) : null;
$title = $lab['title'];
require ROOT . '/includes/header.php';
?>
<section class="section"><div class="container narrow">
  <a class="crumb" href="<?= learn_url($cid, $module ? 'module=' . (int)$module['id'] : '') . ($module ? '#m' . (int)$module['id'] : '') ?>"><i class="bi bi-arrow-left"></i> <?= e($c['title']) ?><?= $module ? ' · ' . e($module['title']) : '' ?></a>
  <p><span class="tag"><?= $lab['kind'] === 'lab' ? 'Practical lab' : 'Task' ?></span>
    <?php if ($lab['is_required']): ?><span class="tag status-pending">Required to finish the module</span><?php else: ?><span class="tag">Optional</span><?php endif; ?>
    <?php if ($res['passed']): ?><span class="tag tag-on">Passed · best <?= (int)$res['best'] ?>%</span><?php elseif ($res['best'] !== null): ?><span class="tag">Best so far <?= (int)$res['best'] ?>% · pass mark <?= (int)$lab['pass_score'] ?>%</span><?php endif; ?></p>
  <h1><?= e($lab['title']) ?></h1>
  <div class="prose"><?= $lab['instructions'] /* trusted staff HTML */ ?></div>

  <?php if ($lab['explanation'] || $lab['explanation_video'] || $tutor): ?>
  <div class="panel tutor">
    <h3><i class="bi bi-person-video3"></i> Explained by your instructor</h3>
    <?php if ($tutor): ?><div class="tutor-card">
      <?php if ($tutor['photo']): ?><img src="<?= e(img_src($tutor['photo'])) ?>" alt="" width="56" height="56"><?php else: ?><span class="tutor-ph"><i class="bi bi-person"></i></span><?php endif; ?>
      <div><strong><?= e($tutor['name']) ?></strong><?= $tutor['headline'] ? '<br><small>' . e($tutor['headline']) . '</small>' : '' ?></div></div><?php endif; ?>
    <?php if ($emb = embed_url($lab['explanation_video'])): ?><div class="video"><iframe src="<?= e($emb) ?>" allowfullscreen loading="lazy" title="Instructor video"></iframe></div>
    <?php elseif ($lab['explanation_video']): ?><p><a class="btn btn-outline btn-sm" target="_blank" rel="noopener" href="<?= e($lab['explanation_video']) ?>"><i class="bi bi-play-btn"></i> Watch the explanation</a></p><?php endif; ?>
    <div class="prose"><?= $lab['explanation'] ?: '<p class="muted">Your instructor has not written the step-by-step explanation yet.</p>' ?></div>
  </div>
  <?php endif; ?>

  <?php if ($lab['kind'] === 'lab'): $vs = vscode_url($lab['starter_repo']); $emb = lab_embed_url($lab['starter_repo']); ?>
  <div class="panel lab-ws" id="labWs">
    <div class="lab-ws-bar">
      <div><h3><i class="bi bi-code-square"></i> Online lab</h3>
        <p class="small"><?= $lab['starter_repo'] ? 'Your starter project is loaded for you.' : 'You start with an empty web project.' ?> Write your code here in the page. Use <strong>Maximize</strong> for a full-screen editor, and <strong>Minimize</strong> to tuck it away without losing your work.</p></div>
      <div class="lab-ws-btns">
        <button type="button" class="btn btn-primary btn-sm" id="wsLaunch"><i class="bi bi-play-fill"></i> Launch lab</button>
        <button type="button" class="btn btn-outline btn-sm" id="wsMax" hidden><i class="bi bi-arrows-fullscreen"></i> Maximize</button>
        <button type="button" class="btn btn-outline btn-sm" id="wsMin" hidden><i class="bi bi-dash-lg"></i> Minimize</button>
        <button type="button" class="btn btn-outline btn-sm" id="wsSubmit" hidden><i class="bi bi-send"></i> Hand in</button>
      </div>
    </div>
    <div class="lab-ws-body" id="wsBody" hidden>
      <iframe id="wsFrame" title="Online lab editor" data-src="<?= e($emb) ?>" allow="clipboard-read; clipboard-write; fullscreen; cross-origin-isolated" referrerpolicy="strict-origin-when-cross-origin"></iframe>
    </div>
    <p class="small muted lab-ws-note">The in-page editor works best in Chrome, Edge or Firefox. If it does not load, <a href="<?= e($vs) ?>" target="_blank" rel="noopener">open VS Code for the Web in a new tab</a> instead. To keep your work, download your project from the editor or save it to GitHub, then upload it or paste the repository link below.</p>
  </div>
  <script>
  (function () {
    var ws = document.getElementById('labWs'), body = document.getElementById('wsBody'), fr = document.getElementById('wsFrame');
    var bL = document.getElementById('wsLaunch'), bMax = document.getElementById('wsMax'), bMin = document.getElementById('wsMin'), bS = document.getElementById('wsSubmit');
    function state(s) { // closed | normal | max | min
      ws.dataset.state = s;
      body.hidden = (s === 'closed' || s === 'min');
      bL.hidden = s !== 'closed';
      bMax.hidden = (s === 'closed' || s === 'max');
      bMin.hidden = (s === 'closed' || s === 'min');
      bS.hidden = (s !== 'max');
      document.body.classList.toggle('ws-lock', s === 'max');
      if (s === 'min') { bMax.hidden = false; bMax.innerHTML = '<i class="bi bi-window"></i> Restore'; } else { bMax.innerHTML = '<i class="bi bi-arrows-fullscreen"></i> Maximize'; }
    }
    bL.onclick = function () { if (!fr.src) fr.src = fr.dataset.src; state('normal'); };
    bMax.onclick = function () { state(ws.dataset.state === 'min' ? 'normal' : 'max'); };
    bMin.onclick = function () { state(ws.dataset.state === 'max' ? 'normal' : 'min'); };
    bS.onclick = function () { state('normal'); var f = document.querySelector('form.panel'); if (f) f.scrollIntoView({behavior: 'smooth'}); };
    document.addEventListener('keydown', function (e) { if (e.key === 'Escape' && ws.dataset.state === 'max') state('normal'); });
    state('closed');
  })();
  </script>
  <?php endif; ?>

  <h2>Hand in your work</h2>
  <?php foreach ($errors as $er): ?><div class="alert alert-danger"><?= e($er) ?></div><?php endforeach; ?>
  <?php if ($staff): ?><p class="muted">Preview mode (staff). Learners see the submission form here.</p>
  <?php else: ?>
  <form method="post" enctype="multipart/form-data" class="form panel" data-loading="Marking your work… this can take up to a minute.">
    <?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$lab['id'] ?>">
    <?php if (in_array($mode, ['any', 'text'], true)): ?><label>Your answer or pasted code<textarea name="answer_text" rows="8" maxlength="30000" placeholder="Paste your code or write your answer here"><?= e($_POST['answer_text'] ?? '') ?></textarea></label><?php endif; ?>
    <?php if (in_array($mode, ['any', 'upload'], true)): ?><label>Upload files (code, text or a .zip of your project — up to <?= LAB_MAX_FILES ?> files, 5 MB each)<input type="file" name="files[]" multiple></label><?php endif; ?>
    <?php if (in_array($mode, ['any', 'github'], true)): ?><label>GitHub repository link (must be public)<input type="url" name="github_url" placeholder="https://github.com/yourname/your-project" value="<?= e($_POST['github_url'] ?? '') ?>"></label><?php endif; ?>
    <p class="small muted">Working on your own computer offline? Upload your files or push them to GitHub and paste the link. The AI marker reads the code you send, so it must be readable text (not screenshots).</p>
    <button class="btn btn-primary"><i class="bi bi-send"></i> Submit for marking</button>
  </form>
  <?php endif; ?>

  <?php if ($subs): ?><h2>Your attempts</h2>
    <?php foreach ($subs as $s): $sc = sub_score($s); ?>
      <div class="panel">
        <p><strong><?= e(date('j M Y, g:i A', strtotime($s['created_at']))) ?></strong> ·
          <?php if ($sc !== null): ?><span class="tag <?= $sc >= (int)$lab['pass_score'] ? 'tag-on' : 'tag-off' ?>"><?= $sc ?>%</span><?php else: ?><span class="tag status-pending">Waiting for marking</span><?php endif; ?>
          <?php if ($s['final_score'] !== null && $s['ai_score'] !== null && $s['final_score'] != $s['ai_score']): ?><small class="muted">(adjusted by instructor)</small><?php endif; ?></p>
        <?php if ($s['instructor_feedback']): ?><p><strong>Instructor:</strong> <?= nl2br(e($s['instructor_feedback'])) ?></p><?php endif; ?>
        <?php if ($s['ai_feedback']): ?><p><strong>Feedback:</strong> <?= nl2br(e($s['ai_feedback'])) ?></p><?php endif; ?>
        <?php if ($s['ai_note'] && $sc === null): ?><p class="small muted"><?= e($s['ai_note']) ?></p><?php endif; ?>
      </div>
    <?php endforeach; endif; ?>
</div></section>
<?php require ROOT . '/includes/footer.php'; ?>
