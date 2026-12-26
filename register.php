<?php
require_once __DIR__.'/bootstrap.php';
require_once __DIR__.'/mailer.php';
if(current_user()){header('Location: index.php');exit;}
if(isset($_GET['ref'])){$_SESSION['pending_referral_code']=strtoupper(preg_replace('/[^A-Za-z0-9]/','',(string)$_GET['ref']));}
$error='';
if($_SERVER['REQUEST_METHOD']==='POST'){
    verify_csrf();
    $name=trim((string)($_POST['name']??''));
    $email=strtolower(trim((string)($_POST['email']??'')));
    $pw=(string)($_POST['password']??'');
    $confirm=(string)($_POST['confirm_password']??'');
    if($name===''||!filter_var($email,FILTER_VALIDATE_EMAIL)||strlen($pw)<10||$pw!==$confirm){
        $error=$pw!==$confirm?'The passwords do not match.':'Enter a valid name/email and a password of at least 10 characters.';
    } else {
        try {
            $refCode=(string)($_SESSION['pending_referral_code']??'');
            $inviterId=null;
            if($refCode!==''){
                $find=$pdo->prepare('SELECT user_id FROM referral_codes WHERE code=?');
                $find->execute([$refCode]); $candidate=(int)$find->fetchColumn();
                if($candidate>0)$inviterId=$candidate;
            }
            $token=bin2hex(random_bytes(32));
            $pdo->beginTransaction();
            $s=$pdo->prepare('INSERT INTO users(name,email,password_hash,email_verified,email_verification_token_hash,email_verification_expires) VALUES(?,?,?,0,?,DATE_ADD(NOW(),INTERVAL 24 HOUR))');
            $s->execute([$name,$email,password_hash($pw,PASSWORD_DEFAULT),hash('sha256',$token)]);
            $newId=(int)$pdo->lastInsertId();
            if($inviterId && $inviterId!==$newId){
                $link=$pdo->prepare('INSERT INTO referrals(inviter_id,invitee_id,referral_code) VALUES(?,?,?)');
                $link->execute([$inviterId,$newId,$refCode]);
            }
            $pdo->commit();
            unset($_SESSION['pending_referral_code']);
            $base=rtrim((string)(getenv('APP_URL')?:'https://unirw-dropship-shop.onrender.com'),'/');
            $verifyUrl=$base.'/verify-email.php?token='.$token;
            $html='<div style="font-family:Arial,sans-serif;line-height:1.6"><h2>Welcome to Unirw Dropship Shop</h2><p>Hello '.e($name).',</p><p>Please verify your email address to activate your customer account.</p><p><a href="'.e($verifyUrl).'" style="display:inline-block;padding:12px 20px;background:#2457e6;color:#fff;text-decoration:none;border-radius:8px">Verify my email</a></p><p>This link expires in 24 hours. If you did not create this account, you can ignore this email.</p></div>';
            $sent=store_send_email($email,'Verify your Unirw Dropship Shop account',$html);
            header('Location: verify-email.php?sent='.($sent?'1':'0')); exit;
        } catch(Throwable $e) {
            if($pdo->inTransaction())$pdo->rollBack();
            error_log('Customer registration failed: '.$e->getMessage());
            $error=$e->getCode()==='23000'?'That email is already registered.':'Registration failed. Please try again.';
        }
    }
}
page_start('Create account');
?>
<div class="panel" style="max-width:520px;margin:auto"><h1>Create your account</h1>
<?php if($error):?><div class="alert error"><?=e($error)?></div><?php endif ?>
<form method="post"><input type="hidden" name="csrf" value="<?=e(csrf_token())?>">
<label>Full name</label><input name="name" required maxlength="120" autocomplete="name">
<label>Email address</label><input type="email" name="email" required autocomplete="email">
<label>Password (10+ characters)</label><input id="reg-password" type="password" name="password" minlength="10" required autocomplete="new-password"><label>Confirm password</label><input id="reg-confirm-password" type="password" name="confirm_password" minlength="10" required autocomplete="new-password"><label style="display:flex;align-items:center;gap:8px;font-weight:400;margin:0 0 14px"><input type="checkbox" style="width:auto;margin:0" onchange="toggleRegistrationPasswords(this)"> Show passwords</label><script>function toggleRegistrationPasswords(box){document.getElementById("reg-password").type=box.checked?"text":"password";document.getElementById("reg-confirm-password").type=box.checked?"text":"password";}</script>
<button>Create account</button></form><p>Already registered? <a href="login.php">Sign in</a></p></div>
<?php page_end(); ?>
