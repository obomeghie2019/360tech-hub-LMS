<?php
require dirname(__DIR__) . '/includes/bootstrap.php';
$me = require_admin();
$tab = in_array($_GET['tab'] ?? '', ['register', 'report', 'station'], true) ? $_GET['tab'] : 'register';
$date = preg_match('/^\d{4}-\d{2}-\d{2}$/', $_GET['date'] ?? '') ? $_GET['date'] : date('Y-m-d');
$skill = (int)($_GET['skill'] ?? 0);
$skills = rows('SELECT id, title FROM tech_skills ORDER BY sort_order, title');
$late = setting('late_after', '09:15');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $act = $_POST['action'] ?? '';
    if ($act === 'regen_key' && $me['role'] === 'admin') {
        q("INSERT INTO settings (k, v) VALUES ('attendance_api_key', ?) ON DUPLICATE KEY UPDATE v = VALUES(v)", [bin2hex(random_bytes(20))]);
        flash('New API key created. Update it in the Attendance Station app settings.');
        redirect('admin/attendance.php?tab=station');
    }
    if ($act === 'station_settings' && $me['role'] === 'admin') {
        foreach (['attendance_cooldown' => '/^\d{1,3}$/', 'late_after' => '/^\d{2}:\d{2}$/'] as $k => $re) {
            if (preg_match($re, $_POST[$k] ?? '')) q('INSERT INTO settings (k, v) VALUES (?, ?) ON DUPLICATE KEY UPDATE v = VALUES(v)', [$k, $_POST[$k]]);
        }
        flash('Attendance settings saved.');
        redirect('admin/attendance.php?tab=station');
    }
    $rid = (int)($_POST['rid'] ?? 0);
    $d = preg_match('/^\d{4}-\d{2}-\d{2}$/', $_POST['date'] ?? '') ? $_POST['date'] : date('Y-m-d');
    $tm = preg_match('/^\d{2}:\d{2}$/', $_POST['time'] ?? '') ? $_POST['time'] . ':00' : date('H:i:s');
    if ($rid && val('SELECT id FROM learner_registrations WHERE id = ?', [$rid])) {
        if ($act === 'in') {
            q("INSERT INTO attendance (registration_id, att_date, time_in, method, note) VALUES (?,?,?, 'manual', ?) ON DUPLICATE KEY UPDATE time_in = VALUES(time_in), method = 'manual', note = VALUES(note)", [$rid, $d, $tm, 'Marked by ' . $me['name']]);
        } elseif ($act === 'out') {
            q("INSERT INTO attendance (registration_id, att_date, time_in, time_out, method, note) VALUES (?,?,?,?, 'manual', ?) ON DUPLICATE KEY UPDATE time_out = VALUES(time_out)", [$rid, $d, $tm, $tm, 'Marked by ' . $me['name']]);
        } elseif ($act === 'clear') {
            q('DELETE FROM attendance WHERE registration_id = ? AND att_date = ?', [$rid, $d]);
        }
        flash('Attendance updated.');
    }
    redirect('admin/attendance.php?' . http_build_query(['date' => $d, 'skill' => $skill ?: null]));
}

$title = 'Attendance';
$nav = 'attendance';

