</main>
<footer class="site-footer">
  <div class="container footer-grid">
    <div>
      <a class="footer-logo" href="<?= url() ?>"><img src="<?= e(logo_url()) ?>" alt="<?= e(setting('site_name', '360 Tech Hub')) ?>" height="46"></a>
      <p class="footer-co"><?= e(setting('company_name')) ?></p>
      <p class="footer-tag"><?= e(setting('tagline')) ?></p>
      <div class="socials">
        <?php foreach (['facebook' => 'bi-facebook', 'instagram' => 'bi-instagram', 'linkedin' => 'bi-linkedin', 'x' => 'bi-twitter-x'] as $k => $ic): if (setting($k)): ?>
          <a href="<?= e(setting($k)) ?>" target="_blank" rel="noopener" aria-label="<?= e($k) ?>"><i class="bi <?= $ic ?>"></i></a>
        <?php endif; endforeach; ?>
      </div>
    </div>
    <div>
      <h4>Services</h4>
      <?php foreach (rows('SELECT title, slug FROM services WHERE is_active = 1 ORDER BY sort_order, id') as $_fs): ?>
        <a href="<?= url('service.php?slug=' . urlencode($_fs['slug'])) ?>"><?= e($_fs['title']) ?></a>
      <?php endforeach; ?>
    </div>
    <div>
      <h4>Academy</h4>
      <a href="<?= url('register-learner.php') ?>">Learner registration</a>
      <a href="<?= url('courses.php') ?>">All courses</a>
      <a href="<?= url('register.php') ?>">Create account</a>
      <a href="<?= url('student/') ?>">Student portal</a>
      <a href="<?= url('verify.php') ?>">Verify a certificate</a>
      <?php foreach (rows('SELECT title, slug FROM pages WHERE is_published = 1 AND show_in_menu = 0 ORDER BY sort_order') as $_fp): ?>
        <a href="<?= url('page.php?slug=' . urlencode($_fp['slug'])) ?>"><?= e($_fp['title']) ?></a>
      <?php endforeach; ?>
    </div>
    <div>
      <h4>Contact</h4>
      <p><i class="bi bi-geo-alt"></i> <?= e(setting('address')) ?></p>
      <p><i class="bi bi-telephone"></i> <?= e(setting('phone')) ?></p>
      <p><i class="bi bi-envelope"></i> <?= e(setting('email')) ?></p>
      <p><i class="bi bi-clock"></i> <?= e(setting('office_hours')) ?></p>
    </div>
  </div>
  <div class="container footer-bottom">
    &copy; <?= date('Y') ?> <?= e(setting('company_name', '360 Global Network Limited')) ?>. All rights reserved.
  </div>
</footer>
<?php if (setting('whatsapp')): ?>
<a class="wa-float" href="https://wa.me/<?= e(preg_replace('/\D/', '', setting('whatsapp'))) ?>" target="_blank" rel="noopener" aria-label="Chat on WhatsApp"><i class="bi bi-whatsapp"></i></a>
<?php endif; ?>
<script src="<?= asset('assets/js/app.js') ?>"></script>
</body>
</html>
