<?php
require_once __DIR__.'/bootstrap.php';
$success=''; $error='';
if(isset($_GET['token'])){
    $token=(string)$_GET['token'];
    if(preg_match('/^[a-f0-9]{64}$/',$token)){
        $s=$pdo->prepare('SELECT id FROM users WHERE email_verification_token_hash=? AND email_verification_expires>NOW() AND email_verified=0');
        $s->execute([hash('sha256',$token)]); $userId=(int)$s->fetchColumn();
        if($userId){
            $u=$pdo->prepare('UPDATE users SET email_verified=1,email_verification_token_hash=NULL,email_verification_expires=NULL WHERE id=?');
            $u->execute([$userId]); $success='Your email address has been verified. You can now sign in.';
        } else $error='This verification link is invalid, expired, or has already been used. Request a new verification email below.';
    } else $error='The verification link is invalid.';
}
page_start('Verify email');
?>
<div class="panel" style="max-width:560px;margin:auto">
<h1>Verify your email address</h1>
<?php if($success): ?><div class="alert"><?=e($success)?></div><p><a class="btn" href="login.php">Sign in</a></p>
<?php elseif($error): ?><div class="alert error"><?=e($error)?></div><p><a href="resend-verification.php">Send a new verification email</a></p>
<?php else: ?><?php if(isset($_GET['sent']) && $_GET['sent']==='0'): ?><p>Your account was created, but the verification email could not be sent. The store email settings need attention. Request another email after SMTP is configured.</p><?php else: ?><p>We have created your account. Please open the verification link sent to your email address before signing in.</p><?php endif; ?><p>Didn't receive it? Check your spam folder or <a href="resend-verification.php">request another verification email</a>.</p><?php endif; ?>
</div>
<?php page_end(); ?>
