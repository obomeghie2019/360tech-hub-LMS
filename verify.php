<?php
require __DIR__ . '/includes/bootstrap.php';
$code = strtoupper(trim($_GET['code'] ?? ''));
$result = null;
if ($code !== '' && preg_match('/^TH(\d+)-[A-F0-9]{8}$/', $code, $m)) {
    $enr = row("SELECT e.*, u.name, c.title FROM enrollments e JOIN users u ON u.id = e.user_id JOIN courses c ON c.id = e.course_id WHERE e.id = ? AND e.status = 'completed'", [(int)$m[1]]);
    if ($enr && hash_equals(cert_code($enr), $code)) $result = $enr;
}
$title = 'Verify certificate';
require __DIR__ . '/includes/header.php';
?>
<section class="section"><div class="auth-card">
  <h1 class="auth-title">Verify a certificate</h1>
  <form method="get" class="form">
    <label>Certificate code<input name="code" value="<?= e($code) ?>" placeholder="e.g. TH12-AB12CD34" required></label>
    <button class="btn btn-primary btn-block">Verify</button>
  </form>
  <?php if ($code !== ''): ?>
    <?php if ($result): ?>
      <div class="alert alert-success"><strong>Valid certificate.</strong><br><?= e($result['name']) ?> completed <strong><?= e($result['title']) ?></strong> on <?= e(date('j F Y', strtotime($result['completed_at']))) ?><?= $result['quiz_score'] !== null ? ' with a score of ' . (int)$result['quiz_score'] . '%' : '' ?>.</div>
    <?php else: ?>
      <div class="alert alert-danger">No certificate matches this code.</div>
    <?php endif; ?>
  <?php endif; ?>
</div></section>
<?php require __DIR__ . '/includes/footer.php'; ?>
