<?php
require dirname(__DIR__) . '/includes/bootstrap.php';
$me = require_super_admin();
$roles = ['student', 'instructor', 'admin'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $id = (int)($_POST['id'] ?? 0);
    $act = $_POST['action'] ?? '';
    if ($act === 'create') {
        $email = strtolower(trim($_POST['email'] ?? ''));
        $role = in_array($_POST['role'] ?? '', $roles, true) ? $_POST['role'] : 'student';
        if (!filter_var($email, FILTER_VALIDATE_EMAIL) || trim($_POST['name'] ?? '') === '' || strlen($_POST['password'] ?? '') < 8) flash('Enter a name, valid email and a password of at least 8 characters.', 'danger');
        elseif (val('SELECT id FROM users WHERE email = ?', [$email])) flash('That email is already registered.', 'danger');
        else { q('INSERT INTO users (name, email, phone, password, role, email_verified_at) VALUES (?,?,?,?,?,NOW())', [trim($_POST['name']), $email, trim($_POST['phone'] ?? ''), password_hash($_POST['password'], PASSWORD_DEFAULT), $role]); flash('User created.'); }
    } elseif ($id === (int)$me['id']) {
        flash('You cannot change or delete your own account here.', 'danger');
    } elseif ($act === 'role' && in_array($_POST['role'] ?? '', $roles, true)) {
        q('UPDATE users SET role = ? WHERE id = ?', [$_POST['role'], $id]);
        flash('Role updated.');
    } elseif ($act === 'reset' && strlen($_POST['password'] ?? '') >= 8) {
        q('UPDATE users SET password = ? WHERE id = ?', [password_hash($_POST['password'], PASSWORD_DEFAULT), $id]);
        flash('Password reset. Share the new password with the user securely.');
    } elseif ($act === 'verify') {
        q('UPDATE users SET email_verified_at = COALESCE(email_verified_at, NOW()), verify_hash = NULL WHERE id = ?', [$id]);
        flash('Email marked as verified. The user can log in now.');
    } elseif ($act === 'resend') {
        $ru = row('SELECT * FROM users WHERE id = ?', [$id]);
        if ($ru && !$ru['email_verified_at'] && verification_can_send($ru)) {
            [$ok, $err] = send_verification_email($id);
            flash($ok ? 'Confirmation email sent.' : 'Could not send: ' . $err, $ok ? 'success' : 'danger');
        } else {
            flash('Wait a minute before sending another email.', 'info');
        }
    } elseif ($act === 'delete') {
        q('DELETE FROM users WHERE id = ?', [$id]);
        flash('User deleted.');
    } else {
        flash('Nothing changed. New passwords need at least 8 characters.', 'danger');
    }
    redirect('admin/users.php' . (!empty($_GET['role']) ? '?role=' . urlencode($_GET['role']) : ''));
}

$role = in_array($_GET['role'] ?? '', $roles, true) ? $_GET['role'] : '';
$s = trim($_GET['q'] ?? '');
$where = '1=1';
$params = [];
if ($role) { $where .= ' AND role = ?'; $params[] = $role; }
if ($s !== '') { $where .= ' AND (name LIKE ? OR email LIKE ? OR phone LIKE ?)'; array_push($params, "%$s%", "%$s%", "%$s%"); }
$users = rows("SELECT u.*, (SELECT COUNT(*) FROM enrollments e WHERE e.user_id = u.id) AS courses FROM users u WHERE $where ORDER BY u.created_at DESC LIMIT 500", $params);

$title = 'Users';
$nav = 'users';
require __DIR__ . '/_top.php';
?>
<div class="toolbar">
  <form method="get" class="search-inline wide">
    <input name="q" value="<?= e($s) ?>" placeholder="Search name, email or phone…">
    <select name="role" onchange="this.form.submit()"><option value="">All roles</option><?php foreach ($roles as $r): ?><option <?= $role === $r ? 'selected' : '' ?> value="<?= $r ?>"><?= ucfirst($r) ?>s</option><?php endforeach; ?></select>
  </form>
  <button class="btn btn-primary" onclick="document.getElementById('userForm').toggleAttribute('hidden')"><i class="bi bi-person-plus"></i> Add user</button>
</div>
<form id="userForm" method="post" class="card form inline-form" hidden>
  <?= csrf_field() ?><input type="hidden" name="action" value="create">
  <label>Name<input name="name" required></label>
  <label>Email<input name="email" type="email" required></label>
  <label>Phone<input name="phone"></label>
  <label>Role<select name="role"><?php foreach ($roles as $r): ?><option value="<?= $r ?>"><?= ucfirst($r) ?></option><?php endforeach; ?></select></label>
  <label>Password<input name="password" type="text" minlength="8" required></label>
  <button class="btn btn-primary">Create</button>
</form>
<div class="card"><div class="table-wrap"><table class="table">
  <tr><th>Name</th><th>Contact</th><th>Courses</th><th>Joined</th><th>Role</th><th class="right">Actions</th></tr>
  <?php foreach ($users as $u): $self = $u['id'] == $me['id']; ?>
    <tr>
      <td><strong><?= e($u['name']) ?></strong><?= $self ? ' <small>(you)</small>' : '' ?></td>
      <td><?= e($u['email']) ?> <?= $u['email_verified_at'] ? '' : '<span class="tag status-pending" title="Has not confirmed this email yet">Unverified</span>' ?><br><small><?= e($u['phone']) ?></small></td>
      <td><a href="<?= url('admin/enrollments.php?q=' . urlencode($u['email'])) ?>"><?= (int)$u['courses'] ?></a></td>
      <td><?= e(date('j M Y', strtotime($u['created_at']))) ?></td>
      <td>
        <?php if ($self): ?><span class="tag"><?= e(ucfirst($u['role'])) ?></span><?php else: ?>
        <form method="post" class="inline"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$u['id'] ?>"><input type="hidden" name="action" value="role">
          <select name="role" onchange="this.form.submit()" class="sm"><?php foreach ($roles as $r): ?><option value="<?= $r ?>" <?= $u['role'] === $r ? 'selected' : '' ?>><?= ucfirst($r) ?></option><?php endforeach; ?></select>
        </form><?php endif; ?>
      </td>
      <td class="right nowrap"><?php if (!$self): ?>
        <?php if (!$u['email_verified_at']): ?>
          <form method="post" class="inline"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$u['id'] ?>"><button class="btn btn-xs btn-ghost-dark" name="action" value="verify" title="Mark email as verified"><i class="bi bi-patch-check"></i></button><button class="btn btn-xs btn-ghost-dark" name="action" value="resend" title="Send confirmation email again"><i class="bi bi-envelope-arrow-up"></i></button></form>
        <?php endif; ?>
        <form method="post" class="inline" onsubmit="var p=prompt('New password for <?= e($u['name']) ?> (min 8 characters):'); if(!p) return false; this.password.value=p;"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$u['id'] ?>"><input type="hidden" name="password"><button class="btn btn-xs btn-ghost-dark" name="action" value="reset" title="Reset password"><i class="bi bi-key"></i></button></form>
        <form method="post" class="inline" onsubmit="return confirm('Delete this user and all their enrolments?')"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$u['id'] ?>"><button class="btn btn-xs btn-danger" name="action" value="delete"><i class="bi bi-trash"></i></button></form>
      <?php endif; ?></td>
    </tr>
  <?php endforeach; ?>
</table></div></div>
<?php require __DIR__ . '/_bottom.php'; ?>
