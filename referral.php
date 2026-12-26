<?php
require_once __DIR__.'/bootstrap.php';
require_login();
$uid=(int)current_user()['id'];
$s=$pdo->prepare('SELECT code FROM referral_codes WHERE user_id=?');
$s->execute([$uid]);$code=(string)$s->fetchColumn();
if($code===''){
    for($i=0;$i<8;$i++){
        $candidate='UNIRW'.strtoupper(bin2hex(random_bytes(4)));
        try{$ins=$pdo->prepare('INSERT INTO referral_codes(user_id,code) VALUES(?,?)');$ins->execute([$uid,$candidate]);$code=$candidate;break;}
        catch(PDOException $e){if($e->getCode()!=='23000')throw $e;}
    }
}
if($code==='')throw new RuntimeException('Could not create your referral code. Please refresh.');
$base=rtrim((string)(getenv('APP_URL')?:'https://unirw-dropship-shop.onrender.com'),'/');
$link=$base.'/register.php?ref='.rawurlencode($code);
$s=$pdo->prepare("SELECT COUNT(*) total, SUM(CASE WHEN status='qualified' THEN 1 ELSE 0 END) qualified, SUM(CASE WHEN status='pending' THEN 1 ELSE 0 END) pending FROM referrals WHERE inviter_id=?");
$s->execute([$uid]);$stats=$s->fetch()?:[];
$s=$pdo->prepare('SELECT COALESCE(SUM(amount_ngn),0) FROM referral_rewards WHERE user_id=?');
$s->execute([$uid]);$balance=(float)$s->fetchColumn();
$s=$pdo->prepare('SELECT u.name,r.status,r.created_at,r.qualified_at FROM referrals r JOIN users u ON u.id=r.invitee_id WHERE r.inviter_id=? ORDER BY r.id DESC LIMIT 50');
$s->execute([$uid]);$history=$s->fetchAll();
page_start('Refer & Earn');
?>
<h1>Refer & Earn</h1>
<div class="grid">
 <div class="panel"><div class="muted">Referral rewards earned</div><div class="price"><?=money($balance)?></div><p class="small">Reward balance credited after qualifying orders.</p></div>
 <div class="panel"><div class="muted">People invited</div><div class="price"><?=(int)($stats['total']??0)?></div><p class="small"><?=(int)($stats['qualified']??0)?> qualified · <?=(int)($stats['pending']??0)?> awaiting first paid order</p></div>
</div>
<div class="panel" style="margin-top:20px">
 <h2>Invite friends and earn</h2>
 <p>Share your link. When someone registers through it and completes their first successful order, you earn <strong>₦1,000</strong> and your friend receives <strong>₦500</strong> in referral rewards.</p>
 <label>Your referral code</label><input readonly value="<?=e($code)?>">
 <label>Your invitation link</label><input id="referral-link" readonly value="<?=e($link)?>">
 <button type="button" onclick="const el=document.getElementById('referral-link');el.select();navigator.clipboard.writeText(el.value).then(()=>this.textContent='Copied!')">Copy invitation link</button>
 <p class="small muted">Rewards are added once per referred customer's first verified Paystack NGN order. Referral rewards are currently tracked as account credits; checkout redemption is a separate step and is not enabled yet.</p>
</div>
<div class="panel" style="margin-top:20px"><h2>Referral history</h2>
<table><thead><tr><th>Customer</th><th>Status</th><th>Joined</th><th>Qualified</th></tr></thead><tbody>
<?php foreach($history as $item):?><tr><td><?=e($item['name'])?></td><td><?=e($item['status']==='qualified'?'Reward credited':'Awaiting first paid order')?></td><td><?=e($item['created_at'])?></td><td><?=e($item['qualified_at']??'—')?></td></tr><?php endforeach?>
</tbody></table>
<?php if(!$history):?><p class="muted">You have not invited anyone yet.</p><?php endif?></div>
<?php page_end(); ?>
