<?php
require __DIR__ . '/includes/bootstrap.php';
$skills = rows('SELECT * FROM tech_skills WHERE is_active = 1 ORDER BY sort_order, title');
$states = nigerian_states();
$quals = ['Primary School', 'SSCE / WAEC / NECO', 'OND / NCE', 'HND', 'B.Sc / B.Tech / B.Ed', 'M.Sc / MBA', 'PhD', 'Other'];
$schedules = ['Weekday (Morning)', 'Weekday (Afternoon)', 'Weekend', 'Online'];
$heard = ['Facebook', 'Instagram', 'WhatsApp', 'X (Twitter)', 'Friend / Family', 'Radio / TV', 'Flyer / Banner', 'Church / Mosque', 'School', 'Other'];
$v = $_POST;
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $t = fn($k, $max = 120) => mb_substr(trim((string)($_POST[$k] ?? '')), 0, $max);
    $skill = row('SELECT * FROM tech_skills WHERE id = ? AND is_active = 1', [(int)($_POST['skill_id'] ?? 0)]);
    if (!$skill) $errors[] = 'Choose the tech skill you want to learn.';
    foreach (['surname' => 'Surname', 'first_name' => 'First name', 'phone' => 'Phone number'] as $k => $label) {
        if ($t($k) === '') $errors[] = "$label is required.";
    }
    $email = $t('email', 190);
    if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) $errors[] = 'Enter a valid email address or leave it blank.';
    $dob = $t('dob', 10);
    if ($dob !== '' && (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $dob) || strtotime($dob) > time())) $errors[] = 'Enter a valid date of birth.';
    if ($skill && trim((string)$skill['prerequisites']) !== '' && empty($_POST['prereq_ok'])) $errors[] = 'Please confirm that you meet the prerequisites for ' . $skill['title'] . '.';
    if (!in_array($_POST['schedule'] ?? '', $schedules, true)) $errors[] = 'Choose how you want to train (a physical class or Online).';
    $plan = ($skill && (float)$skill['amount'] > 0 && ($_POST['payment_plan'] ?? '') === 'installment') ? 'installment' : 'full';
    if ($skill && (float)$skill['amount'] > 0 && !in_array($_POST['payment_plan'] ?? '', ['full', 'installment'], true)) $errors[] = 'Choose how you will pay: in full or in two installments.';
    if (empty($_POST['declare'])) $errors[] = 'Please tick the declaration.';
    if (!empty($_POST['website'])) $errors[] = 'Spam check failed.';
    $gender = in_array($_POST['gender'] ?? '', ['Male', 'Female'], true) ? $_POST['gender'] : null;
    $passport = null;
    if (!$errors) {
        try {
            $passport = upload_image('passport', 2, 'passports');
        } catch (RuntimeException $ex) {
            $errors[] = 'Passport: ' . $ex->getMessage();
        }
    }
    if (!$errors) {
        $token = bin2hex(random_bytes(16));
        q('INSERT INTO learner_registrations (token, skill_id, skill_title, amount, payment_plan, duration, prerequisites, surname, first_name, other_names, gender, dob, phone, email, address, state_of_origin, lga, qualification, occupation, schedule, nok_name, nok_phone, nok_relationship, how_heard, passport)
           VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)', [
            $token, $skill['id'], $skill['title'], $skill['amount'], $plan, $skill['duration'], $skill['prerequisites'],
            $t('surname', 80), $t('first_name', 80), $t('other_names', 80), $gender, $dob ?: null, $t('phone', 30), $email ?: null,
            $t('address', 255), in_array($_POST['state_of_origin'] ?? '', $states, true) ? $_POST['state_of_origin'] : null, $t('lga', 80),
            in_array($_POST['qualification'] ?? '', $quals, true) ? $_POST['qualification'] : null, $t('occupation'),
            in_array($_POST['schedule'] ?? '', $schedules, true) ? $_POST['schedule'] : null,
            $t('nok_name'), $t('nok_phone', 30), $t('nok_relationship', 60),
            in_array($_POST['how_heard'] ?? '', $heard, true) ? $_POST['how_heard'] : null, $passport,
        ]);
        $id = (int)db()->lastInsertId();
        q('UPDATE learner_registrations SET reg_no = ? WHERE id = ?', [sprintf('%s/%s/%04d', setting('reg_prefix', '360TH'), date('Y'), $id), $id]);
        if (setting('email') && function_exists('mail')) {
            @mail(setting('email'), '[' . setting('site_name') . '] New learner registration', $t('surname') . ' ' . $t('first_name') . ' registered for ' . $skill['title'] . "\nPhone: " . $t('phone'));
        }
        $_SESSION['my_regs'][] = $token;
        redirect('registration-slip.php?t=' . $token . '&new=1');
    }
}
$sel = (int)($v['skill_id'] ?? $_GET['skill'] ?? 0);
$title = 'Learner Registration';
$active = 'register';
require __DIR__ . '/includes/header.php';
$opt = fn($list, $cur) => implode('', array_map(fn($o) => '<option' . ($cur === $o ? ' selected' : '') . '>' . e($o) . '</option>', $list));
?>
<section class="page-hero"><div class="container">
  <span class="eyebrow">Admission</span>
  <h1>Learner registration</h1>
  <p>Choose a tech skill, fill in your details and print your registration slip. Pay into any of the company accounts on the slip, then bring the slip, your passport photograph and payment evidence to the hub.</p>
