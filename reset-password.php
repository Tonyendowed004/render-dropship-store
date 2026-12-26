<?php
require_once __DIR__.'/bootstrap.php';
$token=(string)($_GET['token']??$_POST['token']??'');
$error=''; $success=false; $valid=false;
if(preg_match('/^[a-f0-9]{64}$/',$token)){
    $check=$pdo->prepare('SELECT id FROM users WHERE password_reset_token_hash=? AND password_reset_expires>NOW() LIMIT 1');
    $check->execute([hash('sha256',$token)]); $userId=(int)$check->fetchColumn(); $valid=$userId>0;
}
if($_SERVER['REQUEST_METHOD']==='POST'){
    verify_csrf();
    $password=(string)($_POST['password']??'');
    $confirm=(string)($_POST['confirm_password']??'');
    if(!$valid)$error='This reset link is invalid or has expired. Request a new one.';
    elseif(strlen($password)<10)$error='Your new password must contain at least 10 characters.';
    elseif($password!==$confirm)$error='The passwords do not match.';
    else{
        $update=$pdo->prepare('UPDATE users SET password_hash=?,password_reset_token_hash=NULL,password_reset_expires=NULL WHERE id=? AND password_reset_token_hash=? AND password_reset_expires>NOW()');
        $update->execute([password_hash($password,PASSWORD_DEFAULT),$userId,hash('sha256',$token)]);
        if($update->rowCount()===1){$success=true;$valid=false;}
        else $error='This reset link is invalid or has expired. Request a new one.';
    }
}
page_start('Reset password');
?>
<div class="panel" style="max-width:520px;margin:auto"><h1>Choose a new password</h1>
<?php if($success): ?><div class="alert">Your password has been changed successfully.</div><p><a class="btn" href="login.php">Sign in</a></p>
<?php elseif(!$valid): ?><div class="alert error"><?=e($error?:'This reset link is invalid or has expired.')?></div><p><a href="forgot-password.php">Request another reset link</a></p>
<?php else: ?><?php if($error): ?><div class="alert error"><?=e($error)?></div><?php endif; ?>
<form method="post"><input type="hidden" name="csrf" value="<?=e(csrf_token())?>"><input type="hidden" name="token" value="<?=e($token)?>">
<label>New password (10+ characters)</label><input id="reset-password" type="password" name="password" minlength="10" required autocomplete="new-password">
<label>Confirm new password</label><input id="reset-confirm" type="password" name="confirm_password" minlength="10" required autocomplete="new-password">
<label style="display:flex;align-items:center;gap:8px;font-weight:400;margin:0 0 14px"><input type="checkbox" style="width:auto;margin:0" onchange="document.getElementById('reset-password').type=this.checked?'text':'password';document.getElementById('reset-confirm').type=this.checked?'text':'password'"> Show passwords</label>
<button>Save new password</button></form><?php endif; ?></div>
<?php page_end(); ?>
