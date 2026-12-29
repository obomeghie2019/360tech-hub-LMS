<?php
require __DIR__ . '/includes/bootstrap.php';
$r = null;
if (!empty($_GET['t']) && preg_match('/^[a-f0-9]{32}$/', $_GET['t'])) {
    $r = row('SELECT * FROM learner_registrations WHERE token = ?', [$_GET['t']]);
} elseif (!empty($_GET['id']) && is_admin()) {
    $r = row('SELECT * FROM learner_registrations WHERE id = ?', [(int)$_GET['id']]);
}
if (!$r) { http_response_code(404); exit('Registration slip not found.'); }
$fields = [
    'Surname' => strtoupper($r['surname']), 'First name' => $r['first_name'], 'Other names' => $r['other_names'],
    'Gender' => $r['gender'], 'Date of birth' => $r['dob'] ? date('j M Y', strtotime($r['dob'])) : '',
    'Phone' => $r['phone'], 'Email' => $r['email'], 'State / LGA' => trim($r['state_of_origin'] . ($r['lga'] ? ' / ' . $r['lga'] : ''), ' /'),
    'Address' => $r['address'], 'Qualification' => $r['qualification'], 'Occupation / school' => $r['occupation'],
    'Next of kin' => trim($r['nok_name'] . ($r['nok_relationship'] ? ' (' . $r['nok_relationship'] . ')' : '') . ($r['nok_phone'] ? ' · ' . $r['nok_phone'] : ''), ' ·'),
];
$statusLabel = ['pending' => 'Awaiting payment / approval', 'approved' => 'Admitted', 'rejected' => 'Not admitted', 'graduated' => 'Graduated'][$r['status']];
?><!doctype html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Registration slip — <?= e($r['reg_no']) ?></title>
<link rel="icon" href="<?= e(logo_mark_url()) ?>" type="image/png">
<link rel="stylesheet" href="<?= asset('assets/vendor/bootstrap-icons/bootstrap-icons.min.css') ?>">
<link rel="stylesheet" href="<?= asset('assets/css/style.css') ?>">
</head><body class="slip-body">
<?= preloader() ?>
<div class="cert-actions">
  <?php if (!empty($_GET['new'])): ?><div class="alert alert-success slip-note">Registration successful! Your number is <strong><?= e($r['reg_no']) ?></strong>. Print this slip or save it as PDF. Bookmark this page to reprint later.</div><?php endif; ?>
  <a class="btn btn-outline" href="<?= url(is_admin() ? 'admin/learners.php' : '') ?>">← Back</a>
  <button class="btn btn-primary" onclick="window.print()"><i class="bi bi-printer"></i> Print / Save as PDF</button>
