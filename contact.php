<?php
require __DIR__ . '/includes/bootstrap.php';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $ref = $_SERVER['HTTP_REFERER'] ?? '';
    $back = ($ref && parse_url($ref, PHP_URL_HOST) === explode(':', $_SERVER['HTTP_HOST'] ?? '')[0]) ? $ref : url('contact.php');
    if (!empty($_POST['website'])) redirect('contact.php'); // spam honeypot
    $name = trim($_POST['name'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $msg = trim($_POST['message'] ?? '');
    $sid = (int)($_POST['service_id'] ?? 0) ?: null;
    if ($name === '' || !filter_var($email, FILTER_VALIDATE_EMAIL) || $msg === '') {
        flash('Please enter your name, a valid email and a message.', 'danger');
    } else {
        if ($sid && !val('SELECT id FROM services WHERE id = ?', [$sid])) $sid = null;
        $subject = $sid ? 'Service request: ' . val('SELECT title FROM services WHERE id = ?', [$sid]) : 'General enquiry';
        q('INSERT INTO inquiries (name, email, phone, service_id, subject, message) VALUES (?,?,?,?,?,?)',
            [mb_substr($name, 0, 120), mb_substr($email, 0, 190), mb_substr(trim($_POST['phone'] ?? ''), 0, 30), $sid, $subject, mb_substr($msg, 0, 5000)]);
        // Optional email notification (works on most cPanel hosts)
        if (setting('email') && function_exists('mail')) {
            @mail(setting('email'), '[' . setting('site_name') . '] ' . $subject, "From: $name <$email>\nPhone: " . ($_POST['phone'] ?? '') . "\n\n$msg");
        }
        flash('Thank you! Your request has been received. We will contact you shortly.');
    }
    header('Location: ' . $back);
    exit;
}
$active = 'contact';
$title = 'Contact Us';
require __DIR__ . '/includes/header.php';
?>
<section class="page-hero"><div class="container">
  <span class="eyebrow">Contact</span>
  <h1>Let's talk about your project</h1>
  <p>Request a quote, book training for your team, or ask a question.</p>
</div></section>
<section class="section"><div class="container two-col">
  <div class="panel"><h3>Send us a message</h3><?php include __DIR__ . '/includes/inquiry-form.php'; ?></div>
  <aside>
    <div class="panel contact-list">
      <h3>Reach us directly</h3>
      <p><i class="bi bi-geo-alt"></i><span><?= e(setting('address')) ?></span></p>
      <p><i class="bi bi-telephone"></i><a href="tel:<?= e(preg_replace('/[^\d+]/', '', setting('phone'))) ?>"><?= e(setting('phone')) ?></a></p>
      <p><i class="bi bi-envelope"></i><a href="mailto:<?= e(setting('email')) ?>"><?= e(setting('email')) ?></a></p>
      <p><i class="bi bi-clock"></i><span><?= e(setting('office_hours')) ?></span></p>
      <?php if (setting('whatsapp')): ?>
        <a class="btn btn-whatsapp btn-block" href="https://wa.me/<?= e(preg_replace('/\D/', '', setting('whatsapp'))) ?>" target="_blank" rel="noopener"><i class="bi bi-whatsapp"></i> Chat on WhatsApp</a>
      <?php endif; ?>
    </div>
    <?php if (setting('map_embed')): ?><div class="panel map"><?= setting('map_embed') ?></div><?php endif; ?>
  </aside>
</div></section>
<?php require __DIR__ . '/includes/footer.php'; ?>
