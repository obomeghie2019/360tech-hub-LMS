<?php
/* Certificate setup: which learners may download a certificate when they complete a course. Administrators and instructors. */
require dirname(__DIR__) . '/includes/bootstrap.php';
$me = require_admin();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $mode = in_array($_POST['mode'] ?? '', ['off', 'all', 'course'], true) ? $_POST['mode'] : 'course';
    q("INSERT INTO settings (k, v) VALUES ('offline_cert_mode', ?) ON DUPLICATE KEY UPDATE v = VALUES(v)", [$mode]);
    $on = array_map('intval', (array)($_POST['course'] ?? []));
    foreach (rows('SELECT id FROM courses') as $c) {
        q('UPDATE courses SET offline_certificate = ? WHERE id = ?', [in_array((int)$c['id'], $on, true) ? 1 : 0, $c['id']]);
    }
    flash('Certificate setup saved.');
    redirect('admin/certificates.php');
}

$title = 'Certificate setup';
$nav = 'certs';
require __DIR__ . '/_top.php';
$mode = setting('offline_cert_mode', 'course');
$courses = rows('SELECT id, title, offline_certificate, is_published FROM courses ORDER BY sort_order, id');
?>
<form method="post" class="admin-form">
  <?= csrf_field() ?>
  <section class="card admin-form">
    <h2>Certificates for offline learners</h2>
    <p class="muted small">Learners who train <strong>Online</strong> always get a downloadable certificate when they complete a course. Here you decide whether learners in <strong>physical classes</strong> (morning, afternoon, weekend) can download one too. They complete a course in the same way: by finishing every module on the learning portal, or when you mark their enrolment as completed under <a href="<?= url('admin/enrollments.php') ?>">Enrolments</a>.</p>
    <div class="field">
      <label class="check"><input type="radio" name="mode" value="off" <?= $mode === 'off' ? 'checked' : '' ?>> No. Only Online learners get certificates.</label>
      <label class="check"><input type="radio" name="mode" value="course" <?= $mode === 'course' ? 'checked' : '' ?>> Choose per course (tick the courses below).</label>
      <label class="check"><input type="radio" name="mode" value="all" <?= $mode === 'all' ? 'checked' : '' ?>> Yes. All learners, in every course.</label>
    </div>
  </section>
  <section class="card admin-form" id="perCourse">
    <h2>Courses that give offline learners a certificate</h2>
    <?php if (!$courses): ?><p class="muted">No courses yet.</p><?php endif; ?>
    <?php foreach ($courses as $c): ?>
      <div class="field"><label class="check"><input type="checkbox" name="course[]" value="<?= (int)$c['id'] ?>" <?= $c['offline_certificate'] ? 'checked' : '' ?>> <?= e($c['title']) ?><?= $c['is_published'] ? '' : ' <small class="muted">(not published)</small>' ?></label></div>
    <?php endforeach; ?>
    <small class="help">Used when “Choose per course” is selected. You can also tick this inside each course (Courses → edit).</small>
  </section>
  <div class="form-actions sticky"><button class="btn btn-primary"><i class="bi bi-check2"></i> Save</button></div>
</form>
<script>
(function () {
  var box = document.getElementById('perCourse'), r = document.querySelectorAll('input[name=mode]');
  function show() { box.style.opacity = document.querySelector('input[name=mode]:checked').value === 'course' ? 1 : .5; }
  r.forEach(function (x) { x.addEventListener('change', show); }); show();
})();
</script>
<?php require __DIR__ . '/_bottom.php'; ?>
