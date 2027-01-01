<?php
/* 360 GLOBAL NETWORK LIMITED — core bootstrap: config, database, session, helpers */
define('ROOT', dirname(__DIR__));

if (!file_exists(ROOT . '/config.php')) {
    $base = rtrim(dirname($_SERVER['SCRIPT_NAME'] ?? ''), '/\\');
    header('Location: ' . preg_replace('#/(admin|student)$#', '', $base) . '/install.php');
    exit;
}
require ROOT . '/config.php';

date_default_timezone_set(defined('APP_TIMEZONE') ? APP_TIMEZONE : 'Africa/Lagos');
error_reporting(E_ALL);
ini_set('display_errors', APP_DEBUG ? '1' : '0');

if (session_status() === PHP_SESSION_NONE) {
    session_set_cookie_params([
        'httponly' => true,
        'samesite' => 'Lax',
        'secure'   => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
    ]);
    session_name('techhub_sess');
    session_start();
}

/* ---------- Database ---------- */
function db(): PDO
{
    static $pdo = null;
    if ($pdo === null) {
        $pdo = new PDO(
            'mysql:host=' . DB_HOST . ';dbname=' . DB_NAME . ';charset=utf8mb4',
            DB_USER,
            DB_PASS,
            [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES => false,
            ]
        );
    }
    return $pdo;
}

function q(string $sql, array $params = []): PDOStatement
{
    $st = db()->prepare($sql);
    $st->execute($params);
    return $st;
}

function row(string $sql, array $params = []): ?array
{
    $r = q($sql, $params)->fetch();
    return $r ?: null;
}

function rows(string $sql, array $params = []): array
{
    return q($sql, $params)->fetchAll();
}

function val(string $sql, array $params = [])
{
    return q($sql, $params)->fetchColumn();
}

/* ---------- Output & URLs ---------- */
function e($s): string
{
    return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
}

function url(string $path = ''): string
{
    return BASE_URL . '/' . ltrim($path, '/');
}

function asset(string $path): string
{
    return url($path);
}

function redirect(string $path): void
{
    header('Location: ' . (preg_match('#^https?://#', $path) ? $path : url($path)));
    exit;
}

function money($n): string
{
    return (float)$n <= 0 ? 'Free' : setting('currency', '₦') . number_format((float)$n, 0);
}

function slugify(string $s): string
{
    $s = strtolower(trim(preg_replace('/[^A-Za-z0-9]+/', '-', $s), '-'));
    return $s !== '' ? $s : 'item-' . time();
}

function excerpt(string $html, int $len = 160): string
{
    $t = trim(preg_replace('/\s+/', ' ', strip_tags($html)));
    return mb_strlen($t) > $len ? mb_substr($t, 0, $len) . '…' : $t;
}

function img_src(?string $path, string $fallback = 'assets/img/placeholder.svg'): string
{
    return url($path ?: $fallback);
}

/** Turns a YouTube/Vimeo link into an embeddable URL. */
function embed_url(?string $u): ?string
{
    if (!$u) return null;
    if (preg_match('~(?:youtu\.be/|youtube\.com/(?:watch\?v=|embed/|shorts/))([\w-]{11})~', $u, $m)) {
        return 'https://www.youtube.com/embed/' . $m[1];
    }
    if (preg_match('~vimeo\.com/(\d+)~', $u, $m)) {
        return 'https://player.vimeo.com/video/' . $m[1];
    }
    return null;
}

/* ---------- Settings ---------- */
function setting(string $key, string $default = '', bool $reload = false): string
{
    static $cache = null;
    if ($reload) $cache = null;
    if ($cache === null) {
        $cache = [];
        try {
            foreach (rows('SELECT k, v FROM settings') as $r) $cache[$r['k']] = $r['v'];
        } catch (Throwable $e) {
        }
    }
    return isset($cache[$key]) && $cache[$key] !== '' ? $cache[$key] : $default;
}

/* ---------- CSRF ---------- */
function csrf_token(): string
{
    if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(32));
    return $_SESSION['csrf'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="csrf" value="' . csrf_token() . '">';
}

