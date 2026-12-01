<?php
require_once __DIR__ . '/../includes/bootstrap.php';
if (empty($_SESSION['admin_id'])) { header('Location: login.php'); exit; }
$q = $pdo->prepare('SELECT id,name,email FROM admins WHERE id=? LIMIT 1');
$q->execute([(int)$_SESSION['admin_id']]);
$admin = $q->fetch();
if (!$admin) { unset($_SESSION['admin_id']); header('Location: login.php'); exit; }
function admin_header(string $title): void { ?>
<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title><?= e($title) ?> - Administration</title><link rel="stylesheet" href="../assets/style.css"><style>.admin-wrap{max-width:1200px;margin:30px auto;padding:16px}.admin-nav{display:flex;gap:14px;flex-wrap:wrap;margin:16px 0}.admin-nav a,.admin-btn{padding:9px 13px;background:#202b3c;color:#fff;border-radius:6px;text-decoration:none;border:0;cursor:pointer}.admin-table{width:100%;border-collapse:collapse;background:#fff;color:#222}.admin-table th,.admin-table td{padding:10px;border-bottom:1px solid #ddd;text-align:left;vertical-align:top}.admin-table-wrap{overflow:auto}.admin-panel{background:#fff;color:#222;padding:20px;border-radius:10px;margin:15px 0}.admin-panel input,.admin-panel textarea,.admin-panel select{width:100%;padding:10px;margin:5px 0 12px;box-sizing:border-box}.tag{padding:4px 8px;border-radius:5px;background:#fff0c9}.danger{background:#9d3030}.success{background:#176b40}.admin-actions{display:flex;gap:8px;flex-wrap:wrap}</style></head><body><main class="admin-wrap"><h1>Administration</h1><p>Signed in as <?= e($admin['name']) ?> (<?= e($admin['email']) ?>)</p><nav class="admin-nav"><a href="index.php">Overview</a><a href="recoveries.php">Recoveries</a><a href="updates.php">Payment verifications</a><a href="logout.php">Sign out</a></nav><?php show_flash(); ?>
<?php }
function admin_footer(): void { echo '</main></body></html>'; }
function admin_post_guard(): void { verify_csrf(); }
