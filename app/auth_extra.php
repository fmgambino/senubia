<?php
function membership_pending(int $tenant,int $user): bool {return (setting('membership:'.$tenant.':'.$user)['status']??'active')!=='active';}
// Reserve an attempt atomically on the IP/rate bucket, before checking credentials.
function auth_reserve_attempt(string $bucket,int $maximum): void {
 db()->beginTransaction();
 try {
   sql("INSERT INTO login_attempts(bucket,attempts,last_at) VALUES(?,0,NOW()) ON DUPLICATE KEY UPDATE bucket=VALUES(bucket)",[$bucket]);
   $row=sql("SELECT attempts,last_at<=DATE_SUB(NOW(),INTERVAL 15 MINUTE) AS expired FROM login_attempts WHERE bucket=? FOR UPDATE",[$bucket])->fetch();
   if(!$row)throw new RuntimeException("No se pudo reservar el límite de acceso.");
   if(!$row["expired"]&&(int)$row["attempts"] >= $maximum){
     db()->rollBack();fail("Demasiados intentos. Esperá 15 minutos.",429);
   }
   $attempts=$row["expired"]?1:(int)$row["attempts"]+1;
   sql("UPDATE login_attempts SET attempts=?,last_at=NOW() WHERE bucket=?",[$attempts,$bucket]);
   db()->commit();
 }catch(Throwable $e){if(db()->inTransaction())db()->rollBack();throw $e;}
}
function auth_rate(string $kind): void {auth_reserve_attempt(hash('sha256',$kind.'|'.($_SERVER['REMOTE_ADDR']??'')),8);}
function register_person(string $name,string $email,string $password,int $tenant): int {
 if(!sql('SELECT id FROM tenants WHERE id=? AND active=1',[$tenant])->fetch()||!general_settings($tenant)['registration'])fail('El registro no está habilitado en esta institución.');
 if(!filter_var($email,FILTER_VALIDATE_EMAIL)||strlen($name)<2||strlen($name)>160||!valid_new_password($password))fail('Revisá nombre, correo y contraseña de al menos 12 caracteres.');
 if(sql('SELECT id FROM users WHERE email=?',[$email])->fetch())fail('No se pudo crear la cuenta. Si ya tenés una, ingresá o recuperá tu contraseña.');
 db()->beginTransaction();try{sql('INSERT INTO users(name,email,password_hash) VALUES(?,?,?)',[$name,$email,password_hash($password,PASSWORD_DEFAULT)]);$id=(int)db()->lastInsertId();sql('INSERT INTO memberships(tenant_id,user_id,roles) VALUES(?,?,?)',[$tenant,$id,json(['student'])]);put_setting('membership:'.$tenant.':'.$id,['status'=>'pending']);db()->commit();return $id;}catch(Throwable $e){db()->rollBack();throw $e;}
}
if($action==='register'&&$method==='POST'){
 auth_rate('register');$b=input();if(empty($b['accepted']))fail('Aceptá los términos y la privacidad.');$slug=trim((string)($b['portal']??''));$t=(int)sql('SELECT id FROM tenants WHERE slug=? AND active=1',[$slug])->fetchColumn();if(!$t)fail('Indicá el código de tu institución.');$id=register_person(trim($b['name']??''),strtolower(trim($b['email']??'')),(string)($b['password']??''),$t);reply(['ok'=>true,'message'=>'Cuenta creada y pendiente de aprobación institucional. No se concede acceso a datos hasta su activación.']);
}
if($action==='recover'&&$method==='POST'){
 auth_rate('recover');$email=strtolower(trim(input()['email']??''));$u=sql('SELECT id,email FROM users WHERE email=? AND active=1',[$email])->fetch();
 if($u){$token=bin2hex(random_bytes(32));sql('INSERT INTO snb_tokens(user_id,token_hash,kind,expires_at) VALUES(?,?,?,DATE_ADD(NOW(),INTERVAL 30 MINUTE))',[$u['id'],hash('sha256',$token),'reset']);$url=public_base().'?reset='.rawurlencode($token);try{send_app_mail($email,'Recuperación de acceso a SENUBIA',"Abrí este enlace para definir una nueva contraseña. Vence en 30 minutos y se usa una sola vez:\n".$url."\nSi no lo solicitaste, ignorá este mensaje.");}catch(Throwable $e){error_log('SENUBIA recovery mail failed');}}
 reply(['ok'=>true,'message'=>'Si existe una cuenta y el correo está configurado, recibirás un enlace de recuperación. También podés contactar al administrador.']);
}
if($action==='reset_password'&&$method==='POST'){
 auth_rate('reset');$b=input();if(!valid_new_password($b['password']??null)||!is_string($b['token']??null)||!preg_match('/^[a-f0-9]{64}$/D',$b['token']))fail('Enlace o contraseña inválidos.');db()->beginTransaction();try{$r=sql("SELECT * FROM snb_tokens WHERE token_hash=? AND kind='reset' AND used_at IS NULL AND expires_at>NOW() FOR UPDATE",[hash('sha256',$b['token'])])->fetch();if(!$r)throw new RuntimeException('El enlace venció o ya se utilizó.');sql('UPDATE users SET password_hash=? WHERE id=?',[password_hash($b['password'],PASSWORD_DEFAULT),$r['user_id']]);sql('UPDATE snb_tokens SET used_at=NOW() WHERE user_id=? AND kind=?',[$r['user_id'],'reset']);put_setting('session-revoked:'.$r['user_id'],['at'=>time(),'epoch'=>bin2hex(random_bytes(16))]);db()->commit();reply(['ok'=>true]);}catch(Throwable $e){if(db()->inTransaction())db()->rollBack();if(get_class($e)===RuntimeException::class&&$e->getMessage()==='El enlace venció o ya se utilizó.')fail($e->getMessage());throw $e;}
}
