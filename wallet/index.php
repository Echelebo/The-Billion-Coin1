<?php
require __DIR__ . '/includes/bootstrap.php';
header('Location: ' . url(!empty($_SESSION['user_id']) ? 'dashboard.php' : 'login.php'));
exit;
