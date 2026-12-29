<?php
require dirname(__DIR__) . '/includes/bootstrap.php';
$me = require_admin();
$statuses = ['pending', 'active', 'completed', 'rejected'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $id = (int)($_POST['id'] ?? 0);
    $act = $_POST['action'] ?? '';
    if ($act === 'enrol') {
        $uid = (int)val('SELECT id FROM users WHERE email = ?', [strtolower(trim($_POST['email'] ?? ''))]);
        $cid = (int)($_POST['course_id'] ?? 0);
        if (!$uid) flash('No user with that email. Ask them to register first.', 'danger');
        elseif (!val('SELECT id FROM courses WHERE id = ?', [$cid])) flash('Choose a course.', 'danger');
        else {
            q("INSERT INTO enrollments (user_id, course_id, status, payment_ref) VALUES (?,?, 'active', ?) ON DUPLICATE KEY UPDATE status = IF(status = 'completed', 'completed', 'active')", [$uid, $cid, mb_substr(trim($_POST['payment_ref'] ?? 'Manual'), 0, 120)]);
            flash('Student enrolled.');
        }
    } elseif ($act === 'delete') {
        q('DELETE FROM enrollments WHERE id = ?', [$id]);
        flash('Enrolment removed.');
    } elseif ($act === 'completed' && ($u = row('SELECT u.*, e.course_id AS cid FROM users u JOIN enrollments e ON e.user_id = u.id WHERE e.id = ?', [$id])) && ($why = certificate_block_reason($u, (int)$u['cid']))) {
        flash($why, 'danger');
    } elseif (in_array($act, $statuses, true)) {
        q("UPDATE enrollments SET status = ?, completed_at = IF(? = 'completed', COALESCE(completed_at, NOW()), completed_at) WHERE id = ?", [$act, $act, $id]);
        flash('Enrolment marked as ' . $act . '.');
    }
    $ref = $_SERVER['HTTP_REFERER'] ?? '';
    if ($ref && parse_url($ref, PHP_URL_HOST) === explode(':', $_SERVER['HTTP_HOST'] ?? '')[0]) { header('Location: ' . $ref); exit; }
    redirect('admin/enrollments.php');
}

$status = in_array($_GET['status'] ?? '', $statuses, true) ? $_GET['status'] : '';
$cid = (int)($_GET['course'] ?? 0);
$s = trim($_GET['q'] ?? '');
$where = '1=1';
$params = [];
if ($status) { $where .= ' AND e.status = ?'; $params[] = $status; }
if ($cid) { $where .= ' AND e.course_id = ?'; $params[] = $cid; }
if ($s !== '') { $where .= ' AND (u.name LIKE ? OR u.email LIKE ? OR e.payment_ref LIKE ?)'; array_push($params, "%$s%", "%$s%", "%$s%"); }
$list = rows("SELECT e.*, u.name, u.email, u.phone, c.title, c.price FROM enrollments e JOIN users u ON u.id = e.user_id JOIN courses c ON c.id = e.course_id WHERE $where ORDER BY FIELD(e.status,'pending','active','completed','rejected'), e.enrolled_at DESC LIMIT 500", $params);
$courses = rows('SELECT id, title FROM courses ORDER BY title');

if (isset($_GET['export'])) {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="enrolments-' . date('Ymd') . '.csv"');
    $out = fopen('php://output', 'w');
    fputcsv($out, ['Student', 'Email', 'Phone', 'Course', 'Price', 'Status', 'Payment ref', 'Progress %', 'Quiz %', 'Enrolled', 'Completed']);
    foreach ($list as $r) fputcsv($out, [$r['name'], $r['email'], $r['phone'], $r['title'], $r['price'], $r['status'], $r['payment_ref'], course_progress($r['user_id'], $r['course_id']), $r['quiz_score'], $r['enrolled_at'], $r['completed_at']]);
    exit;
}

