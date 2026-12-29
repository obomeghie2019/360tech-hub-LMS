<?php
/* Learner registration helpers: instalment payments and online-only certificates */

/* ---------- Instalments ---------- */

/** Share of the fee due in the first instalment (default 70, so the second is 30). */
function first_installment_percent(): float
{
    $p = (float)setting('installment_first_percent', '70');
    return ($p > 0 && $p < 100) ? $p : 70.0;
}

/** Splits a fee into [first, second]. The second takes the remainder so the two always add up. */
function installment_split(float $amount): array
{
    $first = round($amount * first_installment_percent() / 100, 2);
    return [$first, round($amount - $first, 2)];
}

function reg_payments(int $regId): array
{
    return rows('SELECT * FROM learner_payments WHERE registration_id = ? ORDER BY paid_on, id', [$regId]);
}

/** Keeps learner_registrations.amount_paid equal to the sum of recorded payments. */
function reg_sync_paid(int $regId): float
{
    $sum = (float)val('SELECT COALESCE(SUM(amount), 0) FROM learner_payments WHERE registration_id = ?', [$regId]);
    q('UPDATE learner_registrations SET amount_paid = ? WHERE id = ?', [$sum, $regId]);
    return $sum;
}

/**
 * The payment schedule of a registration: one row for "full", two rows for "installment".
 * Each row: no, label, percent, due, paid, balance, status (paid|part|unpaid).
 */
function reg_schedule(array $r): array
{
    $amount = (float)$r['amount'];
    $paidBy = [];
    foreach (reg_payments((int)$r['id']) as $p) $paidBy[(int)$p['installment']] = ($paidBy[(int)$p['installment']] ?? 0) + (float)$p['amount'];

    if (($r['payment_plan'] ?? 'full') === 'installment' && $amount > 0) {
        [$a, $b] = installment_split($amount);
        $pct = first_installment_percent();
        $plan = [[1, 'First installment', $pct, $a], [2, 'Second installment', 100 - $pct, $b]];
    } else {
        $plan = [[1, 'Full payment', 100, $amount]];
    }
    $out = [];
    foreach ($plan as [$no, $label, $pct, $due]) {
        $paid = $paidBy[$no] ?? 0.0;
        $out[] = [
            'no' => $no, 'label' => $label, 'percent' => $pct, 'due' => $due, 'paid' => $paid,
            'balance' => max(0, round($due - $paid, 2)),
            'status' => $due > 0 && $paid >= $due ? 'paid' : ($paid > 0 ? 'part' : 'unpaid'),
        ];
    }
    return $out;
}

function fmt_money($n): string
{
    $n = (float)$n;
    return setting('currency', '₦') . number_format($n, fmod($n, 1.0) == 0.0 ? 0 : 2);
}

/* ---------- Online-only certificates ---------- */

/** The training mode that counts as "online" in the registration form. */
const ONLINE_SCHEDULE = 'Online';
const LEARNING_MODES = ['Weekday (Morning)', 'Weekday (Afternoon)', 'Weekend', 'Online'];

/**
 * Registrations that belong to an LMS user: linked by the admin, or matched by email or phone.
 * Rejected registrations are ignored.
 */
function registrations_for_user(array $user): array
{
    static $cache = [];
    $uid = (int)$user['id'];
    if (isset($cache[$uid])) return $cache[$uid];
    $email = strtolower(trim((string)($user['email'] ?? '')));
    $digits = substr(preg_replace('/\D/', '', (string)($user['phone'] ?? '')), -10);
    $where = ['r.user_id = ?'];
    $params = [$uid];
    if ($email !== '') { $where[] = 'LOWER(r.email) = ?'; $params[] = $email; }
    if (strlen($digits) >= 9) {
        $where[] = "RIGHT(REPLACE(REPLACE(REPLACE(REPLACE(r.phone, ' ', ''), '-', ''), '+', ''), '(', ''), 10) = ?";
        $params[] = $digits;
    }
    return $cache[$uid] = rows("SELECT r.* FROM learner_registrations r WHERE r.status <> 'rejected' AND (" . implode(' OR ', $where) . ') ORDER BY r.id DESC', $params);
}

/**
 * Why this user cannot finish a course or get a certificate, or null if they can.
 * Only learners who registered for Online training may. People with no registration (self-signed-up
 * online students) and staff are not blocked.
 */
/** Offline (physical class) learners may get a certificate for this course? Set in Admin → Certificate setup. */
function offline_cert_allowed(?int $cid): bool
{
    $mode = setting('offline_cert_mode', 'course');
    if ($mode === 'all') return true;
    if ($mode === 'off' || !$cid) return false;
    return (int)val('SELECT offline_certificate FROM courses WHERE id = ?', [$cid]) === 1;
}

