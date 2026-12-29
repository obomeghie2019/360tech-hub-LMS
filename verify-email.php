<?php
/* Landing page for the confirmation link, and the "check your email" page shown right after sign-up. */
require __DIR__ . '/includes/bootstrap.php';
if (current_user() && !isset($_GET['t'])) redirect('student/');
$state = 'sent';
$notice = $_SESSION['verify_notice'] ?? null;

if (isset($_GET['t'])) {
    $u = verify_email_token((int)($_GET['u'] ?? 0), (string)$_GET['t']);
    if ($u) {
        flash('Thank you, your email address is confirmed. You can log in now.');
        redirect('login.php');
    }
    $state = 'bad';
}
$title = $state === 'bad' ? 'Link not valid' : 'Check your email';
require __DIR__ . '/includes/header.php';
?>
<section class="section"><div class="auth-card center">
<?php if ($state === 'bad'): ?>
  <h1 class="auth-title">This link is not valid</h1>
  <p class="muted">The confirmation link is wrong, has already been used, or has expired (links last <?= VERIFY_HOURS ?> hours). Log in with your email and password and we will send you a new one.</p>
  <p><a class="btn btn-primary" href="<?= url('login.php') ?>">Go to log in</a></p>
<?php else: ?>
  <h1 class="auth-title">Check your email</h1>
  <?php if ($notice && $notice['sent']): ?>
    <p>We sent a confirmation link to <strong><?= e($notice['email']) ?></strong>. Open it to finish signing up. Look in your spam folder if you do not see it.</p>
  <?php elseif ($notice): ?>
    <div class="alert alert-danger">Your account was created, but we could not send the email just now. Go to the log in page and choose “Send the confirmation email again”, or contact the hub.</div>
  <?php else: ?>
    <p>If you have just signed up, we sent a confirmation link to your email address. Open it to finish signing up.</p>
  <?php endif; ?>
  <p><a class="btn btn-outline" href="<?= url('login.php') ?>">Go to log in</a></p>
<?php endif; ?>
</div></section>
<?php require __DIR__ . '/includes/footer.php'; ?>
