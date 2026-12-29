<?php
require __DIR__ . '/includes/bootstrap.php';
$uid = (int)($_GET['u'] ?? $_POST['u'] ?? 0);
$token = (string)($_GET['t'] ?? $_POST['t'] ?? '');
$reset = reset_token_row($uid, $token);
$errors = [];
if ($reset && $_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $pass = $_POST['password'] ?? '';
    if (strlen($pass) < 8) $errors[] = 'Password must be at least 8 characters.';
    if ($pass !== ($_POST['password2'] ?? '')) $errors[] = 'Passwords do not match.';
    if (!$errors) {
        q('UPDATE users SET password = ?, email_verified_at = COALESCE(email_verified_at, NOW()), verify_hash = NULL WHERE id = ?', [password_hash($pass, PASSWORD_DEFAULT), $uid]);
        q('UPDATE password_resets SET used_at = NOW() WHERE user_id = ?', [$uid]); // every older link stops working too
        unset($_SESSION['login_tries'], $_SESSION['login_first']);
        flash('Your password has been changed. Log in with the new password.');
        redirect('login.php');
    }
}
$title = 'Choose a new password';
require __DIR__ . '/includes/header.php';
?>
<section class="section"><div class="auth-card">
<?php if (!$reset): ?>
  <h1 class="auth-title">This link is not valid</h1>
  <p class="muted center">The reset link is wrong, has already been used, or has expired (links last <?= RESET_MINUTES ?> minutes).</p>
  <p class="center"><a class="btn btn-primary" href="<?= url('forgot-password.php') ?>">Send me a new link</a></p>
<?php else: ?>
  <h1 class="auth-title">Choose a new password</h1>
  <?php foreach ($errors as $er): ?><div class="alert alert-danger"><?= e($er) ?></div><?php endforeach; ?>
  <form method="post" class="form">
    <?= csrf_field() ?><input type="hidden" name="u" value="<?= $uid ?>"><input type="hidden" name="t" value="<?= e($token) ?>">
    <label>New password<input name="password" type="password" required minlength="8" autofocus autocomplete="new-password"></label>
    <label>Confirm new password<input name="password2" type="password" required minlength="8" autocomplete="new-password"></label>
    <button class="btn btn-primary btn-block">Change password</button>
  </form>
<?php endif; ?>
</div></section>
<?php require __DIR__ . '/includes/footer.php'; ?>
