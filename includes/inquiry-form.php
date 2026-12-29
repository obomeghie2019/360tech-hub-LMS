<?php $svcList = rows('SELECT id, title FROM services WHERE is_active = 1 ORDER BY sort_order, id'); $preset = $preset ?? (int)($_GET['service'] ?? 0); ?>
<form method="post" action="<?= url('contact.php') ?>" class="form">
  <?= csrf_field() ?>
  <input type="text" name="website" class="hp" tabindex="-1" autocomplete="off" aria-hidden="true">
  <label>Full name<input name="name" required maxlength="120" value="<?= e(current_user()['name'] ?? '') ?>"></label>
  <label>Email<input name="email" type="email" required maxlength="190" value="<?= e(current_user()['email'] ?? '') ?>"></label>
  <label>Phone<input name="phone" maxlength="30" value="<?= e(current_user()['phone'] ?? '') ?>"></label>
  <label>Service
    <select name="service_id">
      <option value="">General enquiry</option>
      <?php foreach ($svcList as $o): ?><option value="<?= (int)$o['id'] ?>" <?= $preset == $o['id'] ? 'selected' : '' ?>><?= e($o['title']) ?></option><?php endforeach; ?>
    </select>
  </label>
  <label>Message<textarea name="message" rows="4" required maxlength="5000" placeholder="Tell us about your project, location and timeline"></textarea></label>
  <button class="btn btn-primary btn-block"><i class="bi bi-send"></i> Send request</button>
</form>