</div></section>
<section class="section"><div class="container">
  <?php foreach ($errors as $er): ?><div class="alert alert-danger"><?= e($er) ?></div><?php endforeach; ?>
  <?php if (!$skills): ?><div class="alert alert-info">Registration is not open yet. Please check back soon or <a href="<?= url('contact.php') ?>">contact us</a>.</div><?php else: ?>
  <form method="post" enctype="multipart/form-data" class="reg-form">
    <?= csrf_field() ?>
    <input type="text" name="website" class="hp" tabindex="-1" autocomplete="off" aria-hidden="true">

    <fieldset class="panel">
      <legend><span>1</span> Tech skill</legend>
      <div class="form">
        <label><span>Tech skill you want to learn <span class="req">*</span></span>
          <select name="skill_id" id="skillSel" required>
            <option value="">— Select a tech skill —</option>
            <?php foreach ($skills as $s): ?>
              <option value="<?= (int)$s['id'] ?>" <?= $sel === (int)$s['id'] ? 'selected' : '' ?>
                data-amount="<?= e(money($s['amount'])) ?>" data-raw="<?= (float)$s['amount'] ?>" data-first="<?= e(fmt_money(installment_split((float)$s['amount'])[0])) ?>" data-second="<?= e(fmt_money(installment_split((float)$s['amount'])[1])) ?>" data-duration="<?= e($s['duration'] ?: '—') ?>"
                data-prereq="<?= e($s['prerequisites']) ?>" data-desc="<?= e($s['description']) ?>"><?= e($s['title']) ?></option>
            <?php endforeach; ?>
          </select>
        </label>
        <div class="skill-info" id="skillInfo" hidden>
          <p class="skill-desc" id="siDesc"></p>
          <div class="skill-facts">
            <div><small>Amount</small><strong id="siAmount"></strong></div>
            <div><small>Duration</small><strong id="siDuration"></strong></div>
          </div>
          <div class="prereq" id="siPrereqWrap"><small>Prerequisites</small><p id="siPrereq"></p>
            <label class="check"><input type="checkbox" name="prereq_ok" value="1" <?= !empty($v['prereq_ok']) ? 'checked' : '' ?>> I meet these prerequisites</label>
          </div>
        </div>
        <label><span>How do you want to train? <span class="req">*</span></span><select name="schedule" required><option value="">— Select —</option><?= $opt($schedules, $v['schedule'] ?? '') ?></select>
          <small class="help">Physical classes: Weekday (Morning), Weekday (Afternoon) or Weekend. <strong>Only Online learners can finish the course on the learning portal and receive a certificate.</strong></small></label>
        <div id="planBox" hidden>
          <span class="lbl">How will you pay? <span class="req">*</span></span>
          <div class="plan-pick">
            <label class="plan-opt"><input type="radio" name="payment_plan" value="full" <?= ($v['payment_plan'] ?? '') === 'full' ? 'checked' : '' ?>><span><strong>Pay in full</strong><small>One payment</small><span class="amts" id="planFull"></span></span></label>
            <label class="plan-opt"><input type="radio" name="payment_plan" value="installment" <?= ($v['payment_plan'] ?? '') === 'installment' ? 'checked' : '' ?>><span><strong>Pay in two installments</strong><small><?= (int)first_installment_percent() ?>% first, then <?= 100 - (int)first_installment_percent() ?>%</small><span class="amts" id="planSplit"></span></span></label>
          </div>
        </div>
      </div>
    </fieldset>

    <fieldset class="panel">
      <legend><span>2</span> Personal details</legend>
      <div class="reg-grid">
        <div class="form grid-3">
          <label><span>Surname <span class="req">*</span></span><input name="surname" required maxlength="80" value="<?= e($v['surname'] ?? '') ?>"></label>
          <label><span>First name <span class="req">*</span></span><input name="first_name" required maxlength="80" value="<?= e($v['first_name'] ?? '') ?>"></label>
          <label>Other names<input name="other_names" maxlength="80" value="<?= e($v['other_names'] ?? '') ?>"></label>
          <label>Gender<select name="gender"><option value="">— Select —</option><?= $opt(['Male', 'Female'], $v['gender'] ?? '') ?></select></label>
          <label>Date of birth<input type="date" name="dob" max="<?= date('Y-m-d') ?>" value="<?= e($v['dob'] ?? '') ?>"></label>
          <label><span>Phone (WhatsApp) <span class="req">*</span></span><input name="phone" required maxlength="30" value="<?= e($v['phone'] ?? '') ?>"></label>
          <label>Email<input type="email" name="email" maxlength="190" value="<?= e($v['email'] ?? '') ?>"></label>
          <label>State of origin<select name="state_of_origin"><option value="">— Select —</option><?= $opt($states, $v['state_of_origin'] ?? '') ?></select></label>
          <label>LGA<input name="lga" maxlength="80" value="<?= e($v['lga'] ?? '') ?>"></label>
          <label class="span-3">Residential address<input name="address" maxlength="255" value="<?= e($v['address'] ?? '') ?>"></label>
          <label>Highest qualification<select name="qualification"><option value="">— Select —</option><?= $opt($quals, $v['qualification'] ?? '') ?></select></label>
          <label class="span-2">Occupation / school<input name="occupation" maxlength="120" value="<?= e($v['occupation'] ?? '') ?>"></label>
        </div>
        <div class="passport-up">
          <div class="passport-frame" id="ppFrame"><span><i class="bi bi-person-bounding-box"></i>Passport photo<br><small>(optional)</small></span><img id="ppPrev" alt="" hidden></div>
          <label class="btn btn-outline btn-sm"><i class="bi bi-upload"></i> Upload photo<input type="file" name="passport" id="ppInput" accept="image/jpeg,image/png,image/webp" hidden></label>
          <small class="help">JPG/PNG, max 2 MB. If you skip this, attach a printed passport photograph to your slip.</small>
        </div>
      </div>
    </fieldset>

    <fieldset class="panel">
      <legend><span>3</span> Next of kin</legend>
      <div class="form grid-3">
        <label>Full name<input name="nok_name" maxlength="120" value="<?= e($v['nok_name'] ?? '') ?>"></label>
        <label>Phone<input name="nok_phone" maxlength="30" value="<?= e($v['nok_phone'] ?? '') ?>"></label>
        <label>Relationship<input name="nok_relationship" maxlength="60" placeholder="e.g. Father, Sister" value="<?= e($v['nok_relationship'] ?? '') ?>"></label>
      </div>
    </fieldset>

    <fieldset class="panel">
      <legend><span>4</span> Declaration</legend>
      <div class="form">
        <label>How did you hear about us?<select name="how_heard"><option value="">— Select —</option><?= $opt($heard, $v['how_heard'] ?? '') ?></select></label>
        <label class="check"><input type="checkbox" name="declare" value="1" required <?= !empty($v['declare']) ? 'checked' : '' ?>> I confirm the information above is correct, and I agree to follow the hub's rules and to have my fingerprint captured for attendance.</label>
        <button class="btn btn-primary btn-lg"><i class="bi bi-check2-circle"></i> Submit &amp; print slip</button>
      </div>
    </fieldset>
  </form>
  <?php endif; ?>