/* ---------- Report data (also used for CSV) ---------- */
if ($tab === 'report') {
    $from = preg_match('/^\d{4}-\d{2}-\d{2}$/', $_GET['from'] ?? '') ? $_GET['from'] : date('Y-m-01');
    $to = preg_match('/^\d{4}-\d{2}-\d{2}$/', $_GET['to'] ?? '') ? $_GET['to'] : date('Y-m-d');
    $s = trim($_GET['q'] ?? '');
    $classDays = (int)val('SELECT COUNT(DISTINCT att_date) FROM attendance WHERE att_date BETWEEN ? AND ?', [$from, $to]);
    $where = "r.status IN ('approved','graduated')";
    $params = [$from, $to, $late . ':00'];
    if ($skill) { $where .= ' AND r.skill_id = ?'; $params[] = $skill; }
    if ($s !== '') { $where .= ' AND (r.reg_no LIKE ? OR r.surname LIKE ? OR r.first_name LIKE ?)'; array_push($params, "%$s%", "%$s%", "%$s%"); }
    $report = rows("SELECT r.id, r.reg_no, r.surname, r.first_name, r.other_names, r.skill_title,
                      COUNT(a.id) AS present, SUM(a.time_in > ?) AS late_days
                    FROM learner_registrations r
                    LEFT JOIN attendance a ON a.registration_id = r.id AND a.att_date BETWEEN ? AND ?
                    WHERE $where GROUP BY r.id ORDER BY r.skill_title, r.surname", array_merge([$late . ':00', $from, $to], array_slice($params, 3)));
    if (isset($_GET['export'])) {
        header('Content-Type: text/csv; charset=utf-8');
        header("Content-Disposition: attachment; filename=\"attendance-$from-to-$to.csv\"");
        $out = fopen('php://output', 'w');
        fputcsv($out, ['Reg no', 'Name', 'Tech skill', 'Days present', 'Class days', 'Attendance %', 'Late days']);
        foreach ($report as $r) fputcsv($out, [$r['reg_no'], learner_name($r), $r['skill_title'], $r['present'], $classDays, $classDays ? round($r['present'] / $classDays * 100) : 0, (int)$r['late_days']]);
        if (!empty($_GET['detail'])) {
            fputcsv($out, []);
            fputcsv($out, ['Date', 'Reg no', 'Name', 'Time in', 'Time out', 'Method']);
            foreach (rows('SELECT a.*, r.reg_no, r.surname, r.first_name, r.other_names FROM attendance a JOIN learner_registrations r ON r.id = a.registration_id WHERE a.att_date BETWEEN ? AND ? ORDER BY a.att_date, a.time_in', [$from, $to]) as $a)
                fputcsv($out, [$a['att_date'], $a['reg_no'], learner_name($a), $a['time_in'], $a['time_out'], $a['method']]);
        }
        exit;
    }
}

require __DIR__ . '/_top.php';
?>
<div class="toolbar">
  <div class="tabs">
    <a class="<?= $tab === 'register' ? 'on' : '' ?>" href="?tab=register"><i class="bi bi-calendar-check"></i> Daily register</a>
    <a class="<?= $tab === 'report' ? 'on' : '' ?>" href="?tab=report"><i class="bi bi-bar-chart"></i> Reports</a>
    <a class="<?= $tab === 'station' ? 'on' : '' ?>" href="?tab=station"><i class="bi bi-fingerprint"></i> Scanner setup</a>
  </div>
  <a class="btn btn-primary" href="<?= url('admin/attendance-live.php') ?>" target="_blank"><i class="bi bi-display"></i> Live screen</a>
</div>

<?php if ($tab === 'register'):
    $where = "r.status = 'approved'";
    $params = [$date];
    if ($skill) { $where .= ' AND r.skill_id = ?'; $params[] = $skill; }
    $list = rows("SELECT r.id, r.reg_no, r.surname, r.first_name, r.other_names, r.skill_title, r.passport, a.time_in, a.time_out, a.method,
                    (SELECT COUNT(*) FROM learner_fingerprints f WHERE f.registration_id = r.id) AS fps
                  FROM learner_registrations r LEFT JOIN attendance a ON a.registration_id = r.id AND a.att_date = ?
                  WHERE $where ORDER BY a.time_in IS NULL, a.time_in, r.surname", $params);
    $present = count(array_filter($list, fn($r) => $r['time_in']));
    $lateN = count(array_filter($list, fn($r) => $r['time_in'] && $r['time_in'] > $late . ':00'));
    $noFp = count(array_filter($list, fn($r) => !$r['fps']));
?>
  <div class="att-summary">
    <div class="stat"><i class="bi bi-people"></i><strong><?= count($list) ?></strong><span>Active learners</span></div>
    <div class="stat"><i class="bi bi-check2-circle"></i><strong><?= $present ?></strong><span>Present</span></div>
    <div class="stat"><i class="bi bi-x-circle"></i><strong><?= count($list) - $present ?></strong><span>Absent</span></div>
    <div class="stat"><i class="bi bi-alarm"></i><strong><?= $lateN ?></strong><span>Late (after <?= e(date('g:i A', strtotime($late))) ?>)</span></div>
    <div class="stat"><i class="bi bi-fingerprint"></i><strong><?= $noFp ?></strong><span>Without fingerprint</span></div>
  </div>
  <div class="card">
    <form method="get" class="search-inline wide" style="margin-bottom:1rem">
      <input type="hidden" name="tab" value="register">
      <input type="date" name="date" value="<?= e($date) ?>" max="<?= date('Y-m-d') ?>" onchange="this.form.submit()">
      <select name="skill" onchange="this.form.submit()"><option value="0">All tech skills</option><?php foreach ($skills as $k): ?><option value="<?= (int)$k['id'] ?>" <?= $skill == $k['id'] ? 'selected' : '' ?>><?= e($k['title']) ?></option><?php endforeach; ?></select>
      <input type="time" id="manualTime" value="<?= $date === date('Y-m-d') ? date('H:i') : '08:00' ?>" title="Time used for manual entries">
    </form>
    <?php if (!$list): ?><p class="muted">No approved learners<?= $skill ? ' for this tech skill' : '' ?>. Approve registrations under <a href="<?= url('admin/learners.php') ?>">Learner Registrations</a>.</p><?php else: ?>
    <div class="table-wrap"><table class="table">
      <tr><th>Learner</th><th>Tech skill</th><th>Time in</th><th>Time out</th><th>Status</th><th class="right">Manual</th></tr>
      <?php foreach ($list as $r):
        $st = !$r['time_in'] ? 'absent' : ($r['time_in'] > $late . ':00' ? 'late' : 'present'); ?>
        <tr>
          <td><div class="learner-cell">
            <?php if ($r['passport']): ?><img class="thumb-sm" src="<?= e(img_src($r['passport'])) ?>" alt=""><?php else: ?><span class="thumb-sm"><i class="bi bi-person"></i></span><?php endif; ?>
            <div><a href="<?= url('admin/learners.php?id=' . $r['id']) ?>"><strong><?= e(learner_name($r)) ?></strong></a><br><small><?= e($r['reg_no']) ?> <?= $r['fps'] ? '' : '· <span class="fp-badge fp-no">no fingerprint</span>' ?></small></div>
          </div></td>
          <td><small><?= e($r['skill_title']) ?></small></td>
          <td><?= $r['time_in'] ? e(date('g:i A', strtotime($r['time_in']))) : '—' ?><?= $r['method'] && $r['method'] !== 'fingerprint' ? '<br><small>' . e($r['method']) . '</small>' : '' ?></td>
          <td><?= $r['time_out'] ? e(date('g:i A', strtotime($r['time_out']))) : '—' ?></td>
          <td><span class="tag status-<?= $st ?>"><?= ucfirst($st) ?></span></td>
          <td class="right nowrap">
            <form method="post" class="inline manual-form"><?= csrf_field() ?><input type="hidden" name="rid" value="<?= (int)$r['id'] ?>"><input type="hidden" name="date" value="<?= e($date) ?>"><input type="hidden" name="time">
              <?php if (!$r['time_in']): ?><button class="btn btn-xs btn-primary" name="action" value="in">Mark in</button>
              <?php else: ?>
                <?php if (!$r['time_out']): ?><button class="btn btn-xs btn-ghost-dark" name="action" value="out">Sign out</button><?php endif; ?>
                <button class="btn btn-xs btn-danger" name="action" value="clear" onclick="return confirm('Clear this attendance record?')" title="Clear"><i class="bi bi-x-lg"></i></button>
              <?php endif; ?>
            </form>
          </td>
        </tr>
      <?php endforeach; ?>
    </table></div>
    <?php endif; ?>
  </div>
  <script>
    document.querySelectorAll('.manual-form').forEach(function (f) {
      f.addEventListener('submit', function () { f.time.value = document.getElementById('manualTime').value; });
    });
  </script>

<?php elseif ($tab === 'report'): ?>
  <div class="card">
    <form method="get" class="search-inline wide" style="margin-bottom:1rem;flex-wrap:wrap">
      <input type="hidden" name="tab" value="report">
      <label class="small">From <input type="date" name="from" value="<?= e($from) ?>"></label>
      <label class="small">To <input type="date" name="to" value="<?= e($to) ?>"></label>
      <select name="skill"><option value="0">All tech skills</option><?php foreach ($skills as $k): ?><option value="<?= (int)$k['id'] ?>" <?= $skill == $k['id'] ? 'selected' : '' ?>><?= e($k['title']) ?></option><?php endforeach; ?></select>
      <input name="q" value="<?= e($s) ?>" placeholder="Reg no or name">
      <button class="btn btn-primary">Show</button>
    </form>
    <p class="small muted"><?= $classDays ?> class day<?= $classDays === 1 ? '' : 's' ?> recorded between <?= e(date('j M Y', strtotime($from))) ?> and <?= e(date('j M Y', strtotime($to))) ?> (days on which anyone signed in).
      <a href="?<?= e(http_build_query(array_merge($_GET, ['tab' => 'report', 'from' => $from, 'to' => $to, 'export' => 1]))) ?>">Download summary CSV</a> ·
      <a href="?<?= e(http_build_query(array_merge($_GET, ['tab' => 'report', 'from' => $from, 'to' => $to, 'export' => 1, 'detail' => 1]))) ?>">CSV with daily records</a></p>
    <div class="table-wrap"><table class="table">
      <tr><th>Learner</th><th>Tech skill</th><th>Present</th><th>Attendance</th><th>Late days</th></tr>
      <?php foreach ($report as $r): $pct = $classDays ? (int)round($r['present'] / $classDays * 100) : 0; ?>
        <tr>
          <td><a href="<?= url('admin/learners.php?id=' . $r['id']) ?>"><strong><?= e(learner_name($r)) ?></strong></a><br><small><?= e($r['reg_no']) ?></small></td>
          <td><small><?= e($r['skill_title']) ?></small></td>
          <td><?= (int)$r['present'] ?> / <?= $classDays ?></td>
          <td><div class="progress sm"><span style="width:<?= $pct ?>%;<?= $pct < 75 ? 'background:var(--warn)' : '' ?>"></span></div><small><?= $pct ?>%</small></td>
          <td><?= (int)$r['late_days'] ?></td>
        </tr>
      <?php endforeach; ?>
      <?php if (!$report): ?><tr><td colspan="5" class="muted">No learners match.</td></tr><?php endif; ?>
    </table></div>
  </div>

<?php else:
    $apiUrl = (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off' ? 'https' : 'http') . '://' . ($_SERVER['HTTP_HOST'] ?? 'localhost') . url('api/attendance.php');
    $enrolled = (int)val('SELECT COUNT(DISTINCT registration_id) FROM learner_fingerprints');
    $active = (int)val("SELECT COUNT(*) FROM learner_registrations WHERE status = 'approved'");
?>
  <div class="admin-grid">
    <section class="card">
      <h2><i class="bi bi-fingerprint"></i> DigitalPersona U.are.U 4500 setup</h2>
      <p><strong><?= $enrolled ?></strong> of <strong><?= $active ?></strong> active learners have a fingerprint enrolled.</p>
      <ol class="steps">
        <li>On the Windows PC at the entrance, plug in the U.are.U 4500 and install the <strong>DigitalPersona U.are.U SDK / runtime</strong> (it includes the reader driver and <code>DPUruNet.dll</code>).</li>
        <li>Build the <strong>360 Attendance Station</strong> app from the <code>attendance-station/</code> folder in the website package (see its README — Visual Studio 2019+ or the .NET SDK).</li>
        <li>Open the app → <em>Settings</em> and enter the API URL and API key below.</li>
        <li><em>Enrol</em> tab: search the learner's registration number, choose the finger, and scan it 4 times.</li>
        <li><em>Attendance</em> tab: leave the app running. Learners scan once to sign in and again later to sign out.</li>
      </ol>
      <p class="small muted">No scanner on a given day? Use <a href="<?= url('admin/attendance-live.php') ?>">the live screen</a> to sign learners in with their registration number, or mark them on the daily register.</p>
    </section>
    <section class="card">
      <h2>Station connection</h2>
      <div class="form">
        <label>API URL<div class="api-key"><?= e($apiUrl) ?></div></label>
        <?php if ($me['role'] === 'admin'): ?>
          <label>API key<div class="api-key"><?= e(setting('attendance_api_key') ?: '— not set: click Generate —') ?></div></label>
          <form method="post" onsubmit="return confirm('Create a new key? Stations using the old key will stop working until updated.')"><?= csrf_field() ?><button class="btn btn-outline btn-sm" name="action" value="regen_key"><i class="bi bi-arrow-repeat"></i> <?= setting('attendance_api_key') ? 'Regenerate' : 'Generate' ?> key</button></form>
        <?php else: ?><p class="muted small">Ask an administrator for the API key.</p><?php endif; ?>
      </div>
      <?php if ($me['role'] === 'admin'): ?>
      <h2 style="margin-top:1.5rem">Rules</h2>
      <form method="post" class="form"><?= csrf_field() ?><input type="hidden" name="action" value="station_settings">
        <label>Late after (time)<input type="time" name="late_after" value="<?= e($late) ?>"></label>
        <label>Minutes before a second scan counts as sign-out<input type="number" min="1" max="600" name="attendance_cooldown" value="<?= e(setting('attendance_cooldown', '30')) ?>"></label>
        <button class="btn btn-primary btn-sm">Save rules</button>
      </form>
      <?php endif; ?>
    </section>
  </div>
<?php endif;
require __DIR__ . '/_bottom.php';
