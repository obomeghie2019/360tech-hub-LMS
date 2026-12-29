<?php
/* Full-screen live attendance display + registration-number sign-in (for a monitor/TV at the entrance). */
require dirname(__DIR__) . '/includes/bootstrap.php';
$me = require_admin();

if (isset($_GET['feed'])) { // JSON polled by this page
    header('Content-Type: application/json');
    $since = (int)($_GET['since'] ?? 0);
    $feed = rows("SELECT a.id, a.time_in, a.time_out, a.method, r.reg_no, r.surname, r.first_name, r.other_names, r.skill_title, r.passport,
                    GREATEST(a.time_in, COALESCE(a.time_out, a.time_in)) AS last_t
                  FROM attendance a JOIN learner_registrations r ON r.id = a.registration_id
                  WHERE a.att_date = ? ORDER BY last_t DESC LIMIT 12", [date('Y-m-d')]);
    $present = (int)val('SELECT COUNT(*) FROM attendance WHERE att_date = ?', [date('Y-m-d')]);
    echo json_encode(['present' => $present, 'feed' => array_map(fn($f) => [
        'key' => $f['id'] . '-' . $f['last_t'], 'name' => learner_name($f), 'reg_no' => $f['reg_no'], 'skill' => $f['skill_title'],
        'passport' => $f['passport'] ? url($f['passport']) : null, 'action' => $f['time_out'] ? 'out' : 'in',
        'time' => date('g:i A', strtotime($f['last_t'])),
    ], $feed)]);
    exit;
}
if ($_SERVER['REQUEST_METHOD'] === 'POST') { // reg-no sign-in from this screen
    csrf_check();
    header('Content-Type: application/json');
    $rid = (int)val('SELECT id FROM learner_registrations WHERE reg_no = ?', [strtoupper(trim($_POST['reg_no'] ?? ''))]);
    echo json_encode($rid ? clock_learner($rid, 'reg_no') : ['ok' => false, 'message' => 'Registration number not found.']);
    exit;
}
?><!doctype html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<link rel="icon" href="<?= e(logo_mark_url()) ?>" type="image/png">
<title>Live attendance — <?= e(setting('site_name')) ?></title>
<link href="https://fonts.googleapis.com/css2?family=Sora:wght@600;700;800&family=DM+Sans:wght@400;500;700&display=swap" rel="stylesheet">
<link rel="stylesheet" href="<?= asset('assets/vendor/bootstrap-icons/bootstrap-icons.min.css') ?>">
<link rel="stylesheet" href="<?= asset('assets/css/style.css') ?>">
</head><body>
<?= preloader() ?>
<div class="kiosk">
  <header>
    <a class="brand brand-light" href="<?= url('admin/attendance.php') ?>"><img class="brand-mark" src="<?= e(logo_mark_url()) ?>" width="44" height="44" alt=""><span><strong><?= e(setting('site_name')) ?></strong><small>Attendance</small></span></a>
    <div class="right"><div class="clock" id="clock"></div><small id="dateLine"></small></div>
  </header>
  <div class="kiosk-main">
    <div class="kiosk-card" id="card">
      <div class="kiosk-idle"><i class="bi bi-fingerprint"></i><h2>Place your finger on the scanner</h2><p>Scan once to sign in, and again when leaving to sign out.</p></div>
    </div>
    <div class="kiosk-feed">
      <h3>Today · <span id="present">0</span> present</h3>
      <div id="feed"></div>
    </div>
  </div>
  <form class="kiosk-manual" id="manual">
    <input name="reg_no" placeholder="No fingerprint? Enter registration number" autocomplete="off">
    <button class="btn btn-primary">Sign in / out</button>
  </form>
</div>
<script>
(function () {
  var csrf = <?= json_encode(csrf_token()) ?>, lastKey = null, idleTimer, first = true;
  var esc = function (s) { var d = document.createElement('div'); d.textContent = s == null ? '' : s; return d.innerHTML; };
  function tick() {
    var n = new Date();
    document.getElementById('clock').textContent = n.toLocaleTimeString([], { hour: 'numeric', minute: '2-digit', second: '2-digit' });
    document.getElementById('dateLine').textContent = n.toLocaleDateString([], { weekday: 'long', day: 'numeric', month: 'long', year: 'numeric' });
  }
  setInterval(tick, 1000); tick();
  var idleHtml = document.getElementById('card').innerHTML;
  function showCard(r) {
    var label = { in: 'Signed in', out: 'Signed out', already: r.message }[r.action] || r.message;
    document.getElementById('card').innerHTML =
      (r.passport ? '<img src="' + esc(r.passport) + '" alt="">' : '<div class="ph"><i class="bi bi-person"></i></div>') +
      '<h2>' + esc(r.name) + '</h2><p>' + esc(r.reg_no) + ' · ' + esc(r.skill) + '</p>' +
      '<span class="act act-' + esc(r.action) + '">' + esc(r.action === 'already' ? label : label + ' · ' + r.time) + (r.late ? ' · Late' : '') + '</span>';
    clearTimeout(idleTimer);
    idleTimer = setTimeout(function () { document.getElementById('card').innerHTML = idleHtml; }, 8000);
  }
  function poll() {
    fetch('?feed=1', { credentials: 'same-origin' }).then(function (r) { return r.json(); }).then(function (d) {
      document.getElementById('present').textContent = d.present;
      document.getElementById('feed').innerHTML = d.feed.map(function (f) {
        return '<div class="feed-row"><span><strong>' + esc(f.name) + '</strong><br><small>' + esc(f.reg_no) + '</small></span><span class="act-' + f.action + '" style="padding:.1rem .6rem;border-radius:99px;height:fit-content">' + (f.action === 'in' ? 'In' : 'Out') + ' ' + esc(f.time) + '</span></div>';
      }).join('') || '<p>No one yet today.</p>';
      if (d.feed[0] && d.feed[0].key !== lastKey) {
        if (!first) showCard(d.feed[0]);
        lastKey = d.feed[0].key;
      }
      first = false;
    }).catch(function () {});
  }
  setInterval(poll, 2500); poll();
  document.getElementById('manual').addEventListener('submit', function (e) {
    e.preventDefault();
    var fd = new FormData(this); fd.append('csrf', csrf);
    var f = this;
    fetch('', { method: 'POST', body: fd, credentials: 'same-origin' }).then(function (r) { return r.json(); }).then(function (r) {
      if (r.ok) { showCard(r); f.reg_no.value = ''; poll(); } else { alert(r.message); }
    });
  });
})();
</script>
</body></html>
