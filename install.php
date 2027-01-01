<?php
/* 360 GLOBAL NETWORK LIMITED — one-time installer. Delete this file after installation. */
define('ROOT', __DIR__);
session_start();
if (file_exists(ROOT . '/install.lock')) {
    exit('360 GLOBAL NETWORK LIMITED is already installed. Delete install.lock (and config.php) to reinstall, or remove install.php from the server.');
}

$base = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/')), '/');
$errors = [];
$done = false;
$v = array_merge([
    'db_host' => 'localhost', 'db_name' => 'techhub', 'db_user' => 'root', 'db_pass' => '',
    'base_url' => $base, 'admin_name' => '', 'admin_email' => '', 'admin_pass' => '',
], $_POST);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!filter_var($v['admin_email'], FILTER_VALIDATE_EMAIL)) $errors[] = 'Enter a valid admin email.';
    if (strlen($v['admin_pass']) < 8) $errors[] = 'Admin password must be at least 8 characters.';
    if (trim($v['admin_name']) === '') $errors[] = 'Enter the admin name.';
    if (!$errors) {
        try {
            $pdo = new PDO('mysql:host=' . $v['db_host'] . ';dbname=' . $v['db_name'] . ';charset=utf8mb4', $v['db_user'], $v['db_pass'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
            $sql = file_get_contents(ROOT . '/schema.sql');
            $sql = preg_replace('/^--.*$/m', '', $sql);
            foreach (preg_split('/;\s*(\r?\n|$)/', $sql) as $stmt) {
                if (trim($stmt) !== '') $pdo->exec($stmt);
            }
            $st = $pdo->prepare("INSERT INTO users (name, email, password, role) VALUES (?, ?, ?, 'admin')
                                 ON DUPLICATE KEY UPDATE password = VALUES(password), role = 'admin', name = VALUES(name)");
            $st->execute([trim($v['admin_name']), strtolower(trim($v['admin_email'])), password_hash($v['admin_pass'], PASSWORD_DEFAULT)]);

            $pdo->prepare("UPDATE settings SET v = ? WHERE k = 'attendance_api_key' AND (v IS NULL OR v = '')")->execute([bin2hex(random_bytes(20))]);

            $ex = fn($s) => var_export((string)$s, true);
            $cfg = "<?php\n"
                . "define('DB_HOST', {$ex($v['db_host'])});\n"
                . "define('DB_NAME', {$ex($v['db_name'])});\n"
                . "define('DB_USER', {$ex($v['db_user'])});\n"
                . "define('DB_PASS', {$ex($v['db_pass'])});\n"
                . "define('BASE_URL', {$ex(rtrim($v['base_url'], '/'))});\n"
                . "define('APP_DEBUG', false);\n";
            if (file_put_contents(ROOT . '/config.php', $cfg) === false) {
                throw new RuntimeException('Could not write config.php. Make the folder writable, or create config.php from config.sample.php by hand.');
            }
            file_put_contents(ROOT . '/install.lock', date('c'));
            $done = true;
        } catch (Throwable $e) {
            $errors[] = $e->getMessage();
        }
    }
}
$h = fn($s) => htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
?><!doctype html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Install 360 GLOBAL NETWORK LIMITED</title>
<link rel="stylesheet" href="<?= $h($base) ?>/assets/css/style.css">
</head><body class="auth-body">
<div class="auth-card" style="max-width:560px">
  <h1 class="auth-title">Install 360 GLOBAL NETWORK LIMITED</h1>
  <?php if ($done): ?>
    <div class="alert alert-success">Installation complete. For security, delete <code>install.php</code> from your server now.</div>
    <p><a class="btn btn-primary" href="<?= $h(rtrim($v['base_url'], '/')) ?>/login.php">Log in to the admin dashboard</a></p>
  <?php else: ?>
    <?php foreach ($errors as $er): ?><div class="alert alert-danger"><?= $h($er) ?></div><?php endforeach; ?>
    <p class="muted">Create an empty MySQL database first (e.g. in cPanel → MySQL Databases), then fill in the details below.</p>
    <form method="post" class="form">
      <h3>Database</h3>
      <label>Host<input name="db_host" value="<?= $h($v['db_host']) ?>" required></label>
      <label>Database name<input name="db_name" value="<?= $h($v['db_name']) ?>" required></label>
      <label>Username<input name="db_user" value="<?= $h($v['db_user']) ?>" required></label>
      <label>Password<input name="db_pass" type="password" value="<?= $h($v['db_pass']) ?>"></label>
      <label>Site folder (leave blank if the site is at your domain root)<input name="base_url" value="<?= $h($v['base_url']) ?>"></label>
      <h3>Administrator account</h3>
      <label>Full name<input name="admin_name" value="<?= $h($v['admin_name']) ?>" required></label>
      <label>Email<input name="admin_email" type="email" value="<?= $h($v['admin_email']) ?>" required></label>
      <label>Password (min 8 characters)<input name="admin_pass" type="password" required minlength="8"></label>
      <button class="btn btn-primary btn-block">Install</button>
    </form>
  <?php endif; ?>
</div>
</body></html>
