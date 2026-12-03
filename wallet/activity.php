<?php
require __DIR__ . '/includes/bootstrap.php';
$user = require_login(); $uid = (int)$user['id'];
$tabs = ['transactions','deposits','withdrawals','plans'];
$tab = $_GET['tab'] ?? 'transactions';
if (!in_array($tab, $tabs, true)) $tab = 'transactions';
if ($tab === 'transactions') {
    $q = $pdo->prepare('SELECT amount, type AS label, description, ref, created_at FROM transactions WHERE user_id = ? ORDER BY id DESC LIMIT 100');
    $q->execute([$uid]); $rows = $q->fetchAll(); $heading = 'Transactions';
}
$pageTitle = 'Activity';
require __DIR__ . '/includes/header.php';
?>
<div class="page-heading"><p class="eyebrow">ACCOUNT RECORDS</p><h1>Activity</h1><p class="muted">Your records only. Up to the latest 100 entries are shown per section.</p></div>
<div class="tabs"><?php foreach ($tabs as $t): ?><a class="<?= $tab === $t ? 'selected' : '' ?>" href="<?= e(url('activity.php?tab='.$t)) ?>"><?= e(ucfirst($t)) ?></a><?php endforeach; ?></div>
<section class="panel"><div class="panel-head"><h2><?= e($heading) ?></h2></div>
<?php if (!$rows): ?><div class="empty">No records found in this section.</div><?php else: ?>
<div class="table-wrap"><table><thead><tr><th>Description</th><th>Status / Type</th><th>Amount / Capital</th><th>Reference</th><th>Date</th></tr></thead><tbody>
<?php foreach ($rows as $r): ?><tr><td><?= e($r['description']) ?></td><td><span class="tag"><?= e($r['label']) ?></span></td><td><?= e(money($r['amount'])) ?></td><td><?= e($r['ref']) ?></td><td><?= e($r['created_at']) ?></td></tr><?php endforeach; ?>
</tbody></table></div><?php endif; ?></section>
<?php require __DIR__ . '/includes/footer.php'; ?>