function csrf_check(): void
{
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        if (!hash_equals(csrf_token(), $_POST['csrf'] ?? '')) {
            http_response_code(419);
            exit('Your session expired. Please go back, refresh the page and try again.');
        }
    }
}

/* ---------- Flash messages ---------- */
function flash(string $msg, string $type = 'success'): void
{
    $_SESSION['flash'][] = [$type, $msg];
}

function show_flash(): string
{
    $out = '';
    foreach ($_SESSION['flash'] ?? [] as [$type, $msg]) {
        $out .= '<div class="alert alert-' . e($type) . '">' . e($msg) . '</div>';
    }
    unset($_SESSION['flash']);
    return $out;
}

/* ---------- Auth ---------- */
function current_user(): ?array
{
    static $u = false;
    if ($u === false) {
        $u = !empty($_SESSION['uid']) ? row('SELECT id, name, email, phone, role FROM users WHERE id = ?', [$_SESSION['uid']]) : null;
    }
    return $u;
}

function is_admin(): bool
{
    $u = current_user();
    return $u && in_array($u['role'], ['admin', 'instructor'], true);
}

function require_login(): array
{
    $u = current_user();
    if (!$u) {
        $_SESSION['after_login'] = $_SERVER['REQUEST_URI'] ?? '';
        flash('Please log in to continue.', 'info');
        redirect('login.php');
    }
    return $u;
}

function require_admin(): array
{
    $u = require_login();
    if (!is_admin()) {
        http_response_code(403);
        exit('Access denied.');
    }
    return $u;
}

function require_super_admin(): array
{
    $u = require_admin();
    if ($u['role'] !== 'admin') {
        http_response_code(403);
        exit('Only administrators can open this page.');
    }
    return $u;
}

function login_user(array $user): void
{
    session_regenerate_id(true);
    $_SESSION['uid'] = $user['id'];
}

/* ---------- Uploads ---------- */
/** Saves an uploaded image and returns its relative path, or null if none was sent. */
function upload_image(string $field, int $maxMb = 5, string $folder = '', ?array $fit = null): ?string
{
    if (empty($_FILES[$field]) || $_FILES[$field]['error'] === UPLOAD_ERR_NO_FILE) return null;
    $f = $_FILES[$field];
    if ($f['error'] === UPLOAD_ERR_INI_SIZE || $f['error'] === UPLOAD_ERR_FORM_SIZE) {
        throw new RuntimeException('That image is bigger than this server allows (' . ini_get('upload_max_filesize') . '). Choose a smaller image.');
    }
    if ($f['error'] !== UPLOAD_ERR_OK) throw new RuntimeException('Upload failed (code ' . $f['error'] . ').');
    if ($f['size'] > $maxMb * 1024 * 1024) throw new RuntimeException("Image must be under $maxMb MB.");
    $types = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp', 'image/gif' => 'gif'];
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($f['tmp_name']);
    if (!isset($types[$mime])) throw new RuntimeException('Only JPG, PNG, WEBP or GIF images are allowed.');
    $dir = 'uploads/' . ($folder !== '' ? $folder . '/' : '') . date('Y/m');
    if (!is_dir(ROOT . '/' . $dir)) mkdir(ROOT . '/' . $dir, 0755, true);
    $name = $dir . '/' . bin2hex(random_bytes(8)) . '.' . $types[$mime];
    if (!move_uploaded_file($f['tmp_name'], ROOT . '/' . $name)) throw new RuntimeException('Could not save the image.');
    if ($fit) fit_image(ROOT . '/' . $name, $mime, (int)$fit[0], (int)$fit[1]);
    return $name;
}

