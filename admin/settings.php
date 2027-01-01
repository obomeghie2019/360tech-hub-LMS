<?php
require dirname(__DIR__) . '/includes/bootstrap.php';
$me = require_super_admin();

/* Plain text settings, shown as cards. 'textarea' makes a bigger box. */
$groups = [
    'Brand' => [
        'site_name' => ['Site name'], 'company_name' => ['Company name'], 'tagline' => ['Tagline'],
    ],
    'Homepage' => [
        'hero_title' => ['Hero headline'], 'hero_subtitle' => ['Hero text', 'textarea'],
        'stat_trained' => ['Stat: people trained'], 'stat_projects' => ['Stat: projects delivered'],
        'stat_courses' => ['Stat: courses'], 'stat_years' => ['Stat: years of service'],
    ],
    'Contact' => [
        'phone' => ['Phone (for more than one number, separate them with a comma)'], 'whatsapp' => ['WhatsApp number (international format, e.g. 2348012345678)'],
        'email' => ['Email (also receives inquiry notifications)'], 'address' => ['Address'], 'office_hours' => ['Office hours'],
        'map_embed' => ['Google Maps embed code (optional)', 'textarea'],
    ],
    'Academy, instalments and refund notice' => [
        'currency' => ['Currency symbol'], 'pass_mark' => ['Quiz pass mark (%)'], 'lab_pass_mark' => ['Default pass mark for tasks and labs (%)'],
        'installment_first_percent' => ['First installment (% of the fee). The second installment is the rest, so 70 means 70% + 30%.'],
        'installment_note' => ['Note about the second installment (printed on the slip)', 'textarea'],
        'refund_disclaimer' => ['No-refund notice (printed at the bottom of every registration slip)', 'textarea'],
    ],
    'Social links' => [
        'facebook' => ['Facebook URL'], 'instagram' => ['Instagram URL'], 'linkedin' => ['LinkedIn URL'], 'x' => ['X (Twitter) URL'],
    ],
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $save = db()->prepare('INSERT INTO settings (k, v) VALUES (?, ?) ON DUPLICATE KEY UPDATE v = VALUES(v)');
    $in = $_POST['s'] ?? [];

    foreach ($groups as $fields) {
        foreach ($fields as $k => $_) {
            $v = trim((string)($in[$k] ?? ''));
            if ($k === 'map_embed' && $v !== '' && !preg_match('#^<iframe[^>]+src="https://(www\.)?google\.com/maps/embed[^"]*"[^>]*>\s*</iframe>$#i', $v)) {
                flash('Map embed must be a Google Maps <iframe> embed code — it was not saved.', 'danger');
                continue;
            }
            if ($k === 'installment_first_percent' && (!is_numeric($v) || $v < 1 || $v > 99)) {
                flash('First installment must be a number between 1 and 99 — it was not changed.', 'danger');
                continue;
            }
            if ($k === 'lab_pass_mark' || $k === 'pass_mark') $v = (string)max(0, min(100, (int)$v));
            $save->execute([$k, $v]);
        }
    }

    /* Logos */
    foreach (['logo' => 'logo_file', 'logo_mark' => 'logo_mark_file'] as $key => $field) {
        try {
            if ($path = upload_image($field, 3, 'brand')) $save->execute([$key, $path]);
            elseif (!empty($_POST['rm_' . $key])) $save->execute([$key, '']);
        } catch (RuntimeException $ex) {
            flash('Logo: ' . $ex->getMessage(), 'danger');
        }
    }

    /* Payment accounts: any number of rows; rows with nothing in them are dropped */
    $accts = [];
    $a = $_POST['acct'] ?? [];
    foreach (($a['number'] ?? []) as $i => $_) {
        $row = [
            'bank' => mb_substr(trim((string)($a['bank'][$i] ?? '')), 0, 80), 'name' => mb_substr(trim((string)($a['name'][$i] ?? '')), 0, 120),
            'number' => mb_substr(trim((string)($a['number'][$i] ?? '')), 0, 40), 'note' => mb_substr(trim((string)($a['note'][$i] ?? '')), 0, 160),
        ];
        if ($row['bank'] !== '' || $row['number'] !== '' || $row['name'] !== '' || $row['note'] !== '') $accts[] = $row;
    }
    $save->execute(['payment_accounts', json_encode($accts, JSON_UNESCAPED_UNICODE)]);

    flash('Settings saved.');
    redirect('admin/settings.php');
}

$title = 'Site settings';
$nav = 'settings';
require __DIR__ . '/_top.php';

$accts = payment_accounts_all();
while (count($accts) < 3) $accts[] = ['bank' => '', 'name' => '', 'number' => '', 'note' => ''];

