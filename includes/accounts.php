<?php
/*
 * Email sending, email verification at sign-up and password reset.
 * Mail goes out through SMTP (Admin → Email setup) or, by default, the web host's own mail() function.
 */

const VERIFY_HOURS = 48;
const RESET_MINUTES = 60;

/** "https://example.com" — the address used in links inside emails. Set in Admin → Email setup. */
function site_origin(): string
{
    $s = trim(setting('site_url'));
    if ($s !== '' && ($p = parse_url($s)) && !empty($p['host']) && in_array($p['scheme'] ?? '', ['http', 'https'], true)) {
        return $p['scheme'] . '://' . $p['host'] . (!empty($p['port']) ? ':' . $p['port'] : '');
    }
    return request_origin();
}

/** The address the current request came in on (only used until the admin saves the real one). */
function request_origin(): string
{
    $host = strtolower($_SERVER['HTTP_HOST'] ?? '');
    if (!preg_match('/^[a-z0-9]([a-z0-9.-]*[a-z0-9])?(:\d{1,5})?$/', $host)) $host = 'localhost';
    $https = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
    return ($https ? 'https' : 'http') . '://' . $host;
}

/** An admin visiting the dashboard saves the site's own address once, so email links cannot be steered by a forged Host header. */
function ensure_site_origin(): void
{
    if (trim(setting('site_url')) !== '' || PHP_SAPI === 'cli') return;
    $o = request_origin();
    if ($o === 'http://localhost' || str_starts_with($o, 'http://localhost:') || str_starts_with($o, 'http://127.')) return;
    q("INSERT INTO settings (k, v) VALUES ('site_url', ?) ON DUPLICATE KEY UPDATE v = VALUES(v)", [$o]);
    setting('', '', true);
}

function abs_url(string $path = ''): string
{
    return site_origin() . url($path);
}

function mail_from(): array
{
    $email = trim(setting('mail_from_email'));
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $host = preg_replace('/^www\./', '', (string)parse_url(site_origin(), PHP_URL_HOST));
        $email = 'no-reply@' . ($host !== '' ? $host : 'localhost');
    }
    return [$email, trim(setting('mail_from_name')) ?: setting('site_name', '360 GLOBAL NETWORK LIMITED')];
}

function mail_clean(string $s): string
{
    return trim(preg_replace('/[\r\n]+/', ' ', $s));
}

/** The logo file used in emails: the one set in Admin → Settings, else assets/img/logo.png. Null if neither exists. */
function mail_logo_file(): ?string
{
    $custom = setting('logo');
    foreach ([$custom, 'assets/img/logo.png'] as $rel) {
        if ($rel !== '' && $rel !== null && is_file(ROOT . '/' . $rel)) return ROOT . '/' . $rel;
    }
    return null;
}