/** Crops an image to the given size from the middle ("cover"), so every thumbnail has the same shape. Skips if GD is missing. */
function fit_image(string $path, string $mime, int $w, int $h): void
{
    if (!function_exists('imagecreatetruecolor') || $mime === 'image/gif' || ($mime === 'image/webp' && !function_exists('imagewebp'))) return;
    $src = match ($mime) {
        'image/jpeg' => @imagecreatefromjpeg($path),
        'image/png' => @imagecreatefrompng($path),
        'image/webp' => function_exists('imagecreatefromwebp') ? @imagecreatefromwebp($path) : false,
        default => false,
    };
    if (!$src) return;
    $sw = imagesx($src);
    $sh = imagesy($src);
    if ($sw < 2 || $sh < 2) { imagedestroy($src); return; }
    // largest centred area of the picture with the target shape, shrunk to the target size (never enlarged)
    $ratio = $w / $h;
    if ($sw / $sh > $ratio) { $ch = $sh; $cw = (int)round($sh * $ratio); } else { $cw = $sw; $ch = (int)round($sw / $ratio); }
    $scale = min(1, $w / $cw);
    $ow = max(1, (int)round($cw * $scale));
    $oh = max(1, (int)round($ch * $scale));
    $dst = imagecreatetruecolor($ow, $oh);
    if ($mime === 'image/png' || $mime === 'image/webp') {
        imagealphablending($dst, false);
        imagesavealpha($dst, true);
    }
    imagecopyresampled($dst, $src, 0, 0, (int)(($sw - $cw) / 2), (int)(($sh - $ch) / 2), $ow, $oh, $cw, $ch);
    match ($mime) {
        'image/jpeg' => imagejpeg($dst, $path, 86),
        'image/png' => imagepng($dst, $path, 6),
        'image/webp' => imagewebp($dst, $path, 86),
    };
    imagedestroy($src);
    imagedestroy($dst);
}

/* ---------- LMS helpers ---------- */
function enrollment(int $uid, int $cid): ?array
{
    return row('SELECT * FROM enrollments WHERE user_id = ? AND course_id = ?', [$uid, $cid]);
}

/** Overall progress (0-100): lessons + required labs + module assessments. A finished course always shows 100. */
function course_progress(int $uid, int $cid): int
{
    $enr = enrollment($uid, $cid);
    if ($enr && $enr['status'] === 'completed') return 100;
    return course_flow($uid, $cid)['totals']['percent'];
}

function cert_code(array $enr): string
{
    return strtoupper('TH' . $enr['id'] . '-' . substr(hash('sha256', $enr['id'] . '|' . $enr['user_id'] . '|' . $enr['course_id'] . '|' . DB_PASS . DB_NAME), 0, 8));
}

function nav_pages(): array
{
    try {
        return rows('SELECT title, slug FROM pages WHERE is_published = 1 AND show_in_menu = 1 ORDER BY sort_order, id');
    } catch (Throwable $e) {
        return [];
    }
}

/* ---------- Learner registration & attendance helpers ---------- */
function learner_name(array $r): string
{
    return trim(strtoupper($r['surname']) . ', ' . $r['first_name'] . ' ' . ($r['other_names'] ?? ''));
}

function nigerian_states(): array
{
    return ['Abia', 'Adamawa', 'Akwa Ibom', 'Anambra', 'Bauchi', 'Bayelsa', 'Benue', 'Borno', 'Cross River', 'Delta', 'Ebonyi', 'Edo', 'Ekiti', 'Enugu', 'FCT Abuja', 'Gombe', 'Imo', 'Jigawa', 'Kaduna', 'Kano', 'Katsina', 'Kebbi', 'Kogi', 'Kwara', 'Lagos', 'Nasarawa', 'Niger', 'Ogun', 'Ondo', 'Osun', 'Oyo', 'Plateau', 'Rivers', 'Sokoto', 'Taraba', 'Yobe', 'Zamfara', 'Non-Nigerian'];
}

/**
 * Records a sign-in or sign-out for a learner today.
 * First scan of the day = sign in; a later scan (after the cooldown) = sign out.
 * Returns ['ok'=>bool, 'action'=>'in'|'out'|'already', 'message'=>string, ...]
 */