/** Why this learner cannot finish a course / get its certificate, or null if they can. Staff and online learners always can. */
function certificate_block_reason(array $user, ?int $cid = null): ?string
{
    if (in_array($user['role'] ?? '', ['admin', 'instructor'], true)) return null;
    $regs = registrations_for_user($user);
    if (!$regs) return null;
    foreach ($regs as $r) if (($r['schedule'] ?? '') === ONLINE_SCHEDULE) return null;
    if (offline_cert_allowed($cid)) return null;
    $mode = $regs[0]['schedule'] ?: 'physical classes';
    return 'Certificates for this course are issued to learners who train Online. Your registration (' . $regs[0]['reg_no'] . ') is for ' . $mode . '. '
        . 'You can still study the lessons and do the tasks and labs. To change your learning mode, ask the hub.';
}

/** The "Certificate" line on a registration slip. */
function reg_certificate_text(array $r): string
{
    if (($r['schedule'] ?? '') === ONLINE_SCHEDULE) return 'Eligible (online)';
    return match (setting('offline_cert_mode', 'course')) {
        'all' => 'Eligible on course completion',
        'off' => 'Not issued (physical classes)',
        default => 'Issued for selected courses',
    };
}

function can_finish_course(array $user, ?int $cid = null): bool
{
    return certificate_block_reason($user, $cid) === null;
}

/** Switches a registration between Online and a physical class, and records it. */
function switch_learning_mode(array $reg, string $to, ?int $by, string $note = '', string $status = 'done'): void
{
    if (!in_array($to, LEARNING_MODES, true) || $to === $reg['schedule']) return;
    q('UPDATE learner_registrations SET schedule = ? WHERE id = ?', [$to, $reg['id']]);
    q("INSERT INTO mode_changes (registration_id, from_mode, to_mode, status, decided_by, note) VALUES (?,?,?,?,?,?)", [$reg['id'], $reg['schedule'], $to, $status, $by, mb_substr($note, 0, 300)]);
}

/**
 * Every tech skill is also a course (courses.skill_id), so it shows on the homepage, the Courses page
 * and in the instructor's course list. Title, price, duration and "open" follow the tech skill; thumbnail,
 * modules and the rest are the instructor's. Returns how many courses were created.
 */
function sync_skill_courses(?int $onlyId = null): int
{
    $made = 0;
    $skills = $onlyId ? rows('SELECT * FROM tech_skills WHERE id = ?', [$onlyId]) : rows('SELECT * FROM tech_skills ORDER BY id');
    foreach ($skills as $s) {
        $c = row('SELECT id FROM courses WHERE skill_id = ?', [$s['id']]);
        if (!$c) $c = row('SELECT id FROM courses WHERE skill_id IS NULL AND LOWER(title) = LOWER(?) LIMIT 1', [$s['title']]);
        $summary = mb_substr(trim(strip_tags((string)$s['description'])), 0, 300);
        if ($c) {
            q('UPDATE courses SET skill_id = ?, title = ?, price = ?, duration = ?, is_published = ? WHERE id = ?',
                [$s['id'], $s['title'], $s['amount'], $s['duration'], (int)$s['is_active'], $c['id']]);
            q("UPDATE courses SET summary = ? WHERE id = ? AND (summary IS NULL OR summary = '')", [$summary, $c['id']]);
            continue;
        }
        $base = slugify($s['title']) ?: 'course';
        $slug = $base; $n = 2;
        while (val('SELECT COUNT(*) FROM courses WHERE slug = ?', [$slug])) $slug = $base . '-' . $n++;
        $desc = '<p>' . e((string)$s['description']) . '</p>' . (trim((string)$s['prerequisites']) !== '' ? '<p><strong>Prerequisites:</strong> ' . e($s['prerequisites']) . '</p>' : '');
        q("INSERT INTO courses (title, slug, category, level, duration, price, summary, description, is_published, sort_order, skill_id) VALUES (?,?,?,?,?,?,?,?,?,?,?)",
            [$s['title'], $slug, 'Tech Skills', 'Beginner', $s['duration'], $s['amount'], $summary, $desc, (int)$s['is_active'], 100 + (int)$s['sort_order'], $s['id']]);
        $made++;
    }
    return $made;
}

/** Percent of the fee a registration has paid (free skills count as 100). */
function reg_paid_percent(array $r): float
{
    $amt = (float)$r['amount'];
    return $amt <= 0 ? 100.0 : min(100.0, round((float)$r['amount_paid'] / $amt * 100, 1));
}

const LMS_MIN_PERCENT = 50;

/** A readable random password with no look-alike characters. */
function generate_password(int $len = 10): string
{
    $chars = 'abcdefghjkmnpqrstuvwxyzABCDEFGHJKMNPQRSTUVWXYZ23456789';
    $out = '';
    for ($i = 0; $i < $len; $i++) $out .= $chars[random_int(0, strlen($chars) - 1)];
    return $out;
}
