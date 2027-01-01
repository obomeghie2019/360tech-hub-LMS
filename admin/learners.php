<?php
require dirname(__DIR__) . '/includes/bootstrap.php';
$me = require_admin();
$statuses = ['pending' => 'Pending', 'approved' => 'Approved (admitted)', 'rejected' => 'Rejected', 'graduated' => 'Graduated'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $id = (int)($_POST['id'] ?? 0);
    $r = row('SELECT * FROM learner_registrations WHERE id = ?', [$id]);
    if (!$r) { flash('Registration not found.', 'danger'); redirect('admin/learners.php'); }
    $act = $_POST['action'] ?? '';
    if ($act === 'update') {
        $status = array_key_exists($_POST['status'] ?? '', $statuses) ? $_POST['status'] : $r['status'];
        $plan = in_array($_POST['payment_plan'] ?? '', ['full', 'installment'], true) ? $_POST['payment_plan'] : $r['payment_plan'];
        $mode = $r['schedule']; // the learning mode is changed with "Switch learning mode" so every change is recorded
        $lmsEmail = strtolower(trim($_POST['lms_email'] ?? ''));
        $lmsId = null;
        if ($lmsEmail !== '') {
            $lmsId = val('SELECT id FROM users WHERE email = ?', [$lmsEmail]) ?: null;
            if (!$lmsId) flash('No learning-portal account uses ' . $lmsEmail . ' — the link was not saved.', 'danger');
        }
        $params = [$status, $plan, $mode, $lmsId, mb_substr(trim($_POST['admin_note'] ?? ''), 0, 2000)];
        $sql = 'UPDATE learner_registrations SET status = ?, payment_plan = ?, schedule = ?, user_id = ?, admin_note = ?';
        $newSkill = (int)($_POST['skill_id'] ?? 0);
        if ($newSkill && $newSkill !== (int)$r['skill_id'] && ($s = row('SELECT * FROM tech_skills WHERE id = ?', [$newSkill]))) {
            $sql .= ', skill_id = ?, skill_title = ?, amount = ?, duration = ?, prerequisites = ?';
            array_push($params, $s['id'], $s['title'], $s['amount'], $s['duration'], $s['prerequisites']);
        }
        try {
            if ($pp = upload_image('passport', 2, 'passports')) { $sql .= ', passport = ?'; $params[] = $pp; }
            elseif (!empty($_POST['rm_passport'])) { $sql .= ', passport = NULL'; }
        } catch (RuntimeException $ex) {
            flash('Passport: ' . $ex->getMessage(), 'danger');
        }
        $params[] = $id;
        q("$sql WHERE id = ?", $params);
        flash('Registration updated.');
        redirect('admin/learners.php?id=' . $id);
    }
    if ($act === 'lms_add') {
        $pct = reg_paid_percent($r);
        $email = strtolower(trim($_POST['lms_email_to'] ?? ''));
        $pass = (string)($_POST['lms_password'] ?? '');
        $course = row('SELECT id, title FROM courses WHERE skill_id = ?', [(int)$r['skill_id']]);
        if ($pct < LMS_MIN_PERCENT) {
            flash('This learner has paid ' . rtrim(rtrim(number_format($pct, 1), '0'), '.') . '%. Add them to the LMS after at least ' . LMS_MIN_PERCENT . '% is paid.', 'danger');
        } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            flash('Enter the learner\'s active email address.', 'danger');
        } elseif (!$course) {
            flash('This tech skill has no course yet. Open Tech Skills and save it once.', 'danger');
        } elseif ($pass !== '' && strlen($pass) < 8) {
            flash('The password must be at least 8 characters, or leave it blank to generate one.', 'danger');
        } else {
            $exists = row('SELECT * FROM users WHERE email = ?', [$email]);
            $newPass = null;
            if ($exists && $exists['role'] !== 'student') {
                flash('That email belongs to a staff account. Use the learner\'s own email.', 'danger');
                redirect('admin/learners.php?id=' . $id);
            }
            if ($exists) {
                $uid = (int)$exists['id'];
            } else {
                $newPass = $pass !== '' ? $pass : generate_password();
                $name = trim($r['first_name'] . ' ' . $r['surname']);
                q('INSERT INTO users (name, email, phone, password, role, email_verified_at) VALUES (?,?,?,?,?,NOW())', [mb_substr($name, 0, 120), $email, mb_substr((string)$r['phone'], 0, 30), password_hash($newPass, PASSWORD_DEFAULT), 'student']);
                $uid = (int)db()->lastInsertId();
            }
            q('UPDATE learner_registrations SET user_id = ?, email = ? WHERE id = ?', [$uid, $email, $id]);
            q("INSERT INTO enrollments (user_id, course_id, status, payment_ref) VALUES (?,?, 'active', ?) ON DUPLICATE KEY UPDATE status = IF(status = 'completed', 'completed', 'active')", [$uid, $course['id'], 'Reg ' . $r['reg_no']]);
            $login = abs_url('login.php');
            $first = trim($r['first_name']) ?: 'there';
            if ($newPass !== null) {
                $html = mail_layout('Your learning account is ready', '<p>Hi ' . e($first) . ',</p><p>You can now learn <strong>' . e($course['title']) . '</strong> online on ' . e(setting('site_name', '360 GLOBAL NETWORK LIMITED')) . '.</p>'
                    . '<p>Log in with:<br>Email: <strong>' . e($email) . '</strong><br>Password: <strong>' . e($newPass) . '</strong></p><p>Please change this password after you log in (My Learning → Profile).</p>', 'Log in', $login);
                $text = "Hi $first,\n\nYour learning account for {$course['title']} is ready.\nLogin: $login\nEmail: $email\nPassword: $newPass\n\nPlease change this password after you log in.\n";
            } else {
                $html = mail_layout('You have been added to a course', '<p>Hi ' . e($first) . ',</p><p>You can now learn <strong>' . e($course['title']) . '</strong>. Log in with your existing account. If you forgot your password, use “Forgot password” on the login page.</p>', 'Log in', $login);
                $text = "Hi $first,\n\nYou can now learn {$course['title']}. Log in: $login (use Forgot password if needed).\n";
            }
            [$ok, $why] = send_mail($email, 'Your 360 GLOBAL NETWORK LIMITED learning account', $html, $text);
            if ($newPass === null) flash('Added to ' . $course['title'] . '. This learner already had an account, so the password was not changed. ' . ($ok ? 'An email was sent.' : 'The email could not be sent: ' . $why), $ok ? 'success' : 'danger');
            elseif ($ok) flash('Learner added to the LMS and enrolled in ' . $course['title'] . '. The login details were emailed to ' . $email . '.');
            else flash('Learner added and enrolled, but the email could not be sent (' . $why . '). Give them these details yourself. Email: ' . $email . '  Password: ' . $newPass, 'danger');
        }
        redirect('admin/learners.php?id=' . $id);
    }
    if ($act === 'switch_mode') {
        $to = (string)($_POST['to_mode'] ?? '');
        if (in_array($to, LEARNING_MODES, true) && $to !== $r['schedule']) {
            switch_learning_mode($r, $to, (int)$me['id'], trim($_POST['note'] ?? ''));
            q("UPDATE mode_changes SET status = 'declined', decided_by = ? WHERE registration_id = ? AND status = 'requested'", [$me['id'], $id]); // an open request is settled by this change
            flash('Learning mode changed from ' . ($r['schedule'] ?: 'not set') . ' to ' . $to . '.' . ($to === ONLINE_SCHEDULE ? ' This learner can now finish courses and download certificates.' : ' Certificates now follow the Certificate setup for offline learners.'));
        } else {
            flash('Choose a different learning mode.', 'danger');
        }
        redirect('admin/learners.php?id=' . $id);
    }
    if ($act === 'decide_mode') {
        $req = row("SELECT * FROM mode_changes WHERE id = ? AND registration_id = ? AND status = 'requested'", [(int)($_POST['req'] ?? 0), $id]);
        if ($req && ($_POST['decision'] ?? '') === 'approve') {
            q("UPDATE mode_changes SET status = 'done', decided_by = ?, from_mode = ? WHERE id = ?", [$me['id'], $r['schedule'], $req['id']]);
            q('UPDATE learner_registrations SET schedule = ? WHERE id = ?', [$req['to_mode'], $id]);
            flash('Request approved. The learning mode is now ' . $req['to_mode'] . '.');
        } elseif ($req) {
            q("UPDATE mode_changes SET status = 'declined', decided_by = ? WHERE id = ?", [$me['id'], $req['id']]);
            flash('Request declined.', 'info');
        }
        redirect('admin/learners.php?id=' . $id);
    }
    if ($act === 'add_payment') {
        $amt = is_numeric($_POST['amount'] ?? '') ? round((float)$_POST['amount'], 2) : 0;
        $date = preg_match('/^\d{4}-\d{2}-\d{2}$/', $_POST['paid_on'] ?? '') ? $_POST['paid_on'] : date('Y-m-d');
        $inst = ($_POST['installment'] ?? '1') === '2' ? 2 : 1;
        if ($amt <= 0) {
            flash('Enter the amount received.', 'danger');
        } else {
            q('INSERT INTO learner_payments (registration_id, installment, amount, paid_on, account, reference, receipt_no, note, recorded_by) VALUES (?,?,?,?,?,?,?,?,?)',
                [$id, $inst, $amt, $date, mb_substr(trim($_POST['account'] ?? ''), 0, 160) ?: null, mb_substr(trim($_POST['reference'] ?? ''), 0, 120) ?: null,
                 mb_substr(trim($_POST['receipt_no'] ?? ''), 0, 60) ?: null, mb_substr(trim($_POST['note'] ?? ''), 0, 255) ?: null, $me['id']]);
            reg_sync_paid($id);
            $msg = 'Payment of ' . fmt_money($amt) . ' recorded.';
            if ($r['status'] === 'pending' && !empty($_POST['approve'])) {
                q("UPDATE learner_registrations SET status = 'approved' WHERE id = ?", [$id]);
                $msg .= ' Learner admitted.';
            }
            flash($msg);
        }
        redirect('admin/learners.php?id=' . $id);
    }
    if ($act === 'del_payment' && $me['role'] !== 'admin') {
        flash('Only an admin can delete payment records.', 'error');
        redirect('admin/learners.php?id=' . $id);
    }
    if ($act === 'del_payment') {
        q('DELETE FROM learner_payments WHERE id = ? AND registration_id = ?', [(int)($_POST['pay'] ?? 0), $id]);
        reg_sync_paid($id);
        flash('Payment removed.');
        redirect('admin/learners.php?id=' . $id);
    }
    if ($act === 'quick' && array_key_exists($_POST['status'] ?? '', $statuses)) {
        q('UPDATE learner_registrations SET status = ? WHERE id = ?', [$_POST['status'], $id]);
        flash($r['reg_no'] . ' marked as ' . $_POST['status'] . '.');
        redirect('admin/learners.php?' . http_build_query(array_intersect_key($_GET, array_flip(['status', 'skill', 'q']))));
    }
    if (($act === 'del_fp' || $act === 'clear_fps') && $me['role'] !== 'admin') {
        flash('Only an admin can delete fingerprints.', 'error');
        redirect('admin/learners.php?id=' . $id);
    }
    if ($act === 'del_fp') {
        $fid = (int)$_POST['fp'];
        $fname = (string)val('SELECT finger FROM learner_fingerprints WHERE id = ? AND registration_id = ?', [$fid, $id]);
        $n = q('DELETE FROM learner_fingerprints WHERE id = ? AND registration_id = ?', [$fid, $id])->rowCount();
        if ($n && mg_table_exists('fingerprint_audit')) q("INSERT INTO fingerprint_audit (staff_id, registration_id, finger, removed, scope) VALUES (?,?,?,?, 'learner')", [(int)$me['id'], $id, mb_substr($fname, 0, 30), $n]);
        flash('Fingerprint removed. Re-enrol it at the attendance station.');
        redirect('admin/learners.php?id=' . $id);
    }
    if ($act === 'clear_fps') {
        $n = q('DELETE FROM learner_fingerprints WHERE registration_id = ?', [$id])->rowCount();
        if (mg_table_exists('fingerprint_audit')) q("INSERT INTO fingerprint_audit (staff_id, registration_id, removed, scope) VALUES (?,?,?, 'learner')", [(int)$me['id'], $id, $n]);
        flash($n ? "All $n fingerprint(s) cleared. The learner can enrol again at the attendance station." : 'This learner had no fingerprint saved.');
        redirect('admin/learners.php?id=' . $id);
    }
    if ($act === 'delete' && $me['role'] === 'admin') {
        q('DELETE FROM learner_registrations WHERE id = ?', [$id]);
        flash('Registration deleted.');
        redirect('admin/learners.php');
    }
    redirect('admin/learners.php');
}

