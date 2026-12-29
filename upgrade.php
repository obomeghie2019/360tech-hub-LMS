<?php
/* Adds new tables/settings to an existing installation. Safe to run more than once. Admin only. */
require __DIR__ . '/includes/bootstrap.php';
require_super_admin();
$done = [];
$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    try {
        $done = run_migrations() ?: ['Everything was already up to date'];
    } catch (Throwable $e) {
        $error = $e->getMessage();
    }
}
?><!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Upgrade database</title><link rel="stylesheet" href="<?= asset('assets/css/style.css') ?>"></head>
<body class="auth-body"><div class="auth-card">
<h1 class="auth-title">Upgrade database</h1>
<?php if ($error): ?><div class="alert alert-danger"><?= e($error) ?></div><?php endif; ?>
<?php if ($done && !$error): ?>
  <div class="alert alert-success">Database is up to date. <?= e(implode('; ', $done)) ?>.</div>
  <a class="btn btn-primary btn-block" href="<?= url('admin/') ?>">Back to dashboard</a>
<?php else: ?>
  <p class="muted">Adds the new tables and settings (instalments, payment accounts, labs, AI marking) without touching your existing content. This also runs by itself the first time the site is opened after an update.</p>
  <form method="post"><?= csrf_field() ?><button class="btn btn-primary btn-block">Run upgrade</button></form>
<?php endif; ?>
</div></body></html>