/** Sends one email. Returns [true, ''] or [false, reason]. */
function send_mail(string $to, string $subject, string $html, string $text = ''): array
{
    $to = mail_clean($to);
    if (!filter_var($to, FILTER_VALIDATE_EMAIL)) return [false, 'That is not a valid email address.'];
    [$fromEmail, $fromName] = mail_from();
    if ($text === '') $text = trim(html_entity_decode(strip_tags(preg_replace('/<(br|\/p|\/h\d|\/li)[^>]*>/i', "\n", $html)), ENT_QUOTES, 'UTF-8'));
    $enc = fn(string $s) => '=?UTF-8?B?' . base64_encode(mail_clean($s)) . '?=';
    $boundary = 'b' . bin2hex(random_bytes(12));
    $domain = substr(strrchr($fromEmail, '@') ?: '@localhost', 1);
    $headers = [
        'Date: ' . date('r'),
        'From: ' . $enc($fromName) . ' <' . $fromEmail . '>',
        'To: <' . $to . '>',
        'Subject: ' . $enc($subject),
        'Message-ID: <' . bin2hex(random_bytes(10)) . '@' . $domain . '>',
        'MIME-Version: 1.0',
        'Content-Type: multipart/alternative; boundary="' . $boundary . '"',
        'Auto-Submitted: auto-generated',
    ];
    $body = "--$boundary\r\nContent-Type: text/plain; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n" . chunk_split(base64_encode($text)) .
        "--$boundary\r\nContent-Type: text/html; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n" . chunk_split(base64_encode($html)) .
        "--$boundary--\r\n";
    // The logo travels inside the email itself (inline image), so it shows even when the site is not online yet or the mail app blocks remote pictures.
    $logoFile = strpos($html, 'cid:th-logo') !== false ? mail_logo_file() : null;
    if ($logoFile !== null) {
        $rel = 'r' . bin2hex(random_bytes(12));
        $mime = function_exists('mime_content_type') ? (string)@mime_content_type($logoFile) : '';
        if (strpos($mime, 'image/') !== 0) $mime = 'image/png';
        $headers = array_map(fn($h) => strpos($h, 'Content-Type:') === 0 ? 'Content-Type: multipart/related; type="multipart/alternative"; boundary="' . $rel . '"' : $h, $headers);
        $body = "--$rel\r\nContent-Type: multipart/alternative; boundary=\"$boundary\"\r\n\r\n" . $body .
            "--$rel\r\nContent-Type: $mime; name=\"logo\"\r\nContent-Transfer-Encoding: base64\r\nContent-ID: <th-logo>\r\nContent-Disposition: inline; filename=\"logo\"\r\n\r\n" . chunk_split(base64_encode((string)file_get_contents($logoFile))) .
            "--$rel--\r\n";
    }

    if (setting('mail_driver', 'mail') === 'smtp') {
        $err = smtp_send([
            'host' => trim(setting('smtp_host')), 'port' => (int)setting('smtp_port', '587'), 'secure' => setting('smtp_secure', 'tls'),
            'user' => setting('smtp_user'), 'pass' => setting('smtp_pass'),
        ], $fromEmail, $to, implode("\r\n", $headers) . "\r\n\r\n" . $body);
        return $err === null ? [true, ''] : [false, $err];
    }
    // the web host's own mail system (this is what most cPanel hosts give you)
    $h = array_values(array_filter($headers, fn($x) => !preg_match('/^(To|Subject):/i', $x)));
    $ok = @mail($to, $enc($subject), $body, implode("\r\n", $h), '-f' . $fromEmail);
    return $ok ? [true, ''] : [false, 'The server could not hand the message to its mail system. Ask your host about mail(), or set up SMTP in Admin → Email setup.'];
}

/** Minimal SMTP client (SSL, STARTTLS or plain; AUTH LOGIN). Returns null on success or an error text. */
function smtp_send(array $c, string $from, string $to, string $raw): ?string
{
    if ($c['host'] === '') return 'No SMTP server is set. Open Admin → Email setup.';
    $secure = in_array($c['secure'], ['ssl', 'tls', 'none'], true) ? $c['secure'] : 'tls';
    $ctx = stream_context_create(['ssl' => ['verify_peer' => true, 'verify_peer_name' => true, 'SNI_enabled' => true, 'peer_name' => $c['host']]]);
    $fp = @stream_socket_client(($secure === 'ssl' ? 'ssl://' : 'tcp://') . $c['host'] . ':' . (int)$c['port'], $errno, $errstr, 15, STREAM_CLIENT_CONNECT, $ctx);
    if (!$fp) return 'Could not connect to the mail server (' . ($errstr ?: 'error ' . $errno) . ').';
    stream_set_timeout($fp, 20);
    $read = function () use ($fp): string {
        $r = '';
        while (($line = fgets($fp, 1024)) !== false) {
            $r .= $line;
            if (strlen($line) < 4 || $line[3] === ' ') break;
        }
        return $r;
    };
    $cmd = function (string $line, array $ok) use ($fp, $read): string {
        if ($line !== '') fwrite($fp, $line . "\r\n");
        $r = $read();
        if (!in_array((int)substr($r, 0, 3), $ok, true)) throw new RuntimeException(trim($r) ?: 'The mail server did not answer.');
        return $r;
    };
    $me = preg_replace('/[^a-z0-9.-]/i', '', $_SERVER['SERVER_NAME'] ?? 'localhost') ?: 'localhost';
    try {
        $cmd('', [220]);
        $cmd("EHLO $me", [250]);
        if ($secure === 'tls') {
            $cmd('STARTTLS', [220]);
            if (!@stream_socket_enable_crypto($fp, true, STREAM_CRYPTO_METHOD_TLS_CLIENT)) throw new RuntimeException('Could not start a secure (TLS) connection.');
            $cmd("EHLO $me", [250]);
        }
        if ($c['user'] !== '') {
            $cmd('AUTH LOGIN', [334]);
            $cmd(base64_encode($c['user']), [334]);
            $cmd(base64_encode($c['pass']), [235]);
        }
        $cmd('MAIL FROM:<' . $from . '>', [250]);
        $cmd('RCPT TO:<' . $to . '>', [250, 251]);
        $cmd('DATA', [354]);
        fwrite($fp, preg_replace('/^\./m', '..', $raw) . "\r\n.\r\n");
        $cmd('', [250]);
        @fwrite($fp, "QUIT\r\n");
        fclose($fp);
        return null;
    } catch (Throwable $e) {
        @fclose($fp);
        return 'Mail server said: ' . $e->getMessage();
    }
}

