<?php
require __DIR__ . '/includes/bootstrap.php';
if (current_user()) redirect('student/');
$errors = [];
$next = $_GET['next'] ?? $_POST['next'] ?? '';
if (!preg_match('#^[a-z0-9_\-./?=&%]+$#i', $next) || str_contains($next, '//')) $next = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $name = trim($_POST['name'] ?? '');
    $email = strtolower(trim($_POST['email'] ?? ''));
    $phone = trim($_POST['phone'] ?? '');
    $pass = $_POST['password'] ?? '';
    if ($name === '') $errors[] = 'Enter your full name.';
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) $errors[] = 'Enter a valid email address.';
    if (strlen($pass) < 8) $errors[] = 'Password must be at least 8 characters.';
    if ($pass !== ($_POST['password2'] ?? '')) $errors[] = 'Passwords do not match.';
    if (!$errors && val('SELECT id FROM users WHERE email = ?', [$email])) $errors[] = 'An account with this email already exists. Please log in.';
    if (!$errors) {
        $needVerify = verification_required();
        q('INSERT INTO users (name, email, phone, password, email_verified_at) VALUES (?,?,?,?,' . ($needVerify ? 'NULL' : 'NOW()') . ')', [mb_substr($name, 0, 120), $email, mb_substr($phone, 0, 30), password_hash($pass, PASSWORD_DEFAULT)]);
        $uid = (int)db()->lastInsertId();
        if (!$needVerify) {
            login_user(['id' => $uid]);
            flash('Welcome to ' . setting('site_name') . '! Your account is ready.');
            redirect($next ?: 'courses.php');
        }
        // the account is created but stays locked until the email is confirmed
        $_SESSION['mail_tries'] = array_values(array_filter($_SESSION['mail_tries'] ?? [], fn($t) => $t > time() - 3600));
        if (count($_SESSION['mail_tries']) >= 6) {
            $sent = [false, 'Too many emails requested. Please try again in an hour.'];
        } else {
            $_SESSION['mail_tries'][] = time();
            $sent = send_verification_email($uid);
        }
        $_SESSION['verify_notice'] = ['email' => $email, 'sent' => $sent[0], 'next' => $next];
        redirect('verify-email.php?sent=1');
    }
}
$title = 'Create account';
require __DIR__ . '/includes/header.php';
?>
<section class="section"><div class="auth-card">
  <h1 class="auth-title">Create your account</h1>
  <p class="muted center">Enrol in courses, track your progress and earn certificates. We will email you a link to confirm your address.</p>
  <?php foreach ($errors as $er): ?><div class="alert alert-danger"><?= e($er) ?></div><?php endforeach; ?>
  <form method="post" class="form">
    <?= csrf_field() ?>
    <input type="hidden" name="next" value="<?= e($next) ?>">
    <label>Full name<input name="name" required maxlength="120" value="<?= e($_POST['name'] ?? '') ?>"></label>
    <label>Email<input name="email" type="email" required value="<?= e($_POST['email'] ?? '') ?>"></label>
    <label>Phone (WhatsApp)<input name="phone" maxlength="30" value="<?= e($_POST['phone'] ?? '') ?>"></label>
    <label>Password<input name="password" type="password" required minlength="8"></label>
    <label>Confirm password<input name="password2" type="password" required minlength="8"></label>
    <button class="btn btn-primary btn-block">Create account</button>
  </form>
  <p class="center">Already registered? <a href="<?= url('login.php') ?>">Log in</a></p>
</div></section>
<?php require __DIR__ . '/includes/footer.php'; ?>