/* ---------- Detail view ---------- */
if (!empty($_GET['id'])) {
    $r = row('SELECT * FROM learner_registrations WHERE id = ?', [(int)$_GET['id']]);
    if (!$r) { flash('Registration not found.', 'danger'); redirect('admin/learners.php'); }
    $fps = rows('SELECT id, finger, created_at FROM learner_fingerprints WHERE registration_id = ? ORDER BY id', [$r['id']]);
    $att = rows('SELECT * FROM attendance WHERE registration_id = ? ORDER BY att_date DESC LIMIT 30', [$r['id']]);
    $days = (int)val('SELECT COUNT(*) FROM attendance WHERE registration_id = ?', [$r['id']]);
    $skills = rows('SELECT id, title FROM tech_skills ORDER BY sort_order, title');
    $linked = $r['user_id'] ? row('SELECT id, email FROM users WHERE id = ?', [$r['user_id']]) : null;
    $sched = reg_schedule($r);
    $defaultInst = 1;
    foreach ($sched as $_s) if ($_s['status'] !== 'paid') { $defaultInst = (int)$_s['no']; break; }
    $pays = reg_payments((int)$r['id']);
    $title = $r['reg_no'] . ' — ' . $r['surname'] . ' ' . $r['first_name'];
    $nav = 'learners';
    require __DIR__ . '/_top.php';
    $info = ['Phone' => $r['phone'], 'Email' => $r['email'], 'Gender' => $r['gender'], 'Date of birth' => $r['dob'] ? date('j M Y', strtotime($r['dob'])) : '',
        'State / LGA' => trim($r['state_of_origin'] . ' / ' . $r['lga'], ' /'), 'Address' => $r['address'], 'Qualification' => $r['qualification'],
        'Occupation' => $r['occupation'], 'Training mode' => $r['schedule'], 'Certificate' => reg_certificate_text($r), 'Next of kin' => trim($r['nok_name'] . ' (' . $r['nok_relationship'] . ') ' . $r['nok_phone'], ' ()'),
        'Heard via' => $r['how_heard'], 'Registered' => date('j M Y, g:i A', strtotime($r['created_at']))];
?>
  <div class="toolbar">
    <a class="btn btn-ghost-dark" href="<?= url('admin/learners.php') ?>"><i class="bi bi-arrow-left"></i> All registrations</a>
    <a class="btn btn-outline" target="_blank" href="<?= url('registration-slip.php?id=' . $r['id']) ?>"><i class="bi bi-printer"></i> Print slip</a>
    <?php if ($r['phone']): ?><a class="btn btn-whatsapp" target="_blank" rel="noopener" href="https://wa.me/<?= e(preg_replace(['/\D/', '/^0/'], ['', '234'], $r['phone'])) ?>"><i class="bi bi-whatsapp"></i> WhatsApp</a><?php endif; ?>
  </div>
  <div class="admin-grid">
    <section class="card">
      <div class="learner-cell" style="margin-bottom:1rem">
        <?php if ($r['passport']): ?><img class="thumb-sm" style="width:90px;height:110px" src="<?= e(img_src($r['passport'])) ?>" alt=""><?php else: ?><span class="thumb-sm" style="width:90px;height:110px"><i class="bi bi-person"></i></span><?php endif; ?>
        <div>
          <h2 style="margin:0"><?= e(learner_name($r)) ?></h2>
          <p style="margin:.2rem 0"><strong><?= e($r['reg_no']) ?></strong> · <span class="tag status-<?= e($r['status']) ?>"><?= e(ucfirst($r['status'])) ?></span></p>
          <p class="small" style="margin:0"><?= e($r['skill_title']) ?> · <?= e(money($r['amount'])) ?> · <?= e($r['duration']) ?></p>
        </div>
      </div>
      <dl class="dl"><?php foreach ($info as $k => $val): ?><dt><?= e($k) ?></dt><dd><?= e($val ?: '—') ?></dd><?php endforeach; ?></dl>
      <?php if (trim((string)$r['prerequisites']) !== ''): ?><p class="small"><strong>Prerequisites (confirmed by applicant):</strong> <?= e($r['prerequisites']) ?></p><?php endif; ?>
    </section>

    <?php $modeHist = rows('SELECT m.*, u.name AS by_name FROM mode_changes m LEFT JOIN users u ON u.id = COALESCE(m.decided_by, m.requested_by) WHERE m.registration_id = ? ORDER BY m.id DESC LIMIT 15', [$r['id']]);
          $pendingReq = array_values(array_filter($modeHist, fn($h) => $h['status'] === 'requested')); ?>
    <section class="card" id="mode">
      <div class="card-head"><h2><i class="bi bi-arrow-left-right"></i> Learning mode</h2><span class="tag <?= $r['schedule'] === ONLINE_SCHEDULE ? 'tag-on' : 'status-pending' ?>"><?= e($r['schedule'] ?: 'Not set') ?></span></div>
      <p class="small muted"><?= $r['schedule'] === ONLINE_SCHEDULE ? 'Online learners can finish courses and download certificates.' : 'Physical-class learners get certificates only where Certificate setup allows it.' ?> Switching changes this registration straight away.</p>
      <?php foreach ($pendingReq as $q): ?>
        <form method="post" class="notice" style="display:flex;gap:.6rem;align-items:center;flex-wrap:wrap;margin-bottom:.8rem">
          <?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$r['id'] ?>"><input type="hidden" name="action" value="decide_mode"><input type="hidden" name="req" value="<?= (int)$q['id'] ?>">
          <span><i class="bi bi-hourglass-split"></i> The learner asked to switch to <strong><?= e($q['to_mode']) ?></strong> (<?= e(date('j M Y', strtotime($q['created_at']))) ?>).<?= $q['note'] ? ' “' . e($q['note']) . '”' : '' ?></span>
          <button class="btn btn-primary btn-sm" name="decision" value="approve">Approve</button><button class="btn btn-ghost-dark btn-sm" name="decision" value="decline">Decline</button>
        </form>
      <?php endforeach; ?>
      <form method="post" class="form">
        <?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$r['id'] ?>"><input type="hidden" name="action" value="switch_mode">
        <label>Switch to<select name="to_mode"><?php foreach (LEARNING_MODES as $m): if ($m === $r['schedule']) continue; ?><option><?= e($m) ?></option><?php endforeach; ?></select></label>
        <label>Note (optional)<input name="note" maxlength="300" placeholder="e.g. learner moved abroad"></label>
        <button class="btn btn-outline"><i class="bi bi-arrow-left-right"></i> Switch learning mode</button>
      </form>
      <?php if ($modeHist): ?><ul class="small muted" style="margin:.8rem 0 0;padding-left:1.1rem"><?php foreach ($modeHist as $h): ?>
        <li><?= e(date('j M Y', strtotime($h['created_at']))) ?>: <?= e($h['from_mode'] ?: 'not set') ?> → <strong><?= e($h['to_mode']) ?></strong><?= $h['status'] === 'requested' ? ' (requested)' : ($h['status'] === 'declined' ? ' (declined)' : '') ?><?= $h['by_name'] ? ' · ' . e($h['by_name']) : '' ?><?= $h['note'] ? ' · ' . e($h['note']) : '' ?></li>
      <?php endforeach; ?></ul><?php endif; ?>
    </section>

    <section class="card">
      <h2>Admission &amp; payment</h2>
      <form method="post" enctype="multipart/form-data" class="form">
        <?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$r['id'] ?>"><input type="hidden" name="action" value="update">
        <label>Status<select name="status"><?php foreach ($statuses as $k => $l): ?><option value="<?= $k ?>" <?= $r['status'] === $k ? 'selected' : '' ?>><?= $l ?></option><?php endforeach; ?></select></label>
        <label>Tech skill<select name="skill_id"><?php foreach ($skills as $s): ?><option value="<?= (int)$s['id'] ?>" <?= $r['skill_id'] == $s['id'] ? 'selected' : '' ?>><?= e($s['title']) ?></option><?php endforeach; ?></select></label>
        <label>Payment plan<select name="payment_plan"><option value="full" <?= $r['payment_plan'] === 'full' ? 'selected' : '' ?>>Pay in full</option><option value="installment" <?= $r['payment_plan'] === 'installment' ? 'selected' : '' ?>>Two installments (<?= (int)first_installment_percent() ?>% + <?= 100 - (int)first_installment_percent() ?>%)</option></select></label>
        <label>Learning-portal account (email)<input type="email" name="lms_email" value="<?= e($linked['email'] ?? '') ?>" placeholder="Leave blank to match by email or phone"><small class="help">Links this registration to the learner's login so the online-only certificate rule applies to the right person.</small></label>
        <label>Passport photo <?= $r['passport'] ? '(replace)' : '(upload)' ?><input type="file" name="passport" accept="image/jpeg,image/png,image/webp"></label>
        <?php if ($r['passport']): ?><label class="check"><input type="checkbox" name="rm_passport" value="1"> Remove passport photo</label><?php endif; ?>
        <label>Admin note<textarea name="admin_note" rows="3"><?= e($r['admin_note']) ?></textarea></label>
        <button class="btn btn-primary"><i class="bi bi-check2"></i> Save</button>
      </form>
    </section>

    <?php $pctPaid = reg_paid_percent($r); $lmsUser = $r['user_id'] ? row('SELECT id, email FROM users WHERE id = ?', [$r['user_id']]) : null;
          $lmsCourse = row('SELECT id, title FROM courses WHERE skill_id = ?', [(int)$r['skill_id']]);
          $lmsEnr = ($lmsUser && $lmsCourse) ? row('SELECT status FROM enrollments WHERE user_id = ? AND course_id = ?', [$lmsUser['id'], $lmsCourse['id']]) : null; ?>
    <section class="card" id="lms">
      <div class="card-head"><h2><i class="bi bi-mortarboard"></i> Learning portal (LMS) access</h2><span class="tag <?= $pctPaid >= LMS_MIN_PERCENT ? 'tag-on' : 'tag-off' ?>"><?= e(rtrim(rtrim(number_format($pctPaid, 1), '0'), '.')) ?>% paid</span></div>
      <?php if ($lmsEnr): ?>
        <p class="small"><i class="bi bi-check-circle"></i> Added: <strong><?= e($lmsUser['email']) ?></strong> is enrolled in <?= e($lmsCourse['title']) ?> (<?= e($lmsEnr['status']) ?>).</p>
      <?php endif; ?>
      <?php if ($pctPaid < LMS_MIN_PERCENT): ?>
        <p class="muted small">A learner can be added to the LMS once at least <?= LMS_MIN_PERCENT ?>% of the fee is paid. Record the payment below first.</p>
      <?php elseif (!$lmsCourse): ?>
        <p class="muted small">This tech skill has no course yet. Open Tech Skills and save it once to create it.</p>
      <?php else: ?>
        <p class="small muted">Creates the learner's login, enrols them in <strong><?= e($lmsCourse['title']) ?></strong> and emails the login details to the address below.</p>
        <form method="post" class="form">
          <?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$r['id'] ?>"><input type="hidden" name="action" value="lms_add">
          <label>Learner's active email<input type="email" name="lms_email_to" required value="<?= e($lmsUser['email'] ?? $r['email']) ?>"></label>
          <label>Password to assign<input type="text" name="lms_password" minlength="8" autocomplete="off" placeholder="Leave blank to generate one"><small class="help">At least 8 characters. It is emailed to the learner, who should change it after logging in. If the learner already has an account, its password is not changed.</small></label>
          <button class="btn btn-primary"><i class="bi bi-person-plus"></i> <?= $lmsEnr ? 'Re-enrol' : 'Add to LMS and email login' ?></button>
        </form>
      <?php endif; ?>
    </section>

    <section class="card" id="payments">
      <div class="card-head"><h2><i class="bi bi-cash-coin"></i> Payments</h2><span class="small muted"><?= $r['payment_plan'] === 'installment' ? 'Two installments' : 'Full payment' ?></span></div>
      <?php if ((float)$r['amount'] <= 0): ?><p class="muted">This tech skill is free. No payment is due.</p><?php else: ?>
      <table class="pay-sched">
        <tr><th>Payment</th><th class="num">Due</th><th class="num">Paid</th><th class="num">Balance</th><th>Status</th></tr>
        <?php foreach ($sched as $s): ?>
          <tr><td><?= e($s['label']) ?> <small class="muted">(<?= rtrim(rtrim(number_format($s['percent'], 1), '0'), '.') ?>%)</small></td><td class="num"><?= e(fmt_money($s['due'])) ?></td><td class="num"><?= e(fmt_money($s['paid'])) ?></td><td class="num"><?= e(fmt_money($s['balance'])) ?></td>
            <td><span class="tag <?= $s['status'] === 'paid' ? 'tag-on' : ($s['status'] === 'part' ? 'status-pending' : 'tag-off') ?>"><?= ['paid' => 'Paid', 'part' => 'Part paid', 'unpaid' => 'Not paid'][$s['status']] ?></span></td></tr>
        <?php endforeach; ?>
        <tr><th>Total</th><th class="num"><?= e(fmt_money(array_sum(array_column($sched, 'due')))) ?></th><th class="num"><?= e(fmt_money($r['amount_paid'])) ?></th><th class="num"><?= e(fmt_money(max(0, (float)$r['amount'] - (float)$r['amount_paid']))) ?></th><th></th></tr>
      </table>
      <form method="post" class="form">
        <?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$r['id'] ?>"><input type="hidden" name="action" value="add_payment">
        <h3 style="margin:0">Record a payment</h3>
        <div class="pay-form">
          <label>For<select name="installment"><?php foreach ($sched as $s): ?><option value="<?= (int)$s['no'] ?>" <?= (int)$s['no'] === $defaultInst ? 'selected' : '' ?>><?= e($s['label']) ?> (balance <?= e(fmt_money($s['balance'])) ?>)</option><?php endforeach; ?></select></label>
          <label>Amount received<input type="number" step="0.01" min="0" name="amount" required></label>
          <label>Date paid<input type="date" name="paid_on" value="<?= date('Y-m-d') ?>" max="<?= date('Y-m-d') ?>"></label>
          <label>Paid into<select name="account"><option value="">—</option><?php foreach (payment_accounts() as $a): $lab = trim($a['bank'] . ' ' . $a['number']); ?><option><?= e($lab) ?></option><?php endforeach; ?></select></label>
          <label>Bank reference<input name="reference" maxlength="120"></label>
          <label>Receipt no.<input name="receipt_no" maxlength="60"></label>
        </div>
        <label>Note<input name="note" maxlength="255"></label>
        <?php if ($r['status'] === 'pending'): ?><label class="check"><input type="checkbox" name="approve" value="1" checked> Admit this learner now (set status to Approved)</label><?php endif; ?>
        <button class="btn btn-primary"><i class="bi bi-plus-lg"></i> Save payment</button>
      </form>
      <?php endif; ?>
      <?php if ($pays): ?>
        <h3>Payment history</h3>
        <table class="table"><tr><th>Date</th><th>For</th><th class="num">Amount</th><th>Details</th><th></th></tr>
          <?php foreach ($pays as $p): ?>
            <tr><td><?= e(date('j M Y', strtotime($p['paid_on']))) ?></td><td><?= $p['installment'] == 2 ? '2nd' : '1st' ?></td><td class="num"><?= e(fmt_money($p['amount'])) ?></td>
              <td><small><?= e(implode(' · ', array_filter([$p['account'], $p['reference'] ? 'Ref ' . $p['reference'] : '', $p['receipt_no'] ? 'Receipt ' . $p['receipt_no'] : '', $p['note']]))) ?: '—' ?></small></td>
              <td class="right"><?php if ($me['role'] === 'admin'): ?><form method="post" class="inline" onsubmit="return confirm('Remove this payment record?')"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$r['id'] ?>"><input type="hidden" name="pay" value="<?= (int)$p['id'] ?>"><button class="btn btn-xs btn-danger" name="action" value="del_payment"><i class="bi bi-trash"></i></button></form><?php endif; ?></td></tr>
          <?php endforeach; ?>
        </table>
      <?php endif; ?>
    </section>

    <section class="card">
      <div class="card-head"><h2><i class="bi bi-fingerprint"></i> Fingerprints</h2><span class="fp-badge <?= $fps ? 'fp-yes' : 'fp-no' ?>"><?= $fps ? count($fps) . ' enrolled' : 'Not enrolled' ?></span></div>
      <?php if (!$fps): ?><p class="muted">Enrol this learner's fingerprint on the attendance PC using the <strong>360 Attendance Station</strong> app (Enrol tab → search <?= e($r['reg_no']) ?>).<?= $r['status'] !== 'approved' ? ' Only approved learners appear in the app.' : '' ?></p><?php endif; ?>
      <?php foreach ($fps as $f): ?>
        <div class="bar-row" style="grid-template-columns:1fr auto auto"><span><?= e($f['finger']) ?></span><small><?= e(date('j M Y', strtotime($f['created_at']))) ?></small>
          <?php if ($me['role'] === 'admin'): ?><form method="post" onsubmit="return confirm('Remove this fingerprint?')"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$r['id'] ?>"><input type="hidden" name="fp" value="<?= (int)$f['id'] ?>"><button class="btn btn-xs btn-danger" name="action" value="del_fp"><i class="bi bi-trash"></i></button></form><?php else: ?><span></span><?php endif; ?></div>
      <?php endforeach; ?>
      <?php if (count($fps) > 1 && $me['role'] === 'admin'): ?>
        <form method="post" onsubmit="return confirm('Clear ALL fingerprints of this learner? They will have to enrol again.')" style="margin-top:12px"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$r['id'] ?>"><button class="btn btn-sm btn-danger" name="action" value="clear_fps"><i class="bi bi-fingerprint"></i> Clear all fingerprints</button></form>
      <?php endif; ?>
    </section>

    <section class="card">
      <div class="card-head"><h2>Attendance (<?= $days ?> day<?= $days === 1 ? '' : 's' ?>)</h2><a href="<?= url('admin/attendance.php?tab=report&q=' . urlencode($r['reg_no'])) ?>">Report</a></div>
      <?php if (!$att): ?><p class="muted">No attendance yet.</p><?php else: ?>
      <table class="table"><tr><th>Date</th><th>In</th><th>Out</th><th>Method</th></tr>
        <?php foreach ($att as $a): ?><tr><td><?= e(date('D j M', strtotime($a['att_date']))) ?></td><td><?= $a['time_in'] ? e(date('g:i A', strtotime($a['time_in']))) : '—' ?></td><td><?= $a['time_out'] ? e(date('g:i A', strtotime($a['time_out']))) : '—' ?></td><td><small><?= e($a['method']) ?></small></td></tr><?php endforeach; ?>
      </table><?php endif; ?>
    </section>
  </div>
  <?php if ($me['role'] === 'admin'): ?>
  <form method="post" onsubmit="return confirm('Delete this registration, its fingerprints and attendance records? This cannot be undone.')">
    <?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$r['id'] ?>"><button class="btn btn-danger" name="action" value="delete"><i class="bi bi-trash"></i> Delete registration</button>
  </form>
  <?php endif; ?>
<?php
    require __DIR__ . '/_bottom.php';
    exit;
}

