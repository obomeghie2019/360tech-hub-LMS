<?php
require __DIR__ . '/includes/bootstrap.php';
if (current_user()) redirect(is_admin() ? 'admin/' : 'student/');
$error = '';
$unverified = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['resend_verification'])) {
    csrf_check();
    $_SESSION['mail_tries'] = array_values(array_filter($_SESSION['mail_tries'] ?? [], fn($t) => $t > time() - 3600));
    $ru = row('SELECT * FROM users WHERE email = ?', [strtolower(trim($_POST['email'] ?? ''))]);
    if ($ru && !$ru['email_verified_at'] && verification_can_send($ru) && count($_SESSION['mail_tries']) < 6) {
        $_SESSION['mail_tries'][] = time();
        send_verification_email((int)$ru['id']);
    }
    // same answer whether or not the address exists
    flash('If that account is waiting to be verified, we have sent a new confirmation link. Please check your inbox and spam folder.', 'info');
    redirect('login.php');
}
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $_SESSION['login_tries'] = ($_SESSION['login_tries'] ?? 0) + 1;
    if ($_SESSION['login_tries'] > 8 && time() - ($_SESSION['login_first'] ?? 0) < 900) {
        $error = 'Too many attempts. Please wait 15 minutes and try again.';
    } else {
        if ($_SESSION['login_tries'] === 1 || time() - ($_SESSION['login_first'] ?? 0) >= 900) { $_SESSION['login_first'] = time(); $_SESSION['login_tries'] = 1; }
        $u = row('SELECT * FROM users WHERE email = ?', [strtolower(trim($_POST['email'] ?? ''))]);
        if ($u && password_verify($_POST['password'] ?? '', $u['password']) && !$u['email_verified_at'] && verification_required()) {
            $unverified = $u; // right password, but the email address has not been confirmed yet
            $error = 'Please confirm your email address before logging in. We sent you a link when you signed up.';
        } elseif ($u && password_verify($_POST['password'] ?? '', $u['password'])) {
            unset($_SESSION['login_tries'], $_SESSION['login_first']);
            login_user($u);
            $next = $_SESSION['after_login'] ?? '';
            unset($_SESSION['after_login']);
            if ($next && str_starts_with($next, '/') && !str_starts_with($next, '//')) { header('Location: ' . $next); exit; }
            redirect(in_array($u['role'], ['admin', 'instructor'], true) ? 'admin/' : 'student/');
        }
        if (!$unverified) $error = 'Incorrect email or password.';
    }
}
$title = 'Log in';
require __DIR__ . '/includes/header.php';
?>
<section class="section"><div class="auth-card">
  <h1 class="auth-title">Welcome back</h1>
  <p class="muted center">Log in to your student portal or admin dashboard.</p>
  <?php if ($error): ?><div class="alert alert-danger"><?= e($error) ?></div><?php endif; ?>
  <?php if ($unverified): ?>
    <form method="post" class="form" style="margin-bottom:1rem"><?= csrf_field() ?>
      <input type="hidden" name="resend_verification" value="1"><input type="hidden" name="email" value="<?= e($unverified['email']) ?>">
      <button class="btn btn-outline btn-block"><i class="bi bi-envelope-arrow-up"></i> Send the confirmation email again</button>
    </form>
  <?php endif; ?>
  <form method="post" class="form">
    <?= csrf_field() ?>
    <label>Email<input name="email" type="email" required autofocus value="<?= e($_POST['email'] ?? '') ?>"></label>
    <label>Password<input name="password" type="password" required></label>
    <p class="right small" style="margin:-.3rem 0 .6rem"><a href="<?= url('forgot-password.php') ?>">Forgot password?</a></p>
    <button class="btn btn-primary btn-block">Log in</button>
  </form>
  <p class="center">New here? <a href="<?= url('register.php') ?>">Create an account</a></p>
</div></section>
<?php require __DIR__ . '/includes/footer.php'; ?>
