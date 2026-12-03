<?php
declare(strict_types=1);
require __DIR__ . '/includes/bootstrap.php';
$user = require_login();
$uid = (int)$user['id'];

// Fetch the current account data directly, including its wallet address.
$meQuery = $pdo->prepare('SELECT id, name, username, email, balance, status, walletaddr FROM users WHERE id = ? LIMIT 1');
$meQuery->execute([$uid]);
$me = $meQuery->fetch();

$meuQuery = $pdo->prepare('SELECT user_id, status FROM updates WHERE user_id = ? LIMIT 1');
$meuQuery->execute([$uid]);
$meu = $meuQuery->fetch();

if (!$me) { http_response_code(403); exit('Account not found.'); }
$walletAddress = (string)($me['walletaddr'] ?? '');
$isActive = (string)$me['status'] === '1';
$isActives = (string)$meu['status'] === '1';
$sendError = '';
$recipientAddress = '';
$amountInput = '';
$currency = 'TBC';

// Fixed display denominations requested for the portal. USD is a denomination,
// not a live market price or a blockchain conversion rate.
$kringlesPerTbc = '416000';
$usdPerTbc = '4160000';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $recipientRaw = $_POST['recipient_wallet'] ?? '';
    $amountRaw = $_POST['amount'] ?? '';
    $currencyRaw = $_POST['currency'] ?? '';
    $recipientAddress = is_string($recipientRaw) ? trim($recipientRaw) : '';
    $amountInput = is_string($amountRaw) ? trim($amountRaw) : '';
    $currency = is_string($currencyRaw) ? strtoupper(trim($currencyRaw)) : '';

    if (!$isActives) {
        $sendError = 'Sending is unavailable because your account is not active.';
    } elseif (!in_array($currency, ['TBC', 'KRINGLE', 'USD'], true)) {
        $sendError = 'Please select TBC, Kringle or USD.';
    } elseif (!preg_match('/^(?:0|[1-9]\d{0,17})(?:\.\d{1,12})?$/', $amountInput) || (float)$amountInput <= 0) {
        $sendError = 'Enter a positive amount with up to 12 decimal places.';
    } elseif ($recipientAddress === '' || strlen($recipientAddress) > 200) {
        $sendError = 'Enter the recipient wallet address.';
    } elseif ($walletAddress !== '' && hash_equals(strtolower($walletAddress), strtolower($recipientAddress))) {
        $sendError = 'You cannot send funds to your own wallet address.';
    } else {
        try {
            // Convert the selected denomination to the TBC ledger unit in MySQL DECIMAL arithmetic.
            if ($currency === 'KRINGLE') {
                $conversion = $pdo->prepare('SELECT CAST(CAST(? AS DECIMAL(30,12)) / 416000 AS DECIMAL(30,12))');
            } elseif ($currency === 'USD') {
                $conversion = $pdo->prepare('SELECT CAST(CAST(? AS DECIMAL(30,12)) / 4160000 AS DECIMAL(30,12))');
            } else {
                $conversion = $pdo->prepare('SELECT CAST(? AS DECIMAL(30,12))');
            }
            $conversion->execute([$amountInput]);
            $amountTbc = (string)$conversion->fetchColumn();
            if ($amountTbc === '' || (float)$amountTbc <= 0) {
                throw new DomainException('The amount is too small to represent in the TBC ledger.');
            }

            $pdo->beginTransaction();
            // Find recipient by exact wallet address, then lock both accounts in ID order.
            $recipientQuery = $pdo->prepare('SELECT id FROM users WHERE walletaddr = ? LIMIT 1');
            $recipientQuery->execute([$recipientAddress]);
            $recipientId = (int)$recipientQuery->fetchColumn();
            if ($recipientId < 1) throw new DomainException('No account was found for that wallet address. Check the address and try again.');
            if ($recipientId === $uid) throw new DomainException('You cannot send funds to your own account.');

            $ids = [$uid, $recipientId];
            sort($ids, SORT_NUMERIC);
            $lock = $pdo->prepare('SELECT id, walletaddr, balance, status FROM users WHERE id IN (?, ?) ORDER BY id FOR UPDATE');
            $lock->execute($ids);
            $locked = [];
            foreach ($lock->fetchAll() as $row) $locked[(int)$row['id']] = $row;
            if (!isset($locked[$uid], $locked[$recipientId])) throw new DomainException('One of the accounts could not be loaded.');
            if ((string)$locked[$uid]['status'] !== '1' || (string)$locked[$recipientId]['status'] !== '1') {
                throw new DomainException('Both sender and recipient accounts must be active.');
            }
            if (strcasecmp((string)$locked[$recipientId]['walletaddr'], $recipientAddress) !== 0) {
                throw new DomainException('The recipient wallet address could not be confirmed.');
            }

            // Debit only when sufficient funds are available. Both updates and ledger entries commit together.
            $debit = $pdo->prepare("UPDATE users SET balance = CAST(CAST(balance AS DECIMAL(30,12)) - CAST(? AS DECIMAL(30,12)) AS CHAR), updated_at = NOW() WHERE id = ? AND CAST(balance AS DECIMAL(30,12)) >= CAST(? AS DECIMAL(30,12))");
            $debit->execute([$amountTbc, $uid, $amountTbc]);
            if ($debit->rowCount() !== 1) throw new DomainException('Insufficient TBC balance for this transfer.');

            $credit = $pdo->prepare("UPDATE users SET balance = CAST(CAST(balance AS DECIMAL(30,12)) + CAST(? AS DECIMAL(30,12)) AS CHAR), updated_at = NOW() WHERE id = ? AND status = '1'");
            $credit->execute([$amountTbc, $recipientId]);
            if ($credit->rowCount() !== 1) throw new RuntimeException('The recipient balance could not be updated.');

            $reference = 'send-' . bin2hex(random_bytes(12));
            $shownCurrency = $currency === 'KRINGLE' ? 'Kringle' : $currency;
            $description = 'Internal wallet transfer: ' . $amountInput . ' ' . $shownCurrency;
            $insert = $pdo->prepare('INSERT INTO transactions (user_id, amount, type, ref, description, created_at, updated_at) VALUES (?, ?, ?, ?, ?, NOW(), NOW())');
            $insert->execute([$uid, $amountTbc, 'debit', $reference, $description . ' sent to ' . $recipientAddress]);
            $insert->execute([$recipientId, $amountTbc, 'credit', $reference, $description . ' received from ' . (string)$locked[$uid]['walletaddr']]);

            $pdo->commit();
            flash('success', 'Your TBC transfer was completed successfully.');
            header('Location: ' . url('dashboard.php'));
            exit;
        } catch (DomainException $ex) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            $sendError = $ex->getMessage();
        } catch (Throwable $ex) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            error_log('Wallet send failed: ' . $ex->getMessage());
            $sendError = 'The transfer could not be completed due to a system error. No transfer should be assumed; please check your activity or contact support.';
        }
    }
}

