<?php
/** Admin layout header. Expects $me (current user) and optional $title, $nav. */
$nav = $nav ?? '';
$newInq = (int)val("SELECT COUNT(*) FROM inquiries WHERE status = 'new'");
$pendEnr = (int)val("SELECT COUNT(*) FROM enrollments WHERE status = 'pending'");
$isAdmin = $me['role'] === 'admin';
if ($isAdmin) ensure_site_origin();
$pendReg = (int)val("SELECT COUNT(*) FROM learner_registrations WHERE status = 'pending'");
$links = [
    ['index.php', 'dashboard', 'bi-speedometer2', 'Dashboard', true],
    ['learners.php', 'learners', 'bi-person-vcard', 'Learner Registrations' . ($pendReg ? " <b class=\"pill\">$pendReg</b>" : ''), true],
    ['crud.php?t=tech_skills', 'tech_skills', 'bi-tools', 'Tech Skills', $isAdmin],
    ['attendance.php', 'attendance', 'bi-fingerprint', 'Attendance', true],
    ['crud.php?t=services', 'services', 'bi-grid', 'Services', $isAdmin],
    ['crud.php?t=courses', 'courses', 'bi-journal-code', 'Courses & Lessons', true],
    ['enrollments.php', 'enrollments', 'bi-person-check', 'Enrolments' . ($pendEnr ? " <b class=\"pill\">$pendEnr</b>" : ''), true],
    ['submissions.php', 'submissions', 'bi-clipboard-check', 'Marking', true],
    ['ai-setup.php', 'ai', 'bi-robot', 'AI marking setup', true],
    ['certificates.php', 'certs', 'bi-award', 'Certificate setup', true],
    ['../student/explain.php', 'explain', 'bi-person-video3', 'Explain tasks & labs', true],
    ['inquiries.php', 'inquiries', 'bi-inbox', 'Inquiries' . ($newInq ? " <b class=\"pill\">$newInq</b>" : ''), $isAdmin],
    ['crud.php?t=pages', 'pages', 'bi-file-earmark-text', 'Pages', $isAdmin],
    ['crud.php?t=testimonials', 'testimonials', 'bi-chat-quote', 'Testimonials', $isAdmin],
    ['users.php', 'users', 'bi-people', 'Users', $isAdmin],
    ['email-setup.php', 'email', 'bi-envelope-at', 'Email setup', $isAdmin],
    ['settings.php', 'settings', 'bi-sliders', 'Settings', $isAdmin],
];
?><!doctype html>
<html lang="en">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e(($title ?? 'Dashboard') . ' — Admin · ' . setting('site_name')) ?></title>
<link rel="icon" href="<?= e(logo_mark_url()) ?>" type="image/png">
<link href="https://fonts.googleapis.com/css2?family=Sora:wght@600;700&family=DM+Sans:opsz,wght@9..40,400;9..40,500;9..40,700&display=swap" rel="stylesheet">
<link rel="stylesheet" href="<?= asset('assets/vendor/bootstrap-icons/bootstrap-icons.min.css') ?>">
<link rel="stylesheet" href="<?= asset('assets/vendor/quill/quill.snow.css') ?>">
<link rel="stylesheet" href="<?= asset('assets/css/style.css') ?>">
</head>
<body class="admin">
<?= preloader() ?>
<aside class="admin-side">
  <a class="brand brand-light" href="<?= url('admin/') ?>">
    <img class="brand-mark" src="<?= e(logo_mark_url()) ?>" alt="" width="38" height="38">
    <span><strong><?= e(setting('site_name')) ?></strong><small>Admin CMS</small></span>
  </a>
  <nav>
    <?php foreach ($links as [$href, $key, $icon, $label, $show]): if (!$show) continue; ?>
      <a href="<?= url('admin/' . $href) ?>" class="<?= $nav === $key ? 'on' : '' ?>"><i class="bi <?= $icon ?>"></i> <span><?= $label ?></span></a>
    <?php endforeach; ?>
  </nav>
  <div class="admin-side-foot">
    <a href="<?= url() ?>" target="_blank"><i class="bi bi-box-arrow-up-right"></i> View website</a>
    <a href="<?= url('student/profile.php') ?>"><i class="bi bi-person-gear"></i> <?= e($me['name']) ?></a>
    <a href="<?= url('logout.php') ?>"><i class="bi bi-box-arrow-right"></i> Log out</a>
  </div>
</aside>
<div class="admin-main">
  <header class="admin-top">
    <button class="nav-toggle dark" onclick="document.body.classList.toggle('side-open')" aria-label="Menu"><i class="bi bi-list"></i></button>
    <h1><?= e($title ?? 'Dashboard') ?></h1>
  </header>
  <div class="admin-body">
  <?= show_flash() ?>