</div>
<div class="slip">
  <header class="slip-head">
    <img class="slip-logo" src="<?= e(logo_url()) ?>" alt="<?= e(setting('site_name')) ?>">
    <div>
      <p><strong style="font-size:1.15em"><?= e(setting('site_name')) ?></strong> <strong>(<?= e(setting('company_name')) ?>)</strong><br><?= e(setting('address')) ?><br><?= e(setting('phone')) ?> · <?= e(setting('email')) ?></p>
    </div>
  </header>
  <h2 class="slip-title" style="background:#08861f;color:#fff;-webkit-print-color-adjust:exact;print-color-adjust:exact">Learner Registration Slip</h2>

  <div class="slip-top">
    <table class="slip-table">
      <tr><th>Registration no.</th><td><strong class="reg-no"><?= e($r['reg_no']) ?></strong></td></tr>
      <tr><th>Date registered</th><td><?= e(date('j F Y, g:i A', strtotime($r['created_at']))) ?></td></tr>
      <tr><th>Status</th><td><?= e($statusLabel) ?></td></tr>
      <tr><th>Tech skill</th><td><strong><?= e($r['skill_title']) ?></strong></td></tr>
      <tr><th>Course fee</th><td><?= e(money($r['amount'])) ?><?= $r['amount_paid'] > 0 ? ' (paid so far: ' . e(fmt_money($r['amount_paid'])) . ')' : '' ?></td></tr>
      <tr><th>Duration</th><td><?= e($r['duration'] ?: '—') ?></td></tr>
      <tr><th>Training mode</th><td><?= e($r['schedule'] ?: '—') ?></td></tr>
      <tr><th>Certificate</th><td><?= ($r['schedule'] ?? '') === ONLINE_SCHEDULE ? 'Issued on completing the online course' : (['all' => 'Issued on completing the course', 'off' => 'Not issued for physical classes'][setting('offline_cert_mode', 'course')] ?? 'Issued for selected courses') ?></td></tr>
    </table>
    <div class="slip-passport <?= $r['passport'] ? '' : 'empty' ?>">
      <?php if ($r['passport']): ?>
        <img src="<?= e(img_src($r['passport'])) ?>" alt="Passport photograph">
      <?php else: ?>
        <span>Affix a recent<br>passport photograph<br>here</span>
      <?php endif; ?>
    </div>
  </div>

  <h3>Personal details</h3>
  <table class="slip-table grid2">
    <?php foreach (array_chunk($fields, 2, true) as $pair): ?>
      <tr><?php foreach ($pair as $k => $val): ?><th><?= e($k) ?></th><td><?= e($val ?: '—') ?></td><?php endforeach; ?><?php if (count($pair) === 1): ?><th></th><td></td><?php endif; ?></tr>
    <?php endforeach; ?>
  </table>

  <?php if (trim((string)$r['prerequisites']) !== ''): ?>
    <h3>Prerequisites</h3>
    <p class="slip-box"><?= nl2br(e($r['prerequisites'])) ?><br><small>The applicant confirmed meeting these prerequisites.</small></p>
  <?php endif; ?>

  <?php if ((float)$r['amount'] > 0): $sched = reg_schedule($r); $due = array_sum(array_column($sched, 'due')); $paidAll = array_sum(array_column($sched, 'paid')); ?>
    <h3>Payment <?= $r['payment_plan'] === 'installment' ? '— two installments (' . (int)first_installment_percent() . '% + ' . (100 - (int)first_installment_percent()) . '%)' : '— full payment' ?></h3>
    <table class="slip-table pay-table">
      <tr><th>Payment</th><th class="num">Share</th><th class="num">Amount due</th><th class="num">Paid</th><th class="num">Balance</th><th>Status</th></tr>
      <?php foreach ($sched as $s): ?>
        <tr><td><?= e($s['label']) ?></td><td class="num"><?= rtrim(rtrim(number_format($s['percent'], 1), '0'), '.') ?>%</td><td class="num"><?= e(fmt_money($s['due'])) ?></td><td class="num"><?= e(fmt_money($s['paid'])) ?></td><td class="num"><?= e(fmt_money($s['balance'])) ?></td>
          <td class="pay-<?= e($s['status']) ?>"><?= ['paid' => 'Paid', 'part' => 'Part paid', 'unpaid' => 'Not paid'][$s['status']] ?></td></tr>
      <?php endforeach; ?>
      <tr><th>Total</th><th></th><th class="num"><?= e(fmt_money($due)) ?></th><th class="num"><?= e(fmt_money($paidAll)) ?></th><th class="num"><?= e(fmt_money(max(0, $due - $paidAll))) ?></th><th></th></tr>
    </table>
    <p class="slip-box" style="margin-top:.5rem">Pay into <strong>any one</strong> of the company accounts below. Use your registration number <strong><?= e($r['reg_no']) ?></strong> as the payment description, and bring the receipt with this slip.
      <?php if ($r['payment_plan'] === 'installment' && setting('installment_note')): ?><br><small><?= e(setting('installment_note')) ?></small><?php endif; ?>
      <?= accounts_html('acct-list') ?></p>
  <?php endif; ?>

  <div class="slip-sign">
    <div><span></span>Applicant's signature &amp; date</div>
    <div><span></span>Registrar / Admin officer</div>
  </div>
  <div class="slip-office">
    <strong>For office use only</strong>
    <div class="office-row"><span>Receipt no: ________________</span><span>Amount received: ________________</span><span>Fingerprint enrolled: ☐ Yes &nbsp;☐ No</span></div>
  </div>
  <footer class="slip-foot">Reference: <?= e(strtoupper(substr($r['token'], 0, 12))) ?> · Printed <?= e(date('j M Y, g:i A')) ?></footer>
  <div class="slip-refund"><?= nl2br(e(refund_disclaimer())) ?></div>
</div>
</body></html>