/** Renders one group of plain fields. */
$renderGroup = function (string $g, array $fields) {
    echo '<section class="card admin-form"><h2>' . e($g) . '</h2>';
    foreach ($fields as $k => $f) {
        echo '<div class="field"><label for="s_' . $k . '">' . e($f[0]) . '</label>';
        if (($f[1] ?? '') === 'textarea') echo '<textarea id="s_' . $k . '" name="s[' . $k . ']" rows="3">' . e(setting($k)) . '</textarea>';
        else echo '<input id="s_' . $k . '" name="s[' . $k . ']" value="' . e(setting($k)) . '">';
        echo '</div>';
    }
    echo '</section>';
};
?>
<form method="post" class="form" enctype="multipart/form-data">
  <?= csrf_field() ?>

  <?php $renderGroup('Brand', $groups['Brand']); ?>

  <section class="card admin-form">
    <h2>Logo</h2>
    <p class="muted small">Upload your logo as a PNG, JPG or WEBP. If you upload nothing, the 360 GLOBAL NETWORK LIMITED logo that came with the site is used.</p>
    <div class="logo-row">
      <div class="field">
        <label for="logo_file">Full logo (website header, footer, printed slip)</label>
        <div class="logo-prev"><img src="<?= e(logo_url()) ?>" alt="Current logo"></div>
        <input id="logo_file" type="file" name="logo_file" accept="image/png,image/jpeg,image/webp">
        <?php if (setting('logo') !== ''): ?><label class="check"><input type="checkbox" name="rm_logo" value="1"> Go back to the default logo</label><?php endif; ?>
      </div>
      <div class="field">
        <label for="logo_mark_file">Globe / symbol only (loading screen, browser tab icon, admin menu)</label>
        <div class="logo-prev dark"><img src="<?= e(logo_mark_url()) ?>" alt="Current symbol"></div>
        <input id="logo_mark_file" type="file" name="logo_mark_file" accept="image/png,image/jpeg,image/webp">
        <small class="help">A square image with a transparent background works best.</small>
        <?php if (setting('logo_mark') !== ''): ?><label class="check"><input type="checkbox" name="rm_logo_mark" value="1"> Go back to the default symbol</label><?php endif; ?>
      </div>
    </div>
  </section>

  <?php foreach (['Homepage', 'Contact'] as $g) $renderGroup($g, $groups[$g]); ?>
  <?php $renderGroup('Academy, instalments and refund notice', $groups['Academy, instalments and refund notice']); ?>

  <section class="card admin-form">
    <h2>Payment accounts</h2>
    <p class="muted small">Every account filled in here is printed on the learner registration slip and shown on paid course pages. Three are ready for you; use “Add another account” for more. Leave a row empty to remove it.</p>
    <div id="acctRows">
      <?php foreach ($accts as $i => $a): ?>
        <div class="acct-row">
          <label>Bank<input name="acct[bank][]" value="<?= e($a['bank']) ?>" placeholder="e.g. GTBank" maxlength="80"></label>
          <label>Account number<input name="acct[number][]" value="<?= e($a['number']) ?>" inputmode="numeric" maxlength="40"></label>
          <label>Account name<input name="acct[name][]" value="<?= e($a['name']) ?>" placeholder="e.g. 360 Global Network Limited" maxlength="120"></label>
          <label>Note (optional)<input name="acct[note][]" value="<?= e($a['note']) ?>" placeholder="e.g. Mobile money" maxlength="160"></label>
        </div>
      <?php endforeach; ?>
    </div>
    <button type="button" class="btn btn-outline btn-sm" id="addAcct"><i class="bi bi-plus-lg"></i> Add another account</button>
  </section>

  <section class="card admin-form">
    <h2>Other setup pages</h2>
    <p class="muted small">AI marking (free): <a href="<?= url('admin/ai-setup.php') ?>">AI marking setup</a> (administrators and instructors). Sign-up emails and password reset: <a href="<?= url('admin/email-setup.php') ?>">Email setup</a>. Certificates for offline learners: <a href="<?= url('admin/certificates.php') ?>">Certificate setup</a>.</p>
  </section>

  <?php $renderGroup('Social links', $groups['Social links']); ?>
  <div class="form-actions sticky"><button class="btn btn-primary"><i class="bi bi-check2"></i> Save settings</button></div>
</form>
<script>
(function () {
  var rows = document.getElementById('acctRows');
  document.getElementById('addAcct').addEventListener('click', function () {
    var c = rows.lastElementChild.cloneNode(true);
    c.querySelectorAll('input').forEach(function (i) { i.value = ''; });
    rows.appendChild(c); c.querySelector('input').focus();
  });
})();
</script>
<?php require __DIR__ . '/_bottom.php'; ?>
