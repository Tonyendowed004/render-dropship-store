<?php
require_once __DIR__.'/bootstrap.php';
require_once __DIR__.'/mailer.php';
$message='If the address belongs to an unverified account, a new verification link will be sent.';
if($_SERVER['REQUEST_METHOD']==='POST'){
    verify_csrf();
    $email=strtolower(trim((string)($_POST['email']??'')));
    if(filter_var($email,FILTER_VALIDATE_EMAIL)){
        $s=$pdo->prepare('SELECT id,name,email,email_verified FROM users WHERE email=? LIMIT 1');
        $s->execute([$email]); $u=$s->fetch();
        if($u && !(int)$u['email_verified']){
            $token=bin2hex(random_bytes(32));
            $save=$pdo->prepare('UPDATE users SET email_verification_token_hash=?,email_verification_expires=DATE_ADD(NOW(),INTERVAL 24 HOUR) WHERE id=?');
            $save->execute([hash('sha256',$token),(int)$u['id']]);
            $base=rtrim((string)(getenv('APP_URL')?:'https://unirw-dropship-shop.onrender.com'),'/');
            $link=$base.'/verify-email.php?token='.$token;
            $html='<div style="font-family:Arial,sans-serif;line-height:1.6"><h2>Verify your email</h2><p>Hello '.e($u['name']).',</p><p>Click below to verify your Unirw Dropship Shop account. This link expires in 24 hours.</p><p><a href="'.e($link).'" style="display:inline-block;padding:12px 20px;background:#2457e6;color:#fff;text-decoration:none;border-radius:8px">Verify email address</a></p><p>If you did not create this account, ignore this email.</p></div>';
            store_send_email($u['email'],'Verify your Unirw Dropship Shop email',$html);
        }
    }
}
page_start('Resend verification email');
?>
<div class="panel" style="max-width:520px;margin:auto"><h1>Resend verification email</h1><p><?=e($message)?></p><form method="post"><input type="hidden" name="csrf" value="<?=e(csrf_token())?>"><label>Email address</label><input type="email" name="email" required autocomplete="email"><button>Send verification link</button></form><p><a href="login.php">Back to sign in</a></p></div>
<?php page_end(); ?>
