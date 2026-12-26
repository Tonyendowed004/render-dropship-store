<?php
require_once __DIR__.'/bootstrap.php';
require_once __DIR__.'/mailer.php';
$message='If an account exists for that email address, a password reset link will be sent.';
if($_SERVER['REQUEST_METHOD']==='POST'){
    verify_csrf();
    $email=strtolower(trim((string)($_POST['email']??'')));
    if(filter_var($email,FILTER_VALIDATE_EMAIL)){
        $s=$pdo->prepare('SELECT id,name,email FROM users WHERE email=? LIMIT 1');
        $s->execute([$email]); $u=$s->fetch();
        if($u){
            $token=bin2hex(random_bytes(32));
            $save=$pdo->prepare('UPDATE users SET password_reset_token_hash=?,password_reset_expires=DATE_ADD(NOW(),INTERVAL 1 HOUR) WHERE id=?');
            $save->execute([hash('sha256',$token),(int)$u['id']]);
            $base=rtrim((string)(getenv('APP_URL')?:'https://unirw-dropship-shop.onrender.com'),'/');
            $url=$base.'/reset-password.php?token='.$token;
            $html='<div style="font-family:Arial,sans-serif;line-height:1.6"><h2>Reset your password</h2><p>Hello '.e($u['name']).',</p><p>We received a request to reset your Unirw Dropship Shop password.</p><p><a href="'.e($url).'" style="display:inline-block;padding:12px 20px;background:#2457e6;color:#fff;text-decoration:none;border-radius:8px">Reset password</a></p><p>This link expires in one hour. If you did not request this, ignore this email; your password will not change.</p></div>';
            store_send_email($u['email'],'Reset your Unirw Dropship Shop password',$html);
        }
    }
}
page_start('Forgot password');
?>
<div class="panel" style="max-width:520px;margin:auto"><h1>Forgot your password?</h1><p><?=e($message)?></p><form method="post"><input type="hidden" name="csrf" value="<?=e(csrf_token())?>"><label>Email address</label><input type="email" name="email" required autocomplete="email"><button>Send reset link</button></form><p><a href="login.php">Back to sign in</a></p></div>
<?php page_end(); ?>
