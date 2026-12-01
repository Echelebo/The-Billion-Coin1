<?php
require __DIR__ . '/includes/bootstrap.php';
$user = require_login(); $uid = (int)$user['id']; $errors = [];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = $_POST['action'] ?? '';
    if ($action === 'profile') {
        $name = trim($_POST['name'] ?? ''); $phone = trim($_POST['phone'] ?? '');
        if ($name === '' || mb_strlen($name) > 255) $errors[] = 'Enter a valid name.';
        if (strlen($phone) > 255) $errors[] = 'Phone number is too long.';
        if (!$errors) {
            $q = $pdo->prepare('UPDATE users SET name = ?, phone = ?, updated_at = NOW() WHERE id = ?');
            $q->execute([$name, $phone, $uid]); flash('success', 'Profile updated.');
            header('Location: ' . url('profile.php')); exit;
        }
    } elseif ($action === 'password') {
        $current = $_POST['current_password'] ?? ''; $new = $_POST['new_password'] ?? ''; $confirm = $_POST['confirm_password'] ?? '';
        $q = $pdo->prepare('SELECT password FROM users WHERE id = ?'); $q->execute([$uid]); $hash = $q->fetchColumn();
        if (!$hash || !password_verify($current, $hash)) $errors[] = 'Current password is incorrect.';
        if (strlen($new) < 10) $errors[] = 'New password must be at least 10 characters.';
        if ($new !== $confirm) $errors[] = 'New passwords do not match.';
        if (!$errors) {
            $q = $pdo->prepare('UPDATE users SET password = ?, updated_at = NOW() WHERE id = ?');
            $q->execute([password_hash($new, PASSWORD_DEFAULT), $uid]);
            session_regenerate_id(true); flash('success', 'Password changed successfully.');
            header('Location: ' . url('profile.php')); exit;
        }
    }
}
$q = $pdo->prepare('SELECT name, username, email, phone FROM users WHERE id = ?'); $q->execute([$uid]); $profile = $q->fetch();
$pageTitle = 'Profile';
require __DIR__ . '/includes/header.php';
?>
<div class="page-heading"><p class="eyebrow">SETTINGS</p><h1>Your profile</h1><p class="muted">Update your contact details and password.</p></div>
<?php foreach ($errors as $error): ?><div class="notice error"><?= e($error) ?></div><?php endforeach; ?>
<div class="profile-grid"><section class="panel"><h2>Personal information</h2><form method="post"><input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>"><input type="hidden" name="action" value="profile">
<label>Full name<input name="name" required maxlength="255" value="<?= e($profile['name']) ?>"></label>
<label>Username<input value="<?= e($profile['username']) ?>" disabled></label>
<label>Email address<input value="<?= e($profile['email']) ?>" disabled></label>
<label>Phone number<input name="phone" maxlength="255" value="<?= e($profile['phone']) ?>"></label>
<button class="button" type="submit">Save profile</button></form></section>
<section class="panel"><h2>Change password</h2><form method="post"><input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>"><input type="hidden" name="action" value="password">
<label>Current password<input type="password" name="current_password" required autocomplete="current-password"></label>
<label>New password<input type="password" name="new_password" required minlength="10" autocomplete="new-password"></label>
<label>Confirm new password<input type="password" name="confirm_password" required minlength="10" autocomplete="new-password"></label>
<button class="button" type="submit">Update password</button></form></section></div>
<?php require __DIR__ . '/includes/footer.php'; ?>