/** Wraps a short message in the same simple, green email layout. */
function mail_layout(string $heading, string $bodyHtml, string $button = '', string $link = ''): string
{
    $name = e(setting('site_name', '360 GLOBAL NETWORK LIMITED'));
    $logo = mail_logo_file() !== null ? 'cid:th-logo' : abs_url('assets/img/logo.png');
    $btn = $button !== '' ? '<p style="margin:26px 0"><a href="' . e($link) . '" style="background:#08861f;color:#ffffff;text-decoration:none;padding:12px 24px;border-radius:8px;font-weight:bold;display:inline-block">' . e($button) . '</a></p>'
        . '<p style="color:#667085;font-size:13px">If the button does not work, copy this link into your browser:<br><span style="word-break:break-all">' . e($link) . '</span></p>' : '';
    return '<div style="font-family:Arial,Helvetica,sans-serif;background:#f4f6f9;padding:24px 12px"><div style="max-width:560px;margin:auto;background:#ffffff;border-radius:12px;overflow:hidden;border:1px solid #e3e7ee">'
        . '<div style="background:#ffffff;padding:22px 24px 16px;text-align:center"><img src="' . $logo . '" alt="' . $name . '" height="64" style="height:64px;width:auto;max-width:260px;border:0;display:inline-block"></div>'
        . '<div style="height:5px;background:#08861f"></div>'
        . '<div style="padding:26px 28px;color:#0a1f44;font-size:15px;line-height:1.6"><h2 style="margin:0 0 14px;font-size:21px;color:#0a1f44">' . e($heading) . '</h2>' . $bodyHtml . $btn
        . '<p style="margin:30px 0 0;color:#0a1f44">Best regards,<br><strong>' . $name . ' Team</strong></p></div>'
        . '<div style="background:#f4f6f9;border-top:1px solid #e3e7ee;padding:12px 24px;text-align:center;color:#889;font-size:12px;line-height:1.5">This is an automatic message. Please do not reply to this email, as replies are not read.</div>'
        . '</div></div>';
}

/* ---------- Email verification ---------- */

function verification_required(): bool
{
    return setting('require_email_verification', '1') === '1';
}

