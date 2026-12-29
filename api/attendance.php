<?php
/**
 * Attendance API for the fingerprint station (DigitalPersona U.are.U 4500).
 * Auth: send the key from Admin → Attendance → Scanner setup in the "X-Api-Key" header.
 *
 *  GET  ?action=ping                         → connection test
 *  GET  ?action=learners                     → approved learners (for the Enrol tab)
 *  GET  ?action=templates                    → enrolled fingerprint templates (FMD XML) of approved learners
 *  POST ?action=enroll   {registration_id, finger, fmd}
 *  POST ?action=clock    {registration_id, scanned_at?} → sign in / out after a fingerprint match
 *                        (scanned_at = unix time, used when the station sends scans queued while offline)
 *  POST ?action=clock_regno {reg_no}         → sign in / sign out by registration number (fallback)
 *  Both clock actions accept "mode": "in" (sign in), "out" (sign out) or "auto" (default: first scan in, later scan out).
 *  GET  ?action=learners also returns each learner's state today: state = in | out | none, time_in, time_out.
 * POST bodies may be JSON or form-encoded.
 */
require dirname(__DIR__) . '/includes/bootstrap.php';
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

function out(array $data, int $code = 200): void
{
    http_response_code($code);
    echo json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    exit;
}

$key = setting('attendance_api_key');
$sent = $_SERVER['HTTP_X_API_KEY'] ?? '';
if ($key === '' || !hash_equals($key, $sent)) out(['ok' => false, 'message' => 'Invalid API key.'], 401);

$in = $_POST;
if (str_starts_with($_SERVER['CONTENT_TYPE'] ?? '', 'application/json')) {
    $in = json_decode(file_get_contents('php://input'), true) ?: [];
}
$action = $_GET['action'] ?? '';
$isPost = $_SERVER['REQUEST_METHOD'] === 'POST';

try {
    switch ($action) {
        case 'ping':
            out(['ok' => true, 'site' => setting('site_name'), 'server_time' => date('c')]);

        case 'learners':
            $list = rows("SELECT r.id, r.reg_no, r.surname, r.first_name, r.other_names, r.skill_title,
                            (SELECT GROUP_CONCAT(f.finger SEPARATOR ', ') FROM learner_fingerprints f WHERE f.registration_id = r.id) AS fingers,
                            a.time_in, a.time_out
                          FROM learner_registrations r LEFT JOIN attendance a ON a.registration_id = r.id AND a.att_date = CURDATE()
                          WHERE r.status = 'approved' ORDER BY r.surname, r.first_name");
            out(['ok' => true, 'learners' => array_map(fn($r) => [
                'id' => (int)$r['id'], 'reg_no' => $r['reg_no'], 'name' => learner_name($r),
                'skill' => $r['skill_title'], 'fingers' => $r['fingers'] ?? '',
                'state' => !$r['time_in'] ? 'none' : ($r['time_out'] ? 'out' : 'in'),
                'time_in' => $r['time_in'] ? date('g:i A', strtotime($r['time_in'])) : '',
                'time_out' => $r['time_out'] ? date('g:i A', strtotime($r['time_out'])) : '',
            ], $list)]);

        case 'templates':
            $list = rows("SELECT f.id, f.registration_id, f.finger, f.fmd FROM learner_fingerprints f
                          JOIN learner_registrations r ON r.id = f.registration_id WHERE r.status = 'approved' ORDER BY f.id");
            out(['ok' => true, 'count' => count($list), 'templates' => array_map(fn($t) => [
                'id' => (int)$t['id'], 'registration_id' => (int)$t['registration_id'], 'finger' => $t['finger'], 'fmd' => $t['fmd'],
            ], $list)]);

        case 'enroll':
            if (!$isPost) out(['ok' => false, 'message' => 'Use POST.'], 405);
            $rid = (int)($in['registration_id'] ?? 0);
            $finger = mb_substr(trim((string)($in['finger'] ?? 'Right index')), 0, 30) ?: 'Right index';
            $fmd = trim((string)($in['fmd'] ?? ''));
            if (!val("SELECT id FROM learner_registrations WHERE id = ? AND status = 'approved'", [$rid])) out(['ok' => false, 'message' => 'Learner not found or not approved.'], 404);
            if ($fmd === '' || strlen($fmd) > 200000) out(['ok' => false, 'message' => 'Missing or invalid fingerprint template.'], 422);
            q('INSERT INTO learner_fingerprints (registration_id, finger, fmd) VALUES (?,?,?) ON DUPLICATE KEY UPDATE fmd = VALUES(fmd), created_at = NOW()', [$rid, $finger, $fmd]);
            out(['ok' => true, 'message' => 'Fingerprint enrolled.']);

        case 'clock':
            if (!$isPost) out(['ok' => false, 'message' => 'Use POST.'], 405);
            out(clock_learner((int)($in['registration_id'] ?? 0), ($in['method'] ?? '') === 'manual' ? 'manual' : 'fingerprint', isset($in['scanned_at']) ? (int)$in['scanned_at'] : null, $in['mode'] ?? null));

        case 'clock_regno':
            if (!$isPost) out(['ok' => false, 'message' => 'Use POST.'], 405);
            $rid = (int)val('SELECT id FROM learner_registrations WHERE reg_no = ?', [strtoupper(trim((string)($in['reg_no'] ?? '')))]);
            if (!$rid) out(['ok' => false, 'message' => 'Registration number not found.'], 404);
            out(clock_learner($rid, 'reg_no', null, $in['mode'] ?? null));

        default:
            out(['ok' => false, 'message' => 'Unknown action.'], 400);
    }
} catch (Throwable $e) {
    out(['ok' => false, 'message' => APP_DEBUG ? $e->getMessage() : 'Server error.'], 500);
}
