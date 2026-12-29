<?php
require dirname(__DIR__) . '/includes/bootstrap.php';
$me = require_login();
$enr = row("SELECT e.*, u.name, u.email, u.phone, u.role, c.title, c.duration FROM enrollments e JOIN users u ON u.id = e.user_id JOIN courses c ON c.id = e.course_id WHERE e.id = ? AND e.status = 'completed'", [(int)($_GET['id'] ?? 0)]);
if (!$enr || ($enr['user_id'] != $me['id'] && !is_admin())) {
    flash('Certificate not available.', 'danger');
    redirect('student/');
}
if ($why = certificate_block_reason($enr, (int)$enr['course_id'])) {
    flash($why, 'danger');
    redirect(is_admin() ? 'admin/enrollments.php' : 'student/');
}
$code = cert_code($enr);
$verify = (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off' ? 'https' : 'http') . '://' . ($_SERVER['HTTP_HOST'] ?? 'localhost') . url('verify.php?code=' . $code);
?><!doctype html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Certificate — <?= e($enr['name']) ?></title>
<link href="https://fonts.googleapis.com/css2?family=Sora:wght@600;800&family=DM+Sans:wght@400;500&display=swap" rel="stylesheet">
<link rel="stylesheet" href="<?= asset('assets/css/style.css') ?>">
</head><body class="cert-body">
<?= preloader() ?>
<div class="cert-actions"><a class="btn btn-outline" href="<?= url('student/') ?>">← Back</a> <button class="btn btn-primary" onclick="window.print()">Print / Save as PDF</button></div>
<div class="cert">
  <div class="cert-inner">
    <img src="<?= e(logo_url()) ?>" alt="<?= e(setting('site_name')) ?>" height="70" style="height:70px;width:auto">
    <p class="cert-org"><?= e(setting('site_name')) ?> · <?= e(setting('company_name')) ?></p>
    <h1>Certificate of Completion</h1>
    <p>This certifies that</p>
    <h2><?= e($enr['name']) ?></h2>
    <p>has successfully completed the course</p>
    <h3><?= e($enr['title']) ?></h3>
    <p class="small"><?= $enr['duration'] ? e($enr['duration']) . ' · ' : '' ?>Completed <?= e(date('j F Y', strtotime($enr['completed_at']))) ?><?= $enr['quiz_score'] !== null ? ' · Score ' . (int)$enr['quiz_score'] . '%' : '' ?></p>
    <div class="cert-foot">
      <div><span class="sig"></span>Director</div>
      <div class="code">Certificate ID<br><strong><?= e($code) ?></strong><br><small>Verify at <?= e($verify) ?></small></div>
    </div>
  </div>
</div>
</body></html>
