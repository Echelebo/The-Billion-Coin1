<?php require __DIR__.'/_init.php';
$counts=[]; foreach(['recoveries','updates'] as $t){$counts[$t]=(int)$pdo->query("SELECT COUNT(*) FROM `$t` WHERE status=0")->fetchColumn();}
admin_header('Overview'); ?>
<div class="admin-panel"><h2>Pending work</h2><p><a href="recoveries.php">Recovery requests: <strong><?= $counts['recoveries'] ?></strong></a></p><p><a href="updates.php">Payment verifications: <strong><?= $counts['updates'] ?></strong></a></p><p>Verify supporting records independently before approving a request. This panel records review decisions; it does not create or guarantee funds.</p></div>
<?php admin_footer(); ?>