/* ---------- List view ---------- */
$status = array_key_exists($_GET['status'] ?? '', $statuses) ? $_GET['status'] : '';
$skill = (int)($_GET['skill'] ?? 0);
$s = trim($_GET['q'] ?? '');
$where = '1=1';
$params = [];
if ($status) { $where .= ' AND r.status = ?'; $params[] = $status; }
if ($skill) { $where .= ' AND r.skill_id = ?'; $params[] = $skill; }
if ($s !== '') { $where .= ' AND (r.reg_no LIKE ? OR r.surname LIKE ? OR r.first_name LIKE ? OR r.phone LIKE ? OR r.email LIKE ?)'; array_push($params, "%$s%", "%$s%", "%$s%", "%$s%", "%$s%"); }
$list = rows("SELECT r.*, (SELECT COUNT(*) FROM learner_fingerprints f WHERE f.registration_id = r.id) AS fps FROM learner_registrations r WHERE $where ORDER BY r.created_at DESC LIMIT 1000", $params);

if (isset($_GET['export'])) {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="learner-registrations-' . date('Ymd') . '.csv"');
    $out = fopen('php://output', 'w');
    fputcsv($out, ['Reg no', 'Surname', 'First name', 'Other names', 'Gender', 'DOB', 'Phone', 'Email', 'Address', 'State', 'LGA', 'Qualification', 'Occupation', 'Tech skill', 'Amount', 'Payment plan', 'Paid', 'Duration', 'Training mode', 'Next of kin', 'NOK phone', 'Status', 'Fingerprint', 'Registered']);
    foreach ($list as $r) fputcsv($out, [$r['reg_no'], $r['surname'], $r['first_name'], $r['other_names'], $r['gender'], $r['dob'], $r['phone'], $r['email'], $r['address'], $r['state_of_origin'], $r['lga'], $r['qualification'], $r['occupation'], $r['skill_title'], $r['amount'], $r['payment_plan'], $r['amount_paid'], $r['duration'], $r['schedule'], $r['nok_name'], $r['nok_phone'], $r['status'], $r['fps'] ? 'Yes' : 'No', $r['created_at']]);
    exit;
}