/** Emails a fresh verification link. Returns [ok, error]. */
function send_verification_email(int $uid): array
{
    $u = row('SELECT id, name, email, email_verified_at FROM users WHERE id = ?', [$uid]);
    if (!$u || $u['email_verified_at']) return [false, 'This account does not need verifying.'];
    $raw = bin2hex(random_bytes(24));
    q('UPDATE users SET verify_hash = ?, verify_sent_at = NOW() WHERE id = ?', [hash('sha256', $raw), $uid]);
    $link = abs_url('verify-email.php?u=' . $uid . '&t=' . $raw);
    $first = e(explode(' ', trim($u['name']))[0]);
    return send_mail($u['email'], 'Confirm your email address — ' . setting('site_name', '360 GLOBAL NETWORK LIMITED'),
        mail_layout('Confirm your email', '<p>Hi ' . $first . ',</p><p>Thank you for creating an account. Please confirm that this email address is yours to finish signing up. The link works for ' . VERIFY_HOURS . ' hours.</p>', 'Confirm my email', $link),
        "Hi " . explode(' ', trim($u['name']))[0] . ",\n\nConfirm your email to finish signing up (link valid for " . VERIFY_HOURS . " hours):\n$link\n");
}

/** True if a verification email may be sent now (one per minute per account). */
function verification_can_send(array $u): bool
{
    return empty($u['verify_sent_at']) || time() - strtotime($u['verify_sent_at']) >= 60;
}

/** Checks a verification link. Returns the user row on success, null otherwise. */
function verify_email_token(int $uid, string $token): ?array
{
    $u = row('SELECT * FROM users WHERE id = ?', [$uid]);
    if (!$u || $u['email_verified_at'] || !$u['verify_hash'] || !preg_match('/^[a-f0-9]{48}$/', $token)) return null;
    if (!hash_equals($u['verify_hash'], hash('sha256', $token))) return null;
    if (strtotime($u['verify_sent_at'] ?? '2000-01-01') < time() - VERIFY_HOURS * 3600) return null;
    q('UPDATE users SET email_verified_at = NOW(), verify_hash = NULL WHERE id = ?', [$uid]);
    return $u;
}

/* ---------- Password reset ---------- */

/** Emails a reset link if the address belongs to an account. Silent otherwise, so nobody can probe for accounts. */
function send_password_reset(string $email): void
{
    $u = row('SELECT id, name, email FROM users WHERE email = ?', [strtolower(trim($email))]);
    if (!$u) return;
    if ((int)val('SELECT COUNT(*) FROM password_resets WHERE user_id = ? AND created_at > (NOW() - INTERVAL 60 SECOND)', [$u['id']]) > 0) return;
    q('DELETE FROM password_resets WHERE user_id = ? AND (used_at IS NOT NULL OR expires_at < NOW())', [$u['id']]);
    $raw = bin2hex(random_bytes(24));
    q('INSERT INTO password_resets (user_id, token_hash, expires_at, ip) VALUES (?, ?, DATE_ADD(NOW(), INTERVAL ' . RESET_MINUTES . ' MINUTE), ?)',
        [$u['id'], hash('sha256', $raw), substr((string)($_SERVER['REMOTE_ADDR'] ?? ''), 0, 45)]);
    $link = abs_url('reset-password.php?u=' . (int)$u['id'] . '&t=' . $raw);
    $first = e(explode(' ', trim($u['name']))[0]);
    send_mail($u['email'], 'Reset your password — ' . setting('site_name', '360 GLOBAL NETWORK LIMITED'),
        mail_layout('Reset your password', '<p>Hi ' . $first . ',</p><p>We received a request to reset the password for this account. The link works for ' . RESET_MINUTES . ' minutes and can be used once.</p><p>If you did not ask for this, you can ignore this email. Your password stays the same.</p>', 'Choose a new password', $link),
        "Reset your password (link valid for " . RESET_MINUTES . " minutes):\n$link\n\nIf you did not ask for this, ignore this email.\n");
}

/** The reset row for a link, or null if it is wrong, used or expired. */
function reset_token_row(int $uid, string $token): ?array
{
    if (!preg_match('/^[a-f0-9]{48}$/', $token)) return null;
    $r = row('SELECT * FROM password_resets WHERE user_id = ? AND token_hash = ? AND used_at IS NULL AND expires_at > NOW()', [$uid, hash('sha256', $token)]);
    return $r ?: null;
}