function clock_learner(int $regId, string $method = 'fingerprint', ?int $ts = null, ?string $mode = null): array
{
    // $mode: 'in' = sign in, 'out' = sign out, null = automatic (first scan in, a later scan out)
    $mode = in_array($mode, ['in', 'out'], true) ? $mode : null;
    $ts = ($ts && $ts <= time() + 60 && $ts > time() - 7 * 86400) ? min($ts, time()) : time();
    $r = row('SELECT id, reg_no, surname, first_name, other_names, skill_title, status, passport FROM learner_registrations WHERE id = ?', [$regId]);
    if (!$r) return ['ok' => false, 'message' => 'Learner not found.'];
    if ($r['status'] !== 'approved') return ['ok' => false, 'message' => 'Registration is not active (' . $r['status'] . ').'];
    $today = date('Y-m-d', $ts);
    $now = date('H:i:s', $ts);
    $att = row('SELECT * FROM attendance WHERE registration_id = ? AND att_date = ?', [$regId, $today]);
    $cool = max(1, (int)setting('attendance_cooldown', '30')) * 60;
    $base = ['ok' => true, 'name' => learner_name($r), 'reg_no' => $r['reg_no'], 'skill' => $r['skill_title'],
             'passport' => $r['passport'] ? url($r['passport']) : null, 'time' => date('g:i A', $ts)];

    if ($mode === 'in') {
        if (!$att) {
            q('INSERT INTO attendance (registration_id, att_date, time_in, method) VALUES (?,?,?,?)', [$regId, $today, $now, $method]);
            $late = $now > setting('late_after', '23:59') . ':00';
            return $base + ['action' => 'in', 'late' => $late, 'message' => 'Signed in' . ($late ? ' (late)' : '')];
        }
        if (!$att['time_out']) return $base + ['action' => 'already', 'message' => 'Already signed in at ' . date('g:i A', strtotime($today . ' ' . $att['time_in']))];
        q('UPDATE attendance SET time_out = NULL WHERE id = ?', [$att['id']]); // came back: signed in again
        return $base + ['action' => 'in', 'late' => false, 'message' => 'Signed in again'];
    }
    if ($mode === 'out') {
        if (!$att) return ['ok' => false, 'action' => 'none', 'name' => $base['name'], 'reg_no' => $base['reg_no'], 'message' => 'Not signed in today, so cannot sign out. Sign in first.'] + $base;
        if ($att['time_out']) return $base + ['action' => 'already', 'message' => 'Already signed out at ' . date('g:i A', strtotime($today . ' ' . $att['time_out']))];
        q('UPDATE attendance SET time_out = ? WHERE id = ?', [$now, $att['id']]);
        return $base + ['action' => 'out', 'message' => 'Signed out'];
    }

    if (!$att) {
        q('INSERT INTO attendance (registration_id, att_date, time_in, method) VALUES (?,?,?,?)', [$regId, $today, $now, $method]);
        $late = $now > setting('late_after', '23:59') . ':00';
        return $base + ['action' => 'in', 'late' => $late, 'message' => 'Signed in' . ($late ? ' (late)' : '')];
    }
    $last = strtotime($today . ' ' . ($att['time_out'] ?: $att['time_in']));
    if (abs($ts - $last) < $cool || $ts < $last) {
        return $base + ['action' => 'already', 'message' => ($att['time_out'] ? 'Already signed out' : 'Already signed in') . ' at ' . date('g:i A', $last)];
    }
    q('UPDATE attendance SET time_out = ? WHERE id = ?', [$now, $att['id']]);
    return $base + ['action' => 'out', 'message' => 'Signed out'];
}

/* ---------- Extra modules and automatic database upgrade ---------- */
require_once ROOT . '/includes/migrate.php';
require_once ROOT . '/includes/brand.php';
require_once ROOT . '/includes/learners.php';
require_once ROOT . '/includes/ai.php';
require_once ROOT . '/includes/labs.php';
require_once ROOT . '/includes/modules.php';
require_once ROOT . '/includes/accounts.php';
require_once ROOT . '/includes/starter.php';

if ((int)setting('schema_version', '0') < SCHEMA_VERSION) {
    try {
        run_migrations();
        setting('', '', true); // reload settings so new defaults are visible straight away
    } catch (Throwable $e) {
        error_log('360 GLOBAL NETWORK LIMITED migration failed: ' . $e->getMessage());
        if (APP_DEBUG) throw $e;
    }
}
