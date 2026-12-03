<?php
require __DIR__.'/includes/bootstrap.php'; require_login(); require_once __DIR__.'/includes/notifications.php';
$userId=(int)$_SESSION['user_id'];$errors=[];$hash='';
if($_SERVER['REQUEST_METHOD']==='POST'){verify_csrf();$hash=trim($_POST['paymenthash']??'');if($hash===''||strlen($hash)>255)$errors[]='Enter a transaction hash of 1–255 characters.';$c=$pdo->prepare('SELECT id FROM updates WHERE user_id=? AND status=0 LIMIT 1');$c->execute([$userId]);if($c->fetch())$errors[]='You already have a pending verification request.';if(!$errors){$s=$pdo->prepare('INSERT INTO updates(user_id,paymenthash,status,admin_verify,created_at,updated_at) VALUES(?,?,0,0,NOW(),NOW())');$s->execute([$userId,$hash]);$id=(int)$pdo->lastInsertId();notify_admin('New payment hash submitted',"Payment verification #{$id} was submitted by user #{$userId}. Hash: {$hash}. Review the transaction on the relevant blockchain before confirming.");flash('success','Your hash was submitted for verification. Submission does not itself prove payment.');header('Location: updates.php');exit;}}
$s=$pdo->prepare('SELECT * FROM updates WHERE user_id=? ORDER BY created_at DESC,id DESC LIMIT 1');$s->execute([$userId]);$request=$s->fetch();$pageTitle='Update Admin Services';require __DIR__.'/includes/header.php';?>
<section class="auth-wrap"><div class="auth-card"><h1>Update Admin Services</h1><p class="muted">Please pay the admin fee to activate your SEND button. Pay using any of the below USDT options. </p>

<p>USDT-ERC20: <strong>0x...</strong></p>
<p>USDT-BEP20: <strong>0x...</strong></p>
<p>USDT-TRC20: <strong>0x...</strong></p>
<?php show_flash();?><?php foreach($errors as $err):?><div class="notice error"><?=e($err)?></div><?php endforeach;?>
<?php if($request):?><h3>Latest verification #<?= (int)$request['id']?></h3><p><strong>Status:</strong> <?= (int)$request['status']===0?'Pending verification':((int)$request['status']===1?'Confirmed':'Not verified')?></p><p><strong>Payment hash:</strong><br><?=e($request['paymenthash'])?></p><?php if(!empty($request['admin_note'])):?><p><strong>Admin note:</strong> <?=e($request['admin_note'])?></p><?php endif;?><?php if((int)$request['status']===0):?><p class="notice">Your submission is awaiting review.</p><?php endif;?><?php else:?><form method="post"><input type="hidden" name="csrf" value="<?=e(csrf_token())?>">
    <p>Submit a transaction hash for review. A hash is not proof of payment until the transaction is independently verified on the correct network.</p>
    <label>Payment hash<input name="paymenthash" maxlength="255" required value="<?=e($hash)?>" placeholder="Paste transaction hash"></label><button class="button full">Submit for verification</button></form><?php endif;?></div></section><?php require __DIR__.'/includes/footer.php';?>
