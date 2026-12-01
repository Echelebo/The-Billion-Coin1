<?php
$pageTitle = $pageTitle ?? 'Dashboard';
$user = current_user();
?>
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($pageTitle) ?> · <?= e($config['app_name']) ?></title>
<link rel="icon" type="image/png" href="<?= e(url('assets/logo.png')) ?>">
<link rel="stylesheet" href="<?= e(url('assets/style.css')) ?>">
</head>
<body>
<header class="topbar">
  <a class="brand" href="<?= e(url($user ? 'dashboard.php' : 'login.php')) ?>"><img src="<?= e(url('assets/logo.png')) ?>" alt="" style="height:34px;vertical-align:middle;margin-right:8px"><?= e($config['app_name']) ?></a>
  <?php if ($user): ?>
  <nav><a href="<?= e(url('dashboard.php')) ?>">Overview</a><a href="<?= e(url('activity.php')) ?>">Activity</a><a href="<?= e(url('profile.php')) ?>">Profile</a><a href="<?= e(url('recovery.php')) ?>">Recover TBC</a><a href="<?= e(url('updates.php')) ?>">Update Services</a><a class="nav-logout" href="<?= e(url('logout.php')) ?>">Sign out</a></nav>
  <?php else: ?>
  <nav><a href="<?= e(url('login.php')) ?>">Sign in</a><a href="<?= e(url('register.php')) ?>">Create account</a></nav>
  <?php endif; ?>
</header>
<main class="container">
<?php show_flash(); ?>