$counts = [];
foreach (rows('SELECT status, COUNT(*) n FROM learner_registrations GROUP BY status') as $c) $counts[$c['status']] = (int)$c['n'];
$skills = rows('SELECT id, title FROM tech_skills ORDER BY sort_order, title');
$title = 'Learner registrations';
$nav = 'learners';
require __DIR__ . '/_top.php';
?>
<div class="att-summary">
  <a class="stat" href="?"><i class="bi bi-people"></i><strong><?= array_sum($counts) ?></strong><span>All registrations</span></a>
  <?php foreach (['pending' => 'bi-hourglass-split', 'approved' => 'bi-person-check', 'graduated' => 'bi-mortarboard'] as $k => $ic): ?>
    <a class="stat" href="?status=<?= $k ?>"><i class="bi <?= $ic ?>"></i><strong><?= $counts[$k] ?? 0 ?></strong><span><?= e($statuses[$k]) ?></span></a>
  <?php endforeach; ?>
</div>
<div class="toolbar">
  <form method="get" class="search-inline wide">
    <input name="q" value="<?= e($s) ?>" placeholder="Search reg no, name, phone, email…">
    <select name="status" onchange="this.form.submit()"><option value="">All statuses</option><?php foreach ($statuses as $k => $l): ?><option value="<?= $k ?>" <?= $status === $k ? 'selected' : '' ?>><?= $l ?></option><?php endforeach; ?></select>
    <select name="skill" onchange="this.form.submit()"><option value="0">All tech skills</option><?php foreach ($skills as $k): ?><option value="<?= (int)$k['id'] ?>" <?= $skill == $k['id'] ? 'selected' : '' ?>><?= e($k['title']) ?></option><?php endforeach; ?></select>
  </form>
  <a class="btn btn-outline" href="?<?= e(http_build_query(array_merge($_GET, ['export' => 1]))) ?>"><i class="bi bi-download"></i> CSV</a>
  <a class="btn btn-primary" target="_blank" href="<?= url('register-learner.php') ?>"><i class="bi bi-person-plus"></i> Register a learner</a>