// Refresh balance after any request and load recent activity.
$balanceQuery = $pdo->prepare('SELECT balance FROM users WHERE id = ?');
$balanceQuery->execute([$uid]);
$tbcBalance = (string)($balanceQuery->fetchColumn() ?: '0');
$recentQuery = $pdo->prepare('SELECT amount, type, description, created_at FROM transactions WHERE user_id = ? ORDER BY id DESC LIMIT 6');
$recentQuery->execute([$uid]);
$recent = $recentQuery->fetchAll();
$pageTitle = 'Overview';
require __DIR__ . '/includes/header.php';
?>

<style>

    .disabled-link {
    opacity: 0.45;
    cursor: not-allowed;
    pointer-events: none;
    filter: grayscale(100%);
}

/* Responsive statistics cards */
.stats-grid {
    display: grid;
    grid-template-columns: repeat(3, minmax(0, 1fr));
    gap: 16px;
    width: 100%;
    max-width: 100%;
    box-sizing: border-box;
}

.stat-card {
    min-width: 0;
    max-width: 100%;
    width: 100%;
    box-sizing: border-box;
    overflow: hidden;
}

.stat-card strong {
    display: block;
    max-width: 100%;
    overflow-wrap: anywhere;
    word-break: break-word;
    white-space: normal;
}

.wallet-short {
    overflow-wrap: anywhere;
    word-break: break-all;
    font-size: 14px;
}

.balance-card select {
    max-width: 100%;
    box-sizing: border-box;
}

.stat-card small {
    display: block;
    max-width: 100%;
    overflow-wrap: anywhere;
    line-height: 1.5;
}

/* Mobile layout */
@media (max-width: 768px) {
    .stats-grid {
        grid-template-columns: minmax(0, 1fr);
        gap: 12px;
    }

    .stat-card {
        width: 100%;
        min-width: 0;
    }
}

</style>
<div class="welcome"><div><p class="eyebrow">ACCOUNT OVERVIEW</p><h1>Hello, <?= e($me['name'] ?: $me['username']) ?></h1><p class="muted">Your account balance and wallet activity.</p></div><a class="button button-light" href="<?= e(url('profile.php')) ?>">Manage profile</a></div>

