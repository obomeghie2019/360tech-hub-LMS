<?php
require dirname(__DIR__) . '/includes/bootstrap.php';
$me = require_admin();
$title = 'Dashboard';
$nav = 'dashboard';
$stats = [
    ['New registrations', val("SELECT COUNT(*) FROM learner_registrations WHERE status = 'pending'"), 'bi-person-vcard', 'learners.php?status=pending'],
    ['Active learners', val("SELECT COUNT(*) FROM learner_registrations WHERE status = 'approved'"), 'bi-person-badge', 'learners.php?status=approved'],
    ['Present today', val('SELECT COUNT(*) FROM attendance WHERE att_date = ?', [date('Y-m-d')]), 'bi-fingerprint', 'attendance.php'],
    ['Students', val("SELECT COUNT(*) FROM users WHERE role = 'student'"), 'bi-people', 'users.php'],
    ['Courses', val('SELECT COUNT(*) FROM courses'), 'bi-journal-code', 'crud.php?t=courses'],
    ['Active enrolments', val("SELECT COUNT(*) FROM enrollments WHERE status = 'active'"), 'bi-person-check', 'enrollments.php?status=active'],
    ['Certificates issued', val("SELECT COUNT(*) FROM enrollments WHERE status = 'completed'"), 'bi-award', 'enrollments.php?status=completed'],
    ['Pending payments', val("SELECT COUNT(*) FROM enrollments WHERE status = 'pending'"), 'bi-hourglass-split', 'enrollments.php?status=pending'],
    ['New inquiries', val("SELECT COUNT(*) FROM inquiries WHERE status = 'new'"), 'bi-inbox', 'inquiries.php'],
];
$revenue = val("SELECT COALESCE(SUM(c.price),0) FROM enrollments e JOIN courses c ON c.id = e.course_id WHERE e.status IN ('active','completed')");
$pending = rows("SELECT e.id, e.payment_ref, e.enrolled_at, u.name, c.title, c.price FROM enrollments e JOIN users u ON u.id = e.user_id JOIN courses c ON c.id = e.course_id WHERE e.status = 'pending' ORDER BY e.enrolled_at DESC LIMIT 6");
$inq = $me['role'] === 'admin' ? rows('SELECT i.*, s.title AS service FROM inquiries i LEFT JOIN services s ON s.id = i.service_id ORDER BY i.created_at DESC LIMIT 6') : [];
$byService = $me['role'] === 'admin' ? rows("SELECT COALESCE(s.title, 'General') AS label, COUNT(*) AS n FROM inquiries i LEFT JOIN services s ON s.id = i.service_id GROUP BY label ORDER BY n DESC LIMIT 9") : [];
$popular = rows('SELECT c.title, COUNT(e.id) AS n FROM courses c LEFT JOIN enrollments e ON e.course_id = c.id GROUP BY c.id ORDER BY n DESC, c.title LIMIT 6');
require __DIR__ . '/_top.php';
?>
<div class="stat-grid">
  <?php foreach ($stats as [$label, $n, $icon, $href]): ?>
    <a class="stat" href="<?= url('admin/' . $href) ?>"><i class="bi <?= $icon ?>"></i><strong><?= number_format((int)$n) ?></strong><span><?= $label ?></span></a>
  <?php endforeach; ?>
  <div class="stat accent"><i class="bi bi-cash-stack"></i><strong><?= e(setting('currency', '₦') . number_format((float)$revenue)) ?></strong><span>Confirmed course revenue</span></div>
</div>

<div class="admin-grid">
  <section class="card">
    <div class="card-head"><h2>Pending payment confirmations</h2><a href="<?= url('admin/enrollments.php?status=pending') ?>">View all</a></div>
    <?php if (!$pending): ?><p class="muted">Nothing waiting. 🎉</p><?php else: ?>
    <table class="table">
      <tr><th>Student</th><th>Course</th><th>Ref</th><th></th></tr>
      <?php foreach ($pending as $p): ?>
        <tr><td><?= e($p['name']) ?></td><td><?= e($p['title']) ?><br><small><?= e(money($p['price'])) ?></small></td><td><?= e($p['payment_ref'] ?: '—') ?></td>
          <td><form method="post" action="<?= url('admin/enrollments.php') ?>"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$p['id'] ?>"><button name="action" value="active" class="btn btn-primary btn-xs">Approve</button></form></td></tr>
      <?php endforeach; ?>
    </table>
    <?php endif; ?>
  </section>

  <section class="card">
    <div class="card-head"><h2>Most popular courses</h2></div>
    <?php $max = max(1, ...array_map(fn($r) => (int)$r['n'], $popular ?: [['n' => 1]])); ?>
    <?php foreach ($popular as $p): ?>
      <div class="bar-row"><span><?= e($p['title']) ?></span><div class="bar"><i style="width:<?= round($p['n'] / $max * 100) ?>%"></i></div><b><?= (int)$p['n'] ?></b></div>
    <?php endforeach; ?>
  </section>

  <?php if ($me['role'] === 'admin'): ?>
  <section class="card">
    <div class="card-head"><h2>Latest inquiries</h2><a href="<?= url('admin/inquiries.php') ?>">Open inbox</a></div>
    <?php if (!$inq): ?><p class="muted">No inquiries yet.</p><?php endif; ?>
    <?php foreach ($inq as $i): ?>
      <a class="inq-row" href="<?= url('admin/inquiries.php?id=' . $i['id']) ?>">
        <span class="dot status-<?= e($i['status']) ?>"></span>
        <div><strong><?= e($i['name']) ?></strong> · <small><?= e($i['service'] ?: 'General') ?></small><p><?= e(excerpt($i['message'], 90)) ?></p></div>
        <small><?= e(date('j M', strtotime($i['created_at']))) ?></small>
      </a>
    <?php endforeach; ?>
  </section>

  <section class="card">
    <div class="card-head"><h2>Inquiries by service</h2></div>
    <?php $max = max(1, ...array_map(fn($r) => (int)$r['n'], $byService ?: [['n' => 1]])); ?>
    <?php if (!$byService): ?><p class="muted">No data yet.</p><?php endif; ?>
    <?php foreach ($byService as $p): ?>
      <div class="bar-row"><span><?= e($p['label']) ?></span><div class="bar"><i style="width:<?= round($p['n'] / $max * 100) ?>%"></i></div><b><?= (int)$p['n'] ?></b></div>
    <?php endforeach; ?>
  </section>
  <?php endif; ?>
</div>
<?php require __DIR__ . '/_bottom.php'; ?>
