<?php
if($action==='settings'){
 super();$t=(($_GET['scope']??'')==='global')?0:tid();
 if($method==='GET')reply(general_settings($t));$b=input();$g=general_settings($t);
 foreach(['title','subtitle'] as $k)if(isset($b[$k])){$v=trim((string)$b[$k]);if($v===''||strlen($v)>180)fail('Título o subtítulo inválido.');$g[$k]=$v;}
 foreach(['assistantEnabled','assistantRemote','chatEnabled','registration'] as $k)if(array_key_exists($k,$b))$g[$k]=(bool)$b[$k];
 foreach(['logo_id','favicon_id','app_icon_id'] as $assetKey)if(isset($b[$assetKey])){$id=(int)$b[$assetKey];if($id&&!sql("SELECT id FROM files WHERE id=? AND tenant_id=? AND purpose IN ('logo','profile')",[$id,$t])->fetch())fail('Logo no válido.');$g[$assetKey]=$id?:null;}
 foreach(['daily_ai_requests','daily_ai_tokens'] as $k)if(isset($b[$k])){if(!is_numeric($b[$k])||$b[$k]<1||$b[$k]>1000000)fail('Límite inválido.');$g[$k]=(int)$b[$k];}
 put_setting($t?'tenant:'.$t:'global',$g);audit('settings.saved',['scope'=>$t],$t);reply(['ok'=>true]);
}
if($action==='integrations'){
 super();$secretKeys=['google_client_secret','smtp_password','gemini_key','groq_key','openrouter_key','github_token'];$plain=['google_client_id','smtp_host','smtp_port','smtp_user','smtp_from','smtp_security','gemini_model','groq_model','openrouter_model','github_repo'];$s=integration_settings();
 if($method==='GET'){$out=[];foreach($plain as $k)$out[$k]=$s[$k]??'';foreach($secretKeys as $k)$out['has_'.$k]=!empty($s[$k]);$out['redirect_uri']=public_base().'oauth.php';$out['php_version']=PHP_VERSION;$out['zip']=class_exists('ZipArchive');reply($out);}
 $b=input();foreach($plain as $k)if(array_key_exists($k,$b)){if(is_array($b[$k])||strlen((string)$b[$k])>200)fail('Dato de integración inválido.');$s[$k]=trim((string)$b[$k]);}
 if(!empty($s['smtp_from'])&&!filter_var($s['smtp_from'],FILTER_VALIDATE_EMAIL))fail('Remitente inválido.');if(!empty($s['smtp_port'])&&((int)$s['smtp_port']<1||(int)$s['smtp_port']>65535))fail('Puerto SMTP inválido.');if(!empty($s['smtp_security'])&&!in_array($s['smtp_security'],['tls','ssl'],true))fail('Cifrado SMTP inválido.');
 foreach($secretKeys as $k)if(!empty($b[$k])){if(!is_string($b[$k])||strlen($b[$k])>4000)fail('Credencial inválida.');$s[$k]=seal($b[$k]);}put_setting('integrations',$s);audit('integrations.saved',[],0);reply(['ok'=>true]);
}
if($action==='mail_test'&&$method==='POST'){super();try{$sent=send_app_mail(user()['email'],'Prueba de correo SENUBIA','La configuración SMTP pudo enviar este mensaje de prueba.');if(!$sent)fail('Configurá primero el servidor y remitente SMTP.');reply(['ok'=>true,'message'=>'El servidor SMTP aceptó el mensaje. Revisá tu bandeja y spam.']);}catch(Throwable $e){error_log('SENUBIA SMTP test failed');fail('No se pudo enviar. Revisá servidor, puerto, cifrado y credenciales SMTP.');}}
if($action==='profile'){
 $id=(int)user()['id'];$p=setting('user:'.$id,['name'=>user()['name'],'legajo'=>'','cargo'=>'','oficina'=>'','photo_id'=>null]);
 if($method==='GET')reply($p);$b=input();foreach(['name','legajo','cargo','oficina'] as $k)if(isset($b[$k])){if(!is_string($b[$k])||strlen($b[$k])>160)fail('Dato de perfil inválido.');$p[$k]=trim($b[$k]);}if(empty($p['name']))fail('Indicá tu nombre.');
 if(isset($b['photo_id'])){$f=(int)$b['photo_id'];if($f&&!sql("SELECT id FROM files WHERE id=? AND user_id=? AND purpose='profile' AND mime IN ('image/png','image/jpeg','image/webp')",[$f,$id])->fetch())fail('Foto no válida.');$p['photo_id']=$f?:null;}
 sql('UPDATE users SET name=? WHERE id=?',[$p['name'],$id]);put_setting('user:'.$id,$p);audit('profile.saved');reply(['ok'=>true]);
}
if($action==='permissions'){
 permit(['admin']);if($method==='GET')reply(setting('permissions:'.tid()));$b=input();$p=$b['permissions']??null;if(!is_array($p))fail('Permisos inválidos.');$out=[];foreach($p as $role=>$mods){if(!isset(ROLES[$role])||$role==='admin'||!is_array($mods))continue;foreach($mods as $kind=>$m){if(!isset(modules()[$kind])||!is_array($m))continue;$out[$role][$kind]=['read'=>!empty($m['read']),'write'=>!empty($m['read'])&&!empty($m['write'])&&in_array($role,modules()[$kind]['roles'],true)];}}put_setting('permissions:'.tid(),$out);audit('permissions.saved');reply(['ok'=>true]);
}
if($action==='membership_status'&&$method==='POST'){
 permit(['admin']);$b=input();$id=(int)($b['user_id']??0);$status=$b['status']??'';if(!in_array($status,['active','pending','suspended'],true)||$id===(int)user()['id']||!sql('SELECT 1 FROM memberships m JOIN users u ON u.id=m.user_id WHERE m.tenant_id=? AND m.user_id=? AND u.superadmin=0',[tid(),$id])->fetch())fail('Cambio de acceso no permitido.',403);put_setting('membership:'.tid().':'.$id,['status'=>$status]);audit('membership.status',['user_id'=>$id,'status'=>$status]);reply(['ok'=>true]);
}
if($action==='backup'&&$method==='GET'){
 super();$t=tid();$tables=['resources','memberships','subscriptions','payments','bank_accounts'];$out=['format'=>'SENUBIA-DATA-1','version'=>app_version(),'tenant'=>sql('SELECT * FROM tenants WHERE id=?',[$t])->fetch(),'created_at'=>date(DATE_ATOM),'tables'=>[]];foreach($tables as $table)$out['tables'][$table]=sql('SELECT * FROM '.$table.' WHERE '.($table==='bank_accounts'?'owner_id':'tenant_id').'=?',[$t])->fetchAll();$out['users']=sql('SELECT u.id,u.name,u.email,u.active FROM users u JOIN memberships m ON m.user_id=u.id WHERE m.tenant_id=?',[$t])->fetchAll();$out['note']='Snapshot de datos institucionales; no incluye archivos privados, contraseñas ni claves. Respaldá MySQL y storage por separado para una recuperación integral.';audit('backup.exported');reply($out);
}
if($action==='notice_send'&&$method==='POST'){
 permit(['admin','director','teacher','secretary','preceptor','accountant','hr']);if(!module_permission('notice','write'))fail('Sin permiso para enviar notificaciones.',403);$b=input();$title=trim($b['title']??'');$body=trim($b['body']??'');if(!$title||strlen($title)>150||!$body||strlen($body)>10000)fail('Asunto o mensaje inválido.');$ids=array_values(array_unique(array_map('intval',(array)($b['recipients']??[]))));if(empty($b['all'])&&!$ids)fail('Seleccioná destinatarios o Todos.');foreach($ids as $id)if(!sql('SELECT 1 FROM memberships WHERE tenant_id=? AND user_id=?',[tid(),$id])->fetch())fail('Destinatario ajeno a la institución.');
 $d=['title'=>$title,'body'=>$body,'target'=>'Todos','course_id'=>'','published'=>true];if(empty($b['all']))$d['recipient_ids']=$ids;sql("INSERT INTO resources(tenant_id,kind,data,created_by) VALUES(?,'notice',?,?)",[tid(),json($d),user()['id']]);audit('notice.sent',['recipients'=>count($ids),'all'=>!empty($b['all'])]);reply(['ok'=>true]);
}