$title = 'Enrolments';
$nav = 'enrollments';
require __DIR__ . '/_top.php';
?>
<div class="toolbar">
  <form method="get" class="search-inline wide">
    <input name="q" value="<?= e($s) ?>" placeholder="Search student, email or payment ref…">
    <select name="status" onchange="this.form.submit()"><option value="">All statuses</option><?php foreach ($statuses as $st): ?><option value="<?= $st ?>" <?= $status === $st ? 'selected' : '' ?>><?= ucfirst($st) ?></option><?php endforeach; ?></select>
    <select name="course" onchange="this.form.submit()"><option value="0">All courses</option><?php foreach ($courses as $c): ?><option value="<?= (int)$c['id'] ?>" <?= $cid == $c['id'] ? 'selected' : '' ?>><?= e($c['title']) ?></option><?php endforeach; ?></select>
  </form>
  <a class="btn btn-outline" href="?<?= e(http_build_query(array_merge($_GET, ['export' => 1]))) ?>"><i class="bi bi-download"></i> CSV</a>
  <button class="btn btn-primary" onclick="document.getElementById('enrolForm').toggleAttribute('hidden')"><i class="bi bi-person-plus"></i> Enrol a student</button>
</div>

<form id="enrolForm" method="post" class="card form inline-form" hidden>
  <?= csrf_field() ?><input type="hidden" name="action" value="enrol">
  <label>Student email<input type="email" name="email" required></label>
  <label>Course<select name="course_id" required><?php foreach ($courses as $c): ?><option value="<?= (int)$c['id'] ?>"><?= e($c['title']) ?></option><?php endforeach; ?></select></label>
  <label>Payment note<input name="payment_ref" placeholder="e.g. Cash / Scholarship"></label>
  <button class="btn btn-primary">Enrol &amp; activate</button>
</form>

<div class="card">
  <?php if (!$list): ?><p class="muted">No enrolments found.</p><?php else: ?>
  <div class="table-wrap"><table class="table">
    <tr><th>Student</th><th>Course</th><th>Payment</th><th>Progress</th><th>Status</th><th class="right">Actions</th></tr>
    <?php foreach ($list as $r): $pct = course_progress($r['user_id'], $r['course_id']); ?>
      <tr>
        <td><strong><?= e($r['name']) ?></strong><br><small><?= e($r['email']) ?><?= $r['phone'] ? ' · ' . e($r['phone']) : '' ?></small></td>
        <td><?= e($r['title']) ?><br><small><?= e(money($r['price'])) ?> · <?= e(date('j M Y', strtotime($r['enrolled_at']))) ?></small></td>
        <td><?= e($r['payment_ref'] ?: '—') ?></td>
        <td><div class="progress sm"><span style="width:<?= $pct ?>%"></span></div><small><?= $pct ?>%<?= $r['quiz_score'] !== null ? ' · quiz ' . (int)$r['quiz_score'] . '%' : '' ?></small></td>
        <td><span class="tag status-<?= e($r['status']) ?>"><?= ucfirst(e($r['status'])) ?></span></td>
        <td class="right nowrap">
          <form method="post" class="inline"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
            <?php if ($r['status'] === 'pending'): ?>
              <button class="btn btn-xs btn-primary" name="action" value="active">Approve</button>
              <button class="btn btn-xs btn-ghost-dark" name="action" value="rejected">Reject</button>
            <?php elseif ($r['status'] === 'active'): ?>
              <button class="btn btn-xs btn-ghost-dark" name="action" value="completed" title="Mark completed and issue certificate">Complete</button>
            <?php elseif ($r['status'] === 'rejected'): ?>
              <button class="btn btn-xs btn-ghost-dark" name="action" value="active">Activate</button>
            <?php else: ?>
              <a class="btn btn-xs btn-ghost-dark" target="_blank" href="<?= url('student/certificate.php?id=' . $r['id']) ?>"><i class="bi bi-award"></i></a>
            <?php endif; ?>
            <button class="btn btn-xs btn-danger" name="action" value="delete" onclick="return confirm('Remove this enrolment and its progress?')"><i class="bi bi-trash"></i></button>
          </form>
        </td>
      </tr>
    <?php endforeach; ?>
  </table></div>
  <?php endif; ?>
</div>
<?php require __DIR__ . '/_bottom.php'; ?>
