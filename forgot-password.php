<?php
require __DIR__ . '/includes/bootstrap.php';
if (current_user()) redirect(is_admin() ? 'admin/' : 'student/');
$done = false;
$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $email = strtolower(trim($_POST['email'] ?? ''));
    $_SESSION['mail_tries'] = array_values(array_filter($_SESSION['mail_tries'] ?? [], fn($t) => $t > time() - 3600));
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = 'Enter the email address you signed up with.';
    } elseif (count($_SESSION['mail_tries']) >= 6) {
        $error = 'Too many requests. Please try again in an hour.';
    } else {
        $_SESSION['mail_tries'][] = time();
        send_password_reset($email);
        $done = true; // same answer whether or not the address has an account
    }
}
$title = 'Forgot password';
require __DIR__ . '/includes/header.php';
?>
<section class="section"><div class="auth-card">
  <h1 class="auth-title">Forgot your password?</h1>
  <?php if ($done): ?>
    <div class="alert alert-success">If an account exists for that email, we have sent a link to choose a new password. It works for <?= RESET_MINUTES ?> minutes. Check your spam folder too.</div>
    <p class="center"><a href="<?= url('login.php') ?>">Back to log in</a></p>
  <?php else: ?>
    <p class="muted center">Enter your email address and we will send you a link to choose a new password.</p>
    <?php if ($error): ?><div class="alert alert-danger"><?= e($error) ?></div><?php endif; ?>
    <form method="post" class="form">
      <?= csrf_field() ?>
      <label>Email<input name="email" type="email" required autofocus value="<?= e($_POST['email'] ?? '') ?>"></label>
      <button class="btn btn-primary btn-block">Send reset link</button>
    </form>
    <p class="center"><a href="<?= url('login.php') ?>">Back to log in</a></p>
  <?php endif; ?>
</div></section>
<?php require __DIR__ . '/includes/footer.php'; ?>
