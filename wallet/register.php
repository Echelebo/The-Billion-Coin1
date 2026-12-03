<?php
require __DIR__ . '/includes/bootstrap.php';
if (current_user()) { header('Location: ' . url('dashboard.php')); exit; }
$errors = [];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $name = trim($_POST['name'] ?? '');
    $username = strtolower(trim($_POST['username'] ?? ''));
    $email = strtolower(trim($_POST['email'] ?? ''));
    $phone = trim($_POST['phone'] ?? '');
    $password = $_POST['password'] ?? '';
    $confirm = $_POST['confirm_password'] ?? '';

    if ($name === '' || mb_strlen($name) > 255) $errors[] = 'Enter your name.';
    if (!preg_match('/^[a-z0-9_]{3,30}$/', $username)) $errors[] = 'Username must be 3–30 characters (letters, numbers and underscores).';
    if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 255) $errors[] = 'Enter a valid email address.';
    if (strlen($password) < 10) $errors[] = 'Password must be at least 10 characters.';
    if ($password !== $confirm) $errors[] = 'The passwords do not match.';
    if (strlen($phone) > 255) $errors[] = 'Phone number is too long.';

    if (!$errors) {
        $check = $pdo->prepare('SELECT id FROM users WHERE email = ? OR username = ? LIMIT 1');
        $check->execute([$email, $username]);
        if ($check->fetch()) {
            $errors[] = 'That email or username is already registered.';
        } else {
            $hash = password_hash($password, PASSWORD_DEFAULT);
            $walletAddress = strtoupper(bin2hex(random_bytes(20)));
            $insert = $pdo->prepare("INSERT INTO users (name, username, email, phone, password, walletaddr, balance, exch_balance, role, status, photo, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?, '0', '0', 0, '1', 'user.png', NOW(), NOW())");
            $insert->execute([$name, $username, $email, $phone, $hash, $walletAddress]);
            session_regenerate_id(true);
            $_SESSION['user_id'] = (int)$pdo->lastInsertId();
            flash('success', 'Your account has been created. Transfers and exchange remain disabled until your account is activated.');
            header('Location: ' . url('dashboard.php')); exit;
        }
    }
}
$pageTitle = 'Create account';
$authPage = true;
require __DIR__ . '/includes/header.php';
?>

<style>
/* Full-page background image */
html, body {
    min-height: 100%;
}

body {
    background-image:
        linear-gradient(rgba(0, 0, 0, 0.45), rgba(0, 0, 0, 0.45)),
        url('forbanner.jpg');
    background-size: cover;
    background-position: center center;
    background-repeat: no-repeat;
    background-attachment: fixed;
}

/* Keep the login card readable */
.auth-wrap {
    min-height: 85vh;
    display: flex;
    align-items: center;
    justify-content: center;
    padding: 35px 15px;
}

.auth-card {
    background: rgba(255, 255, 255, 0.96);
    backdrop-filter: blur(8px);
    -webkit-backdrop-filter: blur(8px);
    border-radius: 16px;
}
</style>

<section class="auth-wrap"><div class="auth-card">
  <p class="eyebrow">GET STARTED</p><h1>Create your account</h1><p class="muted">Enter your details to register.</p>
  <?php foreach ($errors as $error): ?><div class="notice error"><?= e($error) ?></div><?php endforeach; ?>
  <form method="post" autocomplete="on">
    <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
    <label>Full name<input name="name" required maxlength="255" value="<?= e($_POST['name'] ?? '') ?>" autocomplete="name"></label>
    <label>Username<input name="username" required minlength="3" maxlength="30" pattern="[A-Za-z0-9_]+" value="<?= e($_POST['username'] ?? '') ?>" autocomplete="username"></label>
    <label>Email address<input type="email" name="email" required maxlength="255" value="<?= e($_POST['email'] ?? '') ?>" autocomplete="email"></label>
    <label>Phone number <span class="muted">(optional)</span><input name="phone" maxlength="255" value="<?= e($_POST['phone'] ?? '') ?>" autocomplete="tel"></label>
    <label>Password<input type="password" name="password" required minlength="10" autocomplete="new-password"></label>
    <label>Confirm password<input type="password" name="confirm_password" required minlength="10" autocomplete="new-password"></label>
    <button class="button full" type="submit">Create account</button>
  </form>
  <p class="form-bottom">Already registered? <a href="<?= e(url('login.php')) ?>">Sign in</a></p>
  <p class="form-bottom">Join others @ <a href="https://t.me/tbc009updateofficial" target="_blank">Telegram Community</a></p>
</div></section>
<?php require __DIR__ . '/includes/footer.php'; ?>
