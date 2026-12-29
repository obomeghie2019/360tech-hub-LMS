<?php
$site = setting('site_name', '360 Tech Hub');
$title = isset($title) ? $title . ' — ' . $site : $site . ' | ' . setting('tagline');
$meta_desc = $meta_desc ?? setting('hero_subtitle');
$active = $active ?? '';
$navServices = rows('SELECT title, slug, icon FROM services WHERE is_active = 1 ORDER BY sort_order, id');
$me = current_user();
?><!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($title) ?></title>
<meta name="description" content="<?= e(excerpt($meta_desc, 160)) ?>">
<link rel="icon" href="<?= e(logo_mark_url()) ?>" type="image/png">
<link rel="preconnect" href="https://fonts.googleapis.com"><link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Sora:wght@500;600;700;800&family=DM+Sans:opsz,wght@9..40,400;9..40,500;9..40,700&display=swap" rel="stylesheet">
<link rel="stylesheet" href="<?= asset('assets/vendor/bootstrap-icons/bootstrap-icons.min.css') ?>">
<link rel="stylesheet" href="<?= asset('assets/css/style.css') ?>">
</head>
<body>
<?= preloader(!empty($splash)) ?>
<?php
// Phone settings can hold several numbers in one line ("+234 812 332 5172 +234 816 900 4095"): show each one on its own.
$phones = array_values(array_filter(array_map('trim', preg_split('/\s*[,;\/]\s*|\s+(?=\+)/', setting('phone')))));
?>
<div class="topbar">
  <div class="container topbar-inner">
    <?php if ($phones): ?>
    <span class="topbar-item"><i class="bi bi-telephone"></i>
      <span class="nums"><?php foreach ($phones as $_ph): ?><a href="tel:<?= e(preg_replace('/[^\d+]/', '', $_ph)) ?>"><?= e($_ph) ?></a><?php endforeach; ?></span>
    </span>
    <?php endif; ?>
    <?php if (setting('email')): ?><span class="topbar-item hide-sm"><i class="bi bi-envelope"></i><a href="mailto:<?= e(setting('email')) ?>"><?= e(setting('email')) ?></a></span><?php endif; ?>
    <?php if (setting('address')): ?><span class="topbar-item addr hide-sm"><i class="bi bi-geo-alt"></i><span><?= e(setting('address')) ?></span></span><?php endif; ?>
  </div>
</div>
<header class="site-header">
  <div class="container nav-inner">
    <a class="brand brand-logo" href="<?= url() ?>" title="<?= e($site) ?> — <?= e(setting('company_name')) ?>">
      <img src="<?= e(logo_url()) ?>" alt="<?= e($site) ?>" height="50">
    </a>
    <button class="nav-toggle" aria-label="Menu" onclick="document.body.classList.toggle('nav-open')"><i class="bi bi-list"></i></button>
    <nav class="main-nav">
      <a href="<?= url() ?>" class="<?= $active === 'home' ? 'on' : '' ?>">Home</a>
      <div class="dropdown">
        <a href="<?= url('services.php') ?>" class="<?= $active === 'services' ? 'on' : '' ?>">Services <i class="bi bi-chevron-down"></i></a>
        <div class="dropdown-menu">
          <?php foreach ($navServices as $_ns): ?>
            <a href="<?= url('service.php?slug=' . urlencode($_ns['slug'])) ?>"><i class="bi <?= e($_ns['icon'] ?: 'bi-gear') ?>"></i> <?= e($_ns['title']) ?></a>
          <?php endforeach; ?>
        </div>
      </div>
      <a href="<?= url('courses.php') ?>" class="<?= $active === 'academy' ? 'on' : '' ?>">Academy</a>
      <a href="<?= url('register-learner.php') ?>" class="<?= $active === 'register' ? 'on' : '' ?>">Registration</a>
      <?php foreach (nav_pages() as $_np): ?>
        <a href="<?= url('page.php?slug=' . urlencode($_np['slug'])) ?>" class="<?= $active === 'page-' . $_np['slug'] ? 'on' : '' ?>"><?= e($_np['title']) ?></a>
      <?php endforeach; ?>
      <a href="<?= url('contact.php') ?>" class="<?= $active === 'contact' ? 'on' : '' ?>">Contact</a>
      <?php if ($me): ?>
        <a class="btn btn-outline btn-sm" href="<?= url(is_admin() ? 'admin/' : 'student/') ?>"><i class="bi bi-person-circle"></i> <?= is_admin() ? 'Dashboard' : 'My Learning' ?></a>
      <?php else: ?>
        <a href="<?= url('login.php') ?>">Login</a>
        <a class="btn btn-primary btn-sm" href="<?= url('register.php') ?>">Enrol now</a>
      <?php endif; ?>
    </nav>
  </div>
</header>
<main>
<?php if (!empty($_SESSION['flash'])): ?><div class="container flash-wrap"><?= show_flash() ?></div><?php endif; ?>
