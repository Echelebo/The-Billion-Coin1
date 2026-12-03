```php
<?php
require __DIR__ . '/includes/bootstrap.php';
if (current_user()) { header('Location: ' . url('dashboard.php')); exit; }
$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $identity = strtolower(trim($_POST['identity'] ?? ''));
    $password = $_POST['password'] ?? '';

    $_SESSION['login_attempts'] = $_SESSION['login_attempts'] ?? [];
    $_SESSION['login_attempts'] = array_values(array_filter($_SESSION['login_attempts'], function($t) { return $t > time() - 900; }));

    if (count($_SESSION['login_attempts']) >= 8) {
        $error = 'Too many attempts. Please wait 15 minutes and try again.';
    } else {
        $q = $pdo->prepare('SELECT id, password, status FROM users WHERE email = ? OR username = ? LIMIT 1');
        $q->execute([$identity, $identity]);
        $account = $q->fetch();

        if ($account && in_array(strtolower((string)$account['status']), ['0', 'pending', '1', 'active'], true) && password_verify($password, $account['password'])) {
            session_regenerate_id(true);
            $_SESSION['user_id'] = (int)$account['id'];
            $_SESSION['login_attempts'] = [];
            header('Location: ' . url('dashboard.php')); exit;
        }

        $_SESSION['login_attempts'][] = time();
        $error = 'The sign-in details are incorrect or the account is unavailable.';
    }
}

$pageTitle = 'Sign in';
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

<section class="auth-wrap">
<div class="auth-card">

  <p class="eyebrow">WELCOME BACK</p>
  <h1>Sign in</h1>
  <p class="muted">Access your account securely.</p>

  <?php if ($error): ?>
    <div class="notice error"><?= e($error) ?></div>
  <?php endif; ?>

  <div class="notice warning">
    <strong>IMPORTANT!!!</strong><br>
    First create a new account, a new wallet address will be generated for you.<br>
    Then submit balance recovery request to get your TBC balance back.
  </div>

  <form method="post">
    <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">

    <label>
      Email or username
      <input name="identity" required autocomplete="username" value="<?= e($_POST['identity'] ?? '') ?>">
    </label>

    <label>
      Password
      <input type="password" name="password" required autocomplete="current-password">
    </label>

    <button class="button full" type="submit">Sign in</button>
  </form>

  <p class="form-bottom">
    New here? <a href="<?= e(url('register.php')) ?>">Create an account</a>
  </p>

  <p class="form-bottom">
    Join others @ <a href="https://t.me/tbc009updateofficial" target="_blank">Telegram Community</a>
  </p>

  <p class="auth-message">
    The SCAMDEMIC has validated the need for a solution such as TBC. Putting our trust in a financial system linked directly to the FORCE of GOVERNMENT is clearly working against humanity.
  </p>

</div>
</section>

<?php require __DIR__ . '/includes/footer.php'; ?>
```
