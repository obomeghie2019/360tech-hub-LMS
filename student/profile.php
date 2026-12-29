<?php
require dirname(__DIR__) . '/includes/bootstrap.php';
$me = require_login();
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $name = trim($_POST['name'] ?? '');
    if ($name !== '') q('UPDATE users SET name = ?, phone = ? WHERE id = ?', [mb_substr($name, 0, 120), mb_substr(trim($_POST['phone'] ?? ''), 0, 30), $me['id']]);
    if (is_admin()) {
        q('UPDATE users SET headline = ?, bio = ? WHERE id = ?', [mb_substr(trim($_POST['headline'] ?? ''), 0, 120) ?: null, mb_substr(trim($_POST['bio'] ?? ''), 0, 2000) ?: null, $me['id']]);
        try {
            if ($pp = upload_image('photo', 2, 'staff')) q('UPDATE users SET photo = ? WHERE id = ?', [$pp, $me['id']]);
            elseif (!empty($_POST['rm_photo'])) q('UPDATE users SET photo = NULL WHERE id = ?', [$me['id']]);
        } catch (RuntimeException $ex) { flash('Photo: ' . $ex->getMessage(), 'danger'); }
    }
    if (($_POST['new_password'] ?? '') !== '') {
        $hash = val('SELECT password FROM users WHERE id = ?', [$me['id']]);
        if (!password_verify($_POST['current_password'] ?? '', $hash)) { flash('Current password is incorrect.', 'danger'); redirect('student/profile.php'); }
        if (strlen($_POST['new_password']) < 8) { flash('New password must be at least 8 characters.', 'danger'); redirect('student/profile.php'); }
        q('UPDATE users SET password = ? WHERE id = ?', [password_hash($_POST['new_password'], PASSWORD_DEFAULT), $me['id']]);
    }
    flash('Profile updated.');
    redirect('student/profile.php');
}
$title = 'My profile';
require ROOT . '/includes/header.php';
?>
<section class="section"><div class="auth-card">
  <a class="crumb" href="<?= url(is_admin() ? 'admin/' : 'student/') ?>"><i class="bi bi-arrow-left"></i> Back</a>
  <h1 class="auth-title">My profile</h1>
  <?php $prof = row('SELECT headline, bio, photo FROM users WHERE id = ?', [$me['id']]); ?>
  <form method="post" class="form" enctype="multipart/form-data">
    <?= csrf_field() ?>
    <label>Full name<input name="name" value="<?= e($me['name']) ?>" required></label>
    <label>Email<input value="<?= e($me['email']) ?>" disabled></label>
    <label>Phone<input name="phone" value="<?= e($me['phone']) ?>"></label>
    <?php if (is_admin()): ?>
      <h3>Instructor profile</h3>
      <p class="small muted">Learners see this beside your explanations of tasks and labs.</p>
      <label>Title / specialty<input name="headline" maxlength="120" value="<?= e($prof['headline']) ?>" placeholder="e.g. Senior web developer"></label>
      <label>About you<textarea name="bio" rows="3" maxlength="2000"><?= e($prof['bio']) ?></textarea></label>
      <label>Photo<input type="file" name="photo" accept="image/jpeg,image/png,image/webp"></label>
      <?php if ($prof['photo']): ?><label class="check"><input type="checkbox" name="rm_photo" value="1"> Remove my photo</label><?php endif; ?>
      <a class="btn btn-outline" href="<?= url('student/explain.php') ?>"><i class="bi bi-person-video3"></i> Explain my tasks and labs</a>
    <?php endif; ?>
    <h3>Change password</h3>
    <label>Current password<input type="password" name="current_password"></label>
    <label>New password<input type="password" name="new_password" minlength="8"></label>
    <button class="btn btn-primary btn-block">Save changes</button>
  </form>
</div></section>
<?php require ROOT . '/includes/footer.php'; ?>
