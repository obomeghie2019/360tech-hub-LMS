<?php
/* Email setup: how the site sends mail (sign-up confirmation, password reset). Administrators only, because it holds the SMTP password. */
require dirname(__DIR__) . '/includes/bootstrap.php';
$me = require_super_admin();
ensure_site_origin();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $in = $_POST['s'] ?? [];
    $save = db()->prepare('INSERT INTO settings (k, v) VALUES (?, ?) ON DUPLICATE KEY UPDATE v = VALUES(v)');
    $save->execute(['require_email_verification', !empty($in['require_email_verification']) ? '1' : '0']);
    $site = trim((string)($in['site_url'] ?? ''));
    if ($site !== '' && ($p = parse_url($site)) && !empty($p['host']) && in_array($p['scheme'] ?? '', ['http', 'https'], true)) {
        $site = $p['scheme'] . '://' . $p['host'] . (!empty($p['port']) ? ':' . $p['port'] : '');
    } else {
        $site = '';
    }
    $save->execute(['site_url', $site]);
    $save->execute(['mail_driver', ($in['mail_driver'] ?? '') === 'smtp' ? 'smtp' : 'mail']);
    $fe = trim((string)($in['mail_from_email'] ?? ''));
    $save->execute(['mail_from_email', filter_var($fe, FILTER_VALIDATE_EMAIL) ? $fe : '']);
    $save->execute(['mail_from_name', mb_substr(mail_clean((string)($in['mail_from_name'] ?? '')), 0, 80)]);
    $save->execute(['smtp_host', mail_clean((string)($in['smtp_host'] ?? ''))]);
    $save->execute(['smtp_port', (string)max(1, min(65535, (int)($in['smtp_port'] ?? 587)))]);
    $save->execute(['smtp_secure', in_array($in['smtp_secure'] ?? '', ['tls', 'ssl', 'none'], true) ? $in['smtp_secure'] : 'tls']);
    $save->execute(['smtp_user', mail_clean((string)($in['smtp_user'] ?? ''))]);
    $pw = (string)($in['smtp_pass'] ?? '');
    if ($pw !== '') $save->execute(['smtp_pass', $pw]);
    elseif (!empty($_POST['smtp_pass_clear'])) $save->execute(['smtp_pass', '']);
    setting('', '', true);

    if (($_POST['action'] ?? '') === 'test') {
        [$ok, $err] = send_mail($me['email'], 'Test email from ' . setting('site_name'), mail_layout('It works', '<p>This is a test email from your website. Sign-up confirmations and password resets will be sent the same way.</p>'));
        flash($ok ? 'Test email sent to ' . $me['email'] . '. Check your inbox (and spam folder).' : 'The test email failed: ' . $err, $ok ? 'success' : 'danger');
    } else {
        flash('Email settings saved.');
    }
    redirect('admin/email-setup.php');
}

$title = 'Email setup';
$nav = 'email';
require __DIR__ . '/_top.php';
$driver = setting('mail_driver', 'mail');
[$fromEmail] = mail_from();
?>
<form method="post" class="admin-form">
  <?= csrf_field() ?>
  <section class="card admin-form">
    <h2>Sign-up verification</h2>
    <div class="field"><label class="check"><input type="checkbox" name="s[require_email_verification]" value="1" <?= verification_required() ? 'checked' : '' ?>> New users must confirm their email address before they can log in</label>
      <small class="help">Everyone who already had an account is treated as verified. Users you add yourself under Users are verified automatically. Untick this only if the site cannot send email yet.</small></div>
    <div class="field"><label for="s_site_url">Website address used in email links</label>
      <input id="s_site_url" name="s[site_url]" value="<?= e(trim(setting('site_url'))) ?>" placeholder="https://www.yourdomain.com">
      <small class="help">Only the domain, for example <code>https://www.360techhub.com</code>. It is filled in automatically the first time an administrator opens the dashboard. Check that it is right.</small></div>
  </section>
  <section class="card admin-form">
    <h2>How email is sent</h2>
    <div class="field"><label class="check"><input type="radio" name="s[mail_driver]" value="mail" <?= $driver !== 'smtp' ? 'checked' : '' ?>> Use the web host's mail (simplest, works on most cPanel hosts)</label>
      <label class="check"><input type="radio" name="s[mail_driver]" value="smtp" <?= $driver === 'smtp' ? 'checked' : '' ?>> Use an SMTP account (more reliable: your host's mailbox, Gmail app password, Brevo, Mailgun…)</label></div>
    <div class="field"><label for="s_from">From email address</label><input id="s_from" type="email" name="s[mail_from_email]" value="<?= e(setting('mail_from_email')) ?>" placeholder="<?= e($fromEmail) ?>">
      <small class="help">Use an address on your own domain so messages are not marked as spam. With SMTP it normally has to match the SMTP account.</small></div>
    <div class="field"><label for="s_fromn">From name</label><input id="s_fromn" name="s[mail_from_name]" value="<?= e(setting('mail_from_name')) ?>" placeholder="<?= e(setting('site_name')) ?>"></div>
    <div id="smtpBox">
      <div class="field"><label for="s_host">SMTP server</label><input id="s_host" name="s[smtp_host]" value="<?= e(setting('smtp_host')) ?>" placeholder="mail.yourdomain.com"></div>
      <div class="field"><label for="s_port">Port</label><input id="s_port" type="number" name="s[smtp_port]" value="<?= e(setting('smtp_port', '587')) ?>">
        <small class="help">587 with TLS (STARTTLS) is the usual choice. 465 goes with SSL.</small></div>
      <div class="field"><label for="s_sec">Security</label><select id="s_sec" name="s[smtp_secure]"><?php foreach (['tls' => 'TLS (STARTTLS), usually port 587', 'ssl' => 'SSL, usually port 465', 'none' => 'None (only for a server on the same machine)'] as $k => $l): ?><option value="<?= $k ?>" <?= setting('smtp_secure', 'tls') === $k ? 'selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?></select></div>
      <div class="field"><label for="s_user">SMTP username</label><input id="s_user" name="s[smtp_user]" value="<?= e(setting('smtp_user')) ?>" autocomplete="off"></div>
      <div class="field"><label for="s_pass">SMTP password</label><input id="s_pass" type="password" name="s[smtp_pass]" autocomplete="new-password" placeholder="<?= setting('smtp_pass') !== '' ? 'A password is saved. Leave blank to keep it.' : '' ?>">
        <?php if (setting('smtp_pass') !== ''): ?><label class="check"><input type="checkbox" name="smtp_pass_clear" value="1"> Remove the saved password</label><?php endif; ?></div>
    </div>
    <button class="btn btn-outline" name="action" value="test"><i class="bi bi-send"></i> Save &amp; send a test email to <?= e($me['email']) ?></button>
  </section>
  <div class="form-actions sticky"><button class="btn btn-primary"><i class="bi bi-check2"></i> Save email settings</button></div>
</form>
<script>
(function () {
  var box = document.getElementById('smtpBox'), radios = document.querySelectorAll('input[name="s[mail_driver]"]');
  function show() { var smtp = document.querySelector('input[name="s[mail_driver]"]:checked').value === 'smtp'; box.hidden = !smtp; }
  radios.forEach(function (r) { r.addEventListener('change', show); }); show();
})();
</script>
<?php require __DIR__ . '/_bottom.php'; ?>
