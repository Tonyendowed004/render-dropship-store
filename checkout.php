<?php
require_once __DIR__.'/bootstrap.php';require_login();
$cart=$_SESSION['cart']??[];if(!$cart){header('Location: cart.php');exit;}
$ids=array_map('intval',array_keys($cart));$in=implode(',',array_fill(0,count($ids),'?'));
$s=$pdo->prepare("SELECT * FROM products WHERE active=1 AND id IN ($in)");$s->execute($ids);
$items=[];$total=0;$cost=0;foreach($s as $p){$p['quantity']=max(1,(int)$cart[$p['id']]);$total+=(float)$p['price']*$p['quantity'];$cost+=(float)$p['supplier_cost']*$p['quantity'];$items[]=$p;}
if(!$items){header('Location: cart.php');exit;}
$error='';
if($_SERVER['REQUEST_METHOD']==='POST'){
 verify_csrf();$f=[];foreach(['name','phone','address1','address2','city','province','postal_code','country','country_code'] as $k)$f[$k]=trim((string)($_POST[$k]??''));
 $currency=strtoupper((string)(getenv('PAYSTACK_CURRENCY')?:getenv('STORE_CURRENCY')?:'USD'));
 if(!in_array($currency,['NGN','USD','GHS','KES','ZAR','XOF'],true))$error='Unsupported Paystack currency. Configure PAYSTACK_CURRENCY.';
 elseif($f['name']===''||$f['phone']===''||$f['address1']===''||$f['city']===''||$f['country']===''||!preg_match('/^[A-Za-z]{2}$/',$f['country_code']))$error='Complete the required shipping fields and enter a valid two-letter country code.';
 elseif($total<=0)$error='Invalid order total.';
 else{
  try{
   $pdo->beginTransaction();$number='URW-'.strtoupper(bin2hex(random_bytes(6)));$ref='URW'.strtoupper(bin2hex(random_bytes(12)));
   $s=$pdo->prepare("INSERT INTO orders(order_number,user_id,customer_name,email,phone,address1,address2,city,province,postal_code,country,country_code,subtotal,supplier_cost_total,profit_estimate,payment_status,fulfilment_status,payment_reference) VALUES(?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,'pending','awaiting_payment',?)");
   $s->execute([$number,current_user()['id'],$f['name'],current_user()['email'],$f['phone'],$f['address1'],$f['address2'],$f['city'],$f['province'],$f['postal_code'],$f['country'],strtoupper($f['country_code']),$total,$cost,$total-$cost,$ref]);$oid=(int)$pdo->lastInsertId();
   $ins=$pdo->prepare('INSERT INTO order_items(order_id,product_id,cj_vid,title,quantity,unit_price,supplier_cost,line_total) VALUES(?,?,?,?,?,?,?,?)');
   foreach($items as $p)$ins->execute([$oid,$p['id'],$p['cj_vid'],$p['title'],$p['quantity'],$p['price'],$p['supplier_cost'],$p['price']*$p['quantity']]);
   $pdo->commit();
   require_once __DIR__.'/paystack.php';
   $minor=(int)round($total*100);
   $r=paystack_request('POST','transaction/initialize',['email'=>current_user()['email'],'amount'=>$minor,'currency'=>$currency,'reference'=>$ref,'callback_url'=>rtrim((string)(getenv('APP_URL')?:''),'/').'/paystack-callback.php','metadata'=>['order_id'=>$oid,'order_number'=>$number]]);
   $url=$r['data']['authorization_url']??'';if(!$url)throw new RuntimeException('Paystack did not return a checkout URL.');
   header('Location: '.$url);exit;
  }catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();error_log('Checkout payment initialization: '.$e->getMessage());$error='Could not start secure payment: '.$e->getMessage();}
 }
}
page_start('Checkout');?><h1>Worldwide checkout</h1><div class="panel" style="max-width:760px"><?php if($error):?><div class="alert error"><?=e($error)?></div><?php endif?><p>Order total: <strong><?=money($total)?></strong></p><p class="muted">Payment is processed securely by Paystack. CJ fulfilment begins only after server-side payment verification and shipping-method selection.</p><form method="post"><input type="hidden" name="csrf" value="<?=e(csrf_token())?>"><div class="row"><div><label>Recipient full name *</label><input name="name" required value="<?=e($_POST['name']??current_user()['name'])?>"></div><div><label>Phone *</label><input name="phone" required value="<?=e($_POST['phone']??'')?>"></div></div><label>Address line 1 *</label><input name="address1" required value="<?=e($_POST['address1']??'')?>"><label>Address line 2</label><input name="address2" value="<?=e($_POST['address2']??'')?>"><div class="row"><div><label>City *</label><input name="city" required value="<?=e($_POST['city']??'')?>"></div><div><label>State / Province</label><input name="province" value="<?=e($_POST['province']??'')?>"></div></div><div class="row"><div><label>Postal code</label><input name="postal_code" value="<?=e($_POST['postal_code']??'')?>"></div><div><label>Country *</label><input name="country" required value="<?=e($_POST['country']??'')?>"></div><div><label>Country code *</label><input name="country_code" required minlength="2" maxlength="2" pattern="[A-Za-z]{2}" placeholder="US, NG, GB"></div></div><button>Pay securely with Paystack</button></form></div><?php page_end();?>