<div class="stats-grid">
  <article class="stat-card primary balance-card">
    <label for="balance-currency">Available balance</label>

    <select id="balance-currency" aria-label="Balance currency">
      <option value="TBC">TBC</option>
      <option value="Kringle">Kringle</option>
      <option value="USD">USD</option>
    </select>

    <strong id="balance-display" data-tbc="<?= e($tbcBalance) ?>">
      <?= e(number_format((float)$tbcBalance, 8)) ?> TBC
    </strong>

    <small>Fixed portal denominations: 1 TBC = 416,000 Kringles = $4,160,000.</small>
  </article>

  <article class="stat-card">
    <span>Account status</span>
    <strong><?= $isActives ? 'Active' : 'Inactive' ?></strong>
    <small>Sending requires an active account.</small>
  </article>

  <article class="stat-card">
    <span>Wallet address</span>
    <strong class="wallet-short">
      <?= e($walletAddress ?: 'Not available') ?>
    </strong>
    <small>Your account's wallet identifier</small>
  </article>
</div>

<div class="content-grid dashboard-grid">
  <section class="panel">
    <div class="panel-head"><div><h2>Send TBC</h2><p class="muted">Send to another registered user by wallet address.</p></div></div>
    <?php if ($sendError !== ''): ?><div class="notice error"><?= e($sendError) ?></div><?php endif; ?>
    <?php if (!$isActives): ?><div class="notice warning">Your account is inactive. Sending is disabled.</div><?php endif; ?>
    <?php if ($walletAddress !== ''): ?><div class="wallet-address"><span><?= e($walletAddress) ?></span><button type="button" class="copy-button" data-copy="<?= e($walletAddress) ?>" aria-label="Copy wallet address" title="Copy wallet address">Copy</button></div><?php endif; ?>
    <form method="post" class="send-form" autocomplete="off">
      <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
      <label>Recipient wallet address<input name="recipient_wallet" maxlength="200" required value="<?= e($recipientAddress) ?>" <?= $isActives ? '' : 'disabled' ?> placeholder="Enter recipient's wallet address"></label>
      <div class="send-fields"><label>Amount<input name="amount" type="number" min="0.000000000001" step="any" inputmode="decimal" required value="<?= e($amountInput) ?>" <?= $isActive ? '' : 'disabled' ?> placeholder="Enter amount"></label>
      <label>Currency<select name="currency" <?= $isActives ? '' : 'disabled' ?>><option value="TBC" <?= $currency === 'TBC' ? 'selected' : '' ?>>TBC</option><option value="KRINGLE" <?= $currency === 'KRINGLE' ? 'selected' : '' ?>>Kringle</option><option value="USD" <?= $currency === 'USD' ? 'selected' : '' ?>>USD</option></select></label></div>
      <button class="button" type="submit" <?= $isActives ? '' : 'disabled' ?>>Send</button>
      <?php if ($isActives): ?>
    <a class="button button-light"
       href="https://thebillioncoin.online"
       target="_blank"
       rel="noopener noreferrer">
        Exchange
    </a>
<?php else: ?>
    <a class="button button-light disabled-link"
       href="#"
       aria-disabled="true"
       tabindex="-1"
       onclick="return false;">
        Exchange
    </a>
<?php endif; ?>
    </form>

  </section>
  <section class="panel">
    <div class="panel-head"><div><h2>Recent activity</h2><p class="muted">Latest transaction entries</p></div><a href="<?= e(url('activity.php')) ?>">View history</a></div>
    <?php if (!$recent): ?><div class="empty">No transaction activity is recorded yet.</div><?php else: ?><div class="table-wrap"><table><thead><tr><th>Details</th><th>Type</th><th>TBC</th><th>Date</th></tr></thead><tbody><?php foreach ($recent as $row): ?><tr><td><?= e($row['description']) ?></td><td><?= e($row['type']) ?></td><td><?= e(number_format((float)$row['amount'], 8)) ?></td><td><?= e($row['created_at']) ?></td></tr><?php endforeach; ?></tbody></table></div><?php endif; ?>
    <a class="button full" href="<?= e(url('activity.php')) ?>">View transaction history</a>
  </section>
</div>

<script>
(function () {
  var selector = document.getElementById('balance-currency'), display = document.getElementById('balance-display');
  if (selector && display) selector.addEventListener('change', function () {
    var tbc = Number(display.dataset.tbc || 0), currency = selector.value;
    var amount = currency === 'Kringle' ? tbc * 416000 : (currency === 'USD' ? tbc * 4160000 : tbc);
    var decimals = currency === 'TBC' ? 8 : 2;
    display.textContent = amount.toLocaleString(undefined, {minimumFractionDigits: decimals, maximumFractionDigits: decimals}) + ' ' + currency;
  });
  document.querySelectorAll('[data-copy]').forEach(function (button) {
    button.addEventListener('click', function () {
      var value = button.dataset.copy;
      if (navigator.clipboard && navigator.clipboard.writeText) navigator.clipboard.writeText(value).then(function () { button.textContent = 'Copied'; }).catch(function () { window.prompt('Copy wallet address:', value); });
      else window.prompt('Copy wallet address:', value);
    });
  });
})();
</script>
<?php require __DIR__ . '/includes/footer.php'; ?>
