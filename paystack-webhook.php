<?php
require_once __DIR__.'/paystack.php';require_once __DIR__.'/cj_api.php';
$raw=file_get_contents('php://input')?:'';$header=$_SERVER['HTTP_PAYSTACK_SIGNATURE']??'';$legacy=$_SERVER['HTTP_X_PAYSTACK_SIGNATURE']??'';
$valid=false;$wh=(string)getenv('PAYSTACK_WEBHOOK_SECRET');$secret=(string)getenv('PAYSTACK_SECRET_KEY');
if($header!==''&&$wh!==''){
  $parts=explode(',',$header);$ts='';$sigs=[];
  foreach($parts as $p){$pair=explode('=',trim($p),2);if(count($pair)!==2)continue;if($pair[0]==='t')$ts=$pair[1];if($pair[0]==='v1'){$v=explode(':',$pair[1],2);$sigs[]=(count($v)===2?$v[1]:$v[0]);}}
  if($ts!==''&&abs(time()-(int)$ts)<=300){$calc=hash_hmac('sha512',$ts.'.'.$raw,$wh);foreach($sigs as $sig)if(hash_equals($calc,$sig))$valid=true;}
}
if(!$valid&&$legacy!==''&&$secret!=='')$valid=hash_equals(hash_hmac('sha512',$raw,$secret),$legacy);
if(!$valid){http_response_code(401);exit('Invalid signature');}
$event=json_decode($raw,true);
if(($event['event']??'')==='charge.success'){
  $ref=(string)($event['data']['reference']??'');
  if($ref!==''){try{paystack_verify_order($pdo,$ref);}catch(Throwable $e){error_log('Paystack webhook verification: '.$e->getMessage());http_response_code(500);exit('Retry');}}
}
http_response_code(200);echo 'OK';
