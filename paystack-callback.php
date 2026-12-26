<?php
require_once __DIR__.'/paystack.php';require_once __DIR__.'/bootstrap.php';
$ref=trim((string)($_GET['reference']??$_GET['trxref']??''));if($ref===''){http_response_code(400);exit('Missing payment reference.');}
try{$id=paystack_verify_order($pdo,$ref);$s=$pdo->prepare('SELECT user_id FROM orders WHERE id=?');$s->execute([$id]);$owner=(int)$s->fetchColumn();if(current_user() && (int)current_user()['id']===$owner){$_SESSION['cart']=[];header('Location: order-success.php?id='.$id);exit;}header('Location: order-lookup.php?reference='.rawurlencode($ref));exit;}
catch(Throwable $e){error_log('Paystack callback: '.$e->getMessage());http_response_code(400);page_start('Payment verification');echo '<div class="panel"><h1>Payment not confirmed</h1><p>'.e($e->getMessage()).'</p><p>Your order remains unpaid until verification succeeds. Contact support if your account was debited.</p><a href="index.php">Return to store</a></div>';page_end();}
