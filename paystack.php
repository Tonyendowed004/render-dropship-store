<?php
declare(strict_types=1);
require_once __DIR__.'/bootstrap.php';
function paystack_request(string $method,string $path,array $body=[]): array {
    $secret=(string)getenv('PAYSTACK_SECRET_KEY');if($secret==='')throw new RuntimeException('PAYSTACK_SECRET_KEY is not configured in Render.');
    $ch=curl_init('https://api.paystack.co/'.ltrim($path,'/'));
    $opts=[CURLOPT_RETURNTRANSFER=>true,CURLOPT_CUSTOMREQUEST=>strtoupper($method),CURLOPT_HTTPHEADER=>['Authorization: Bearer '.$secret,'Content-Type: application/json'],CURLOPT_TIMEOUT=>35];
    if(strtoupper($method)!=='GET')$opts[CURLOPT_POSTFIELDS]=json_encode($body,JSON_UNESCAPED_SLASHES);
    curl_setopt_array($ch,$opts);$raw=curl_exec($ch);$err=curl_error($ch);$code=(int)curl_getinfo($ch,CURLINFO_HTTP_CODE);curl_close($ch);
    if($raw===false)throw new RuntimeException('Paystack network error: '.$err);
    $r=json_decode($raw,true);if(!is_array($r)||$code>=400||empty($r['status']))throw new RuntimeException('Paystack error: '.($r['message']??'Unexpected response'));
    return $r;
}
function paystack_verify_order(PDO $pdo,string $reference): int {
    $s=$pdo->prepare('SELECT * FROM orders WHERE payment_reference=? LIMIT 1');$s->execute([$reference]);$o=$s->fetch();
    if(!$o)throw new RuntimeException('Payment reference not found.');
    if($o['payment_status']==='paid'){award_referral_rewards($pdo,(int)$o['id']);return (int)$o['id'];}
    $r=paystack_request('GET','transaction/verify/'.rawurlencode($reference));$d=$r['data']??[];
    $currency='NGN';
    $expected=(int)round((float)$o['subtotal']*100);
    if(($d['status']??'')!=='success'||($d['reference']??'')!==$reference||(int)($d['amount']??0)!==$expected||strtoupper((string)($d['currency']??''))!==$currency)throw new RuntimeException('Payment is not verified or amount/currency does not match this order.');
    $u=$pdo->prepare("UPDATE orders SET payment_status='paid',fulfilment_status='needs_logistics' WHERE id=? AND payment_status='pending'");
    $u->execute([(int)$o['id']]);
    award_referral_rewards($pdo,(int)$o['id']);
    return (int)$o['id'];
}

function award_referral_rewards(PDO $pdo,int $orderId): void {
    try {
        $pdo->beginTransaction();
        $q=$pdo->prepare("SELECT user_id,payment_status FROM orders WHERE id=? FOR UPDATE");
        $q->execute([$orderId]);$o=$q->fetch();
        if(!$o || $o['payment_status']!=='paid'){ $pdo->commit(); return; }
        $q=$pdo->prepare("SELECT COUNT(*) FROM orders WHERE user_id=? AND payment_status='paid'");
        $q->execute([(int)$o['user_id']]);
        if((int)$q->fetchColumn()!==1){ $pdo->commit(); return; }
        $q=$pdo->prepare("SELECT id,inviter_id,invitee_id FROM referrals WHERE invitee_id=? AND status='pending' FOR UPDATE");
        $q->execute([(int)$o['user_id']]);$r=$q->fetch();
        if(!$r){ $pdo->commit(); return; }
        $credit=$pdo->prepare("INSERT IGNORE INTO referral_rewards(user_id,order_id,reward_type,amount_ngn) VALUES(?,?,?,?)");
        $credit->execute([(int)$r['inviter_id'],$orderId,'inviter',1000.00]);
        $credit->execute([(int)$r['invitee_id'],$orderId,'new_customer',500.00]);
        $done=$pdo->prepare("UPDATE referrals SET status='qualified',qualified_order_id=?,qualified_at=CURRENT_TIMESTAMP WHERE id=? AND status='pending'");
        $done->execute([$orderId,(int)$r['id']]);
        $pdo->commit();
    } catch(Throwable $e) {
        if($pdo->inTransaction())$pdo->rollBack();
        error_log('Referral reward issue for order '.$orderId.': '.$e->getMessage());
    }
}
