<?php
require __DIR__ . '/includes/bootstrap.php';
$active = 'home';
$services = rows('SELECT * FROM services WHERE is_active = 1 ORDER BY sort_order, id');
$courses = rows('SELECT * FROM courses WHERE is_published = 1 ORDER BY sort_order, id');
$testimonials = rows('SELECT * FROM testimonials WHERE is_active = 1 ORDER BY sort_order, id LIMIT 6');
$splash = true; // full splash screen on the home page
require __DIR__ . '/includes/header.php';
?>
<section class="hero">
  <div class="container hero-grid">
    <div>
      <span class="eyebrow"><?= e(setting('tagline')) ?></span>
      <h1><?= e(setting('hero_title')) ?></h1>
      <p class="lead"><?= e(setting('hero_subtitle')) ?></p>
      <div class="hero-cta">
        <a class="btn btn-primary btn-lg" href="<?= url('register-learner.php') ?>"><i class="bi bi-mortarboard"></i> Register for training</a>
        <a class="btn btn-ghost btn-lg" href="<?= url('contact.php') ?>"><i class="bi bi-chat-dots"></i> Request a service</a>
      </div>
    </div>
    <div class="hero-ring" aria-hidden="true">
      <div class="ring"><span>360°</span></div>
      <?php foreach (array_slice($services, 0, 9) as $i => $s): ?>
        <div class="orbit" style="--i:<?= $i ?>;--n:<?= min(9, count($services)) ?>"><i class="bi <?= e($s['icon'] ?: 'bi-gear') ?>"></i></div>
      <?php endforeach; ?>
    </div>
  </div>
  <div class="container stats">
    <div><strong><?= e(setting('stat_trained')) ?></strong><span>People trained</span></div>
    <div><strong><?= e(setting('stat_projects')) ?></strong><span>Projects delivered</span></div>
    <div><strong><?= e(setting('stat_courses')) ?></strong><span>Courses</span></div>
    <div><strong><?= e(setting('stat_years')) ?></strong><span>Years of service</span></div>
  </div>
</section>

<section class="section">
  <div class="container">
    <div class="section-head">
      <span class="eyebrow">What we do</span>
      <h2>Nine ways we help you win with technology</h2>
      <p>One team for skills, software, infrastructure, security and power.</p>
    </div>
    <div class="card-grid">
      <?php foreach ($services as $s): ?>
        <a class="service-card" href="<?= url('service.php?slug=' . urlencode($s['slug'])) ?>">
          <span class="icon"><i class="bi <?= e($s['icon'] ?: 'bi-gear') ?>"></i></span>
          <h3><?= e($s['title']) ?></h3>
          <p><?= e($s['summary']) ?></p>
          <span class="more">Learn more <i class="bi bi-arrow-right"></i></span>
        </a>
      <?php endforeach; ?>
    </div>
  </div>
</section>

<?php if ($courses): ?>
<section class="section section-alt">
  <div class="container">
    <div class="section-head row-head">
      <div><span class="eyebrow">360 Academy</span><h2>Learn a skill that pays</h2></div>
      <a class="btn btn-outline" href="<?= url('courses.php') ?>">View all courses</a>
    </div>
    <div class="card-grid">
      <?php foreach ($courses as $c) include __DIR__ . '/includes/course-card.php'; ?>
    </div>
  </div>
</section>
<?php endif; ?>

<section class="section">
  <div class="container why">
    <div>
      <span class="eyebrow">Why 360 GLOBAL NETWORK LIMITED</span>
      <h2>Practical people, complete solutions</h2>
      <p>We train the way we work: hands-on, on real equipment and real projects. And when you hire us, the same expertise designs, installs and supports your systems.</p>
      <a class="btn btn-primary" href="<?= url('page.php?slug=about') ?>">About us</a>
    </div>
    <ul class="checks">
      <li><i class="bi bi-check2-circle"></i><div><strong>Hands-on learning</strong><span>Labs, projects and mentorship — not just slides.</span></div></li>
      <li><i class="bi bi-check2-circle"></i><div><strong>Certified completion</strong><span>Verifiable certificates for every completed course.</span></div></li>
      <li><i class="bi bi-check2-circle"></i><div><strong>End-to-end delivery</strong><span>Survey, design, supply, install, train and support.</span></div></li>
      <li><i class="bi bi-check2-circle"></i><div><strong>After-sales support</strong><span>Maintenance plans for CCTV, solar and automation.</span></div></li>
    </ul>
  </div>
</section>

<?php if ($testimonials): ?>
<section class="section section-dark">
  <div class="container">
    <div class="section-head"><span class="eyebrow">Testimonials</span><h2>What people say</h2></div>
    <div class="card-grid">
      <?php foreach ($testimonials as $t): ?>
        <figure class="quote">
          <i class="bi bi-quote"></i>
          <blockquote><?= e($t['message']) ?></blockquote>
          <figcaption><strong><?= e($t['name']) ?></strong><span><?= e($t['role']) ?></span></figcaption>
        </figure>
      <?php endforeach; ?>
    </div>
  </div>
</section>
<?php endif; ?>

<section class="section">
  <div class="container cta-band">
    <div>
      <h2>Have a project or want to train your team?</h2>
      <p>Tell us what you need. We'll reply with a plan and a quote.</p>
    </div>
    <a class="btn btn-primary btn-lg" href="<?= url('contact.php') ?>">Get a free quote</a>
  </div>
</section>
<?php require __DIR__ . '/includes/footer.php'; ?>