</div></section>
<script>
(function () {
  var sel = document.getElementById('skillSel'); if (!sel) return;
  function show() {
    var o = sel.options[sel.selectedIndex], box = document.getElementById('skillInfo');
    if (!o || !o.value) { box.hidden = true; return; }
    box.hidden = false;
    document.getElementById('siAmount').textContent = o.dataset.amount;
    document.getElementById('siDuration').textContent = o.dataset.duration;
    document.getElementById('siDesc').textContent = o.dataset.desc;
    var p = (o.dataset.prereq || '').trim();
    document.getElementById('siPrereqWrap').hidden = !p;
    document.getElementById('siPrereq').textContent = p;
    document.querySelector('[name=prereq_ok]').required = !!p;
    var paid = parseFloat(o.dataset.raw || '0') > 0, pb = document.getElementById('planBox');
    pb.hidden = !paid;
    document.querySelectorAll('[name=payment_plan]').forEach(function (r) { r.required = paid; });
    document.getElementById('planFull').textContent = o.dataset.amount;
    document.getElementById('planSplit').textContent = o.dataset.first + ' now + ' + o.dataset.second + ' later';
  }
  sel.addEventListener('change', show); show();
  document.getElementById('ppInput').addEventListener('change', function () {
    var f = this.files[0], img = document.getElementById('ppPrev');
    if (!f) return;
    if (f.size > 2 * 1024 * 1024) { alert('Photo must be under 2 MB.'); this.value = ''; return; }
    img.src = URL.createObjectURL(f); img.hidden = false;
    document.getElementById('ppFrame').classList.add('has-img');
  });
})();
</script>
<?php require __DIR__ . '/includes/footer.php'; ?>