</div>
<div class="card">
  <?php if (!$list): ?><p class="muted">No registrations found.</p><?php else: ?>
  <div class="table-wrap"><table class="table">
    <tr><th>Learner</th><th>Tech skill</th><th>Payment</th><th>Fingerprint</th><th>Status</th><th class="right">Actions</th></tr>
    <?php foreach ($list as $r): ?>
      <tr>
        <td><div class="learner-cell">
          <?php if ($r['passport']): ?><img class="thumb-sm" src="<?= e(img_src($r['passport'])) ?>" alt=""><?php else: ?><span class="thumb-sm" title="No passport uploaded"><i class="bi bi-person"></i></span><?php endif; ?>
          <div><a href="<?= url('admin/learners.php?id=' . $r['id']) ?>"><strong><?= e(learner_name($r)) ?></strong></a><br><small><?= e($r['reg_no']) ?> · <?= e($r['phone']) ?></small></div>
        </div></td>
        <td><?= e($r['skill_title']) ?><br><small><?= e($r['schedule'] ?: 'Mode not set') ?> · <?= e($r['duration']) ?> · <?= e(date('j M Y', strtotime($r['created_at']))) ?></small></td>
        <td><?= e(money($r['amount'])) ?><?= $r['payment_plan'] === 'installment' ? ' <span class="tag">2 installments</span>' : '' ?><br><small>Paid <?= e(fmt_money($r['amount_paid'])) ?></small></td>
        <td><span class="fp-badge <?= $r['fps'] ? 'fp-yes' : 'fp-no' ?>"><i class="bi bi-fingerprint"></i> <?= $r['fps'] ? 'Enrolled' : 'No' ?></span></td>
        <td><span class="tag status-<?= e($r['status']) ?>"><?= e(ucfirst($r['status'])) ?></span></td>
        <td class="right nowrap">
          <?php if ($r['status'] === 'pending'): ?>
            <form method="post" class="inline" action="?<?= e(http_build_query($_GET)) ?>"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$r['id'] ?>"><input type="hidden" name="action" value="quick"><button class="btn btn-xs btn-primary" name="status" value="approved">Approve</button></form>
          <?php endif; ?>
          <a class="btn btn-xs btn-ghost-dark" target="_blank" href="<?= url('registration-slip.php?id=' . $r['id']) ?>" title="Print slip"><i class="bi bi-printer"></i></a>
          <a class="btn btn-xs btn-ghost-dark" href="<?= url('admin/learners.php?id=' . $r['id']) ?>" title="Open"><i class="bi bi-pencil"></i></a>
        </td>
      </tr>
    <?php endforeach; ?>
  </table></div>
  <?php endif; ?>
</div>
<?php require __DIR__ . '/_bottom.php'; ?>
