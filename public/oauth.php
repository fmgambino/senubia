<?php
require __DIR__.'/../app/errors.php';require __DIR__.'/../app/bootstrap.php';require ROOT.'/app/extension.php';$action='oauth';$method='GET';require ROOT.'/app/auth_extra.php';extension_schema();
$s=integration_settings();$client=$s['google_client_id']??'';$secret=unseal($s['google_client_secret']??'');$redirect=public_base().'oauth.php';
function oauth_finish(string $message): never {$_SESSION['oauth_message']=$message;header('Location: '.public_base(),true,302);exit;}
if(!$client||!$secret)oauth_finish('Google no está configurado. Usá correo y contraseña o contactá al administrador.');
if(!isset($_GET['code'])&&!isset($_GET['error'])){
 $slug=host_slug()?:trim((string)($_GET['portal']??''));$state=bin2hex(random_bytes(32));$verifier=bin2hex(random_bytes(32));$_SESSION['google_oauth']=['state'=>$state,'verifier'=>$verifier,'created'=>time(),'portal'=>$slug];$query=http_build_query(['client_id'=>$client,'redirect_uri'=>$redirect,'response_type'=>'code','scope'=>'openid email profile','state'=>$state,'code_challenge'=>rtrim(strtr(base64_encode(hash('sha256',$verifier,true)),'+/','-_'),'='),'code_challenge_method'=>'S256','prompt'=>'select_account']);header('Location: https://accounts.google.com/o/oauth2/v2/auth?'.$query);exit;
}
$flow=$_SESSION['google_oauth']??null;unset($_SESSION['google_oauth']);if(!$flow||time()-$flow['created']>600||!hash_equals($flow['state'],(string)($_GET['state']??'')))oauth_finish('La validación de Google venció. Volvé a iniciar el acceso.');if(isset($_GET['error']))oauth_finish('El acceso con Google fue cancelado.');
try{
 $ch=curl_init('https://oauth2.googleapis.com/token');curl_setopt_array($ch,[CURLOPT_POST=>true,CURLOPT_RETURNTRANSFER=>true,CURLOPT_POSTFIELDS=>http_build_query(['code'=>$_GET['code'],'client_id'=>$client,'client_secret'=>$secret,'redirect_uri'=>$redirect,'grant_type'=>'authorization_code','code_verifier'=>$flow['verifier']]),CURLOPT_TIMEOUT=>20,CURLOPT_SSL_VERIFYPEER=>true]);$r=json_decode(curl_exec($ch),true);curl_close($ch);if(empty($r['access_token']))throw new RuntimeException('Google no confirmó la cuenta.');$info=http_json('https://openidconnect.googleapis.com/v1/userinfo','GET',null,['Authorization: Bearer '.$r['access_token']]);if(empty($info['email_verified'])||empty($info['sub'])||!filter_var($info['email']??'',FILTER_VALIDATE_EMAIL))throw new RuntimeException('El correo de Google no está verificado.');$email=strtolower($info['email']);$u=sql('SELECT * FROM users WHERE email=?',[$email])->fetch();$tenant=$flow['portal']!==''?(int)sql('SELECT id FROM tenants WHERE slug=? AND active=1',[$flow['portal']])->fetchColumn():0;
 if(!$u){if(!$tenant)throw new RuntimeException('Entrá desde el portal de tu institución para crear una cuenta.');$id=register_person($info['name']??$email,$email,bin2hex(random_bytes(24)),$tenant);$u=sql('SELECT * FROM users WHERE id=?',[$id])->fetch();}
 if(!$u['active'])throw new RuntimeException('Cuenta inactiva. Contactá al administrador.');if($tenant&&!$u['superadmin']&&!sql('SELECT 1 FROM memberships WHERE tenant_id=? AND user_id=?',[$tenant,$u['id']])->fetch())throw new RuntimeException('Tu cuenta no pertenece a esta institución.');
 db()->beginTransaction();
 try{
  sql('SELECT id FROM users WHERE id=? FOR UPDATE',[$u['id']]);
  $link=sql("SELECT user_id FROM snb_oauth WHERE provider='google' AND subject_id=?",[$info['sub']])->fetchColumn();
  if($link&&(int)$link!==(int)$u['id'])throw new RuntimeException('La identidad de Google no coincide con esta cuenta.');
  if(!$link){
   if(sql("SELECT 1 FROM snb_oauth WHERE provider='google' AND user_id=? LIMIT 1",[$u['id']])->fetch())throw new RuntimeException('Esta cuenta ya está vinculada a otra identidad de Google. Contactá al administrador.');
   sql("INSERT INTO snb_oauth(provider,subject_id,user_id) VALUES('google',?,?)",[$info['sub'],$u['id']]);
  }
  db()->commit();
 }catch(Throwable $e){if(db()->inTransaction())db()->rollBack();throw $e;}
 session_regenerate_id(true);$_SESSION=['uid'=>(int)$u['id'],'csrf'=>bin2hex(random_bytes(32)),'last_seen'=>time(),'issued_at'=>time(),'auth_epoch'=>setting('session-revoked:'.$u['id'])['epoch']??'','session_seconds'=>7200];if($tenant)$_SESSION['tenant_id']=$tenant;else{$t=sql('SELECT tenant_id FROM memberships WHERE user_id=? LIMIT 1',[$u['id']])->fetchColumn();if($t)$_SESSION['tenant_id']=(int)$t;}audit('auth.google');oauth_finish('');
}catch(Throwable $e){error_log('SENUBIA Google sign-in failed');oauth_finish(get_class($e)===RuntimeException::class?$e->getMessage():'No se pudo validar el acceso con Google. Volvé a intentarlo.');}
