<?php
function extension_schema(): void {
 static $ready=false;if($ready)return;
 $marker=ROOT.'/storage/schema-020.lock';
 if(!is_file($marker)){ $h=fopen(ROOT.'/storage/schema-020.mutex','c');if(!$h||!flock($h,LOCK_EX))throw new RuntimeException('No se pudo bloquear la migración.');try{if(!is_file($marker)){foreach(explode(';',file_get_contents(ROOT.'/database/migrations/020.sql')) as $q)if(trim($q)!=='')sql($q);if(file_put_contents($marker,'020',LOCK_EX)===false)throw new RuntimeException('No se pudo registrar la migración.');}}finally{flock($h,LOCK_UN);fclose($h);}}
 $marker=ROOT.'/storage/schema-021.lock';
 if(!is_file($marker)){$h=fopen(ROOT.'/storage/schema-021.mutex','c');if(!$h||!flock($h,LOCK_EX))throw new RuntimeException('No se pudo bloquear la ampliación 021.');try{if(!is_file($marker)){foreach(explode(';',file_get_contents(ROOT.'/database/migrations/021.sql')) as $q)if(trim($q)!=='')sql($q);if(file_put_contents($marker,'021',LOCK_EX)===false)throw new RuntimeException('No se pudo registrar la ampliación 021.');}}finally{flock($h,LOCK_UN);fclose($h);}}
 $marker=ROOT.'/storage/schema-022.lock';
 if(!is_file($marker)){ $h=fopen(ROOT.'/storage/schema-022.mutex','c');if(!$h||!flock($h,LOCK_EX))throw new RuntimeException('Migración bloqueada.');try{if(!is_file($marker)){foreach(explode(';',file_get_contents(ROOT.'/database/migrations/022.sql')) as $q)if(trim($q)!=='')sql($q);if(file_put_contents($marker,'022',LOCK_EX)===false)throw new RuntimeException('Migración no registrada.');}}finally{flock($h,LOCK_UN);fclose($h);}}
 $marker=ROOT.'/storage/schema-023.lock';
 if(!is_file($marker)){$h=fopen(ROOT.'/storage/schema-023.mutex','c');if(!$h||!flock($h,LOCK_EX))throw new RuntimeException('Migración 023 bloqueada.');try{if(!is_file($marker)){foreach(explode(';',file_get_contents(ROOT.'/database/migrations/023.sql')) as $q)if(trim($q)!=='')sql($q);if(file_put_contents($marker,'023',LOCK_EX)===false)throw new RuntimeException('Migración 023 no registrada.');}}finally{flock($h,LOCK_UN);fclose($h);}}
 $marker=ROOT."/storage/schema-025.lock";
 if(!is_file($marker)){
  $h=fopen(ROOT."/storage/schema-025.mutex","c");if(!$h||!flock($h,LOCK_EX))throw new RuntimeException("Migración 025 bloqueada.");
  try{if(!is_file($marker)){if(!sql("SHOW COLUMNS FROM payments LIKE 'mp_order_id'")->fetch())sql("ALTER TABLE payments ADD COLUMN mp_order_id VARCHAR(100) NULL UNIQUE AFTER mp_payment_id");if(file_put_contents($marker,"025",LOCK_EX)===false)throw new RuntimeException("Migración 025 no registrada.");}}finally{flock($h,LOCK_UN);fclose($h);}
 }
 $ready=true;
}
function setting(string $scope,array $defaults=[]): array {extension_schema();$cache=&$GLOBALS['snb_setting_cache'];if(!is_array($cache))$cache=[];if(!array_key_exists($scope,$cache)){$r=sql('SELECT data FROM snb_settings WHERE scope_id=?',[$scope])->fetchColumn();$cache[$scope]=$r?json_decode($r,true):[];}return array_replace($defaults,$cache[$scope]);}
function put_setting(string $scope,array $data): void {sql('INSERT INTO snb_settings(scope_id,data) VALUES(?,?) ON DUPLICATE KEY UPDATE data=VALUES(data)',[$scope,json($data)]);$GLOBALS['snb_setting_cache'][$scope]=$data;}
function app_version(): string {static $v;return $v??=(json_decode(file_get_contents(ROOT.'/version.json'),true)['version']??'0.2.0');}
function general_settings(int $t=0): array {return setting($t?'tenant:'.$t:'global',['title'=>'SENUBIA','subtitle'=>'Sistema Educativo en la Nube con IA','logo_id'=>null,'assistantEnabled'=>true,'assistantRemote'=>false,'chatEnabled'=>true,'registration'=>true,'timezone'=>'America/Argentina/Tucuman','daily_ai_requests'=>50,'daily_ai_tokens'=>20000]);}
function integration_settings(): array {return setting('integrations');}
function public_settings(int $t=0): array {$g=general_settings();if($t)$g=array_replace($g,setting('tenant:'.$t));return $g;}
function http_json(string $url,string $method='GET',?array $body=null,array $headers=[]): array {
 $ch=curl_init($url);curl_setopt_array($ch,[CURLOPT_RETURNTRANSFER=>true,CURLOPT_TIMEOUT=>25,CURLOPT_CONNECTTIMEOUT=>8,CURLOPT_CUSTOMREQUEST=>$method,CURLOPT_HTTPHEADER=>$headers,CURLOPT_PROTOCOLS=>CURLPROTO_HTTPS,CURLOPT_SSL_VERIFYPEER=>true,CURLOPT_SSL_VERIFYHOST=>2]);if($body!==null)curl_setopt($ch,CURLOPT_POSTFIELDS,json($body));
 $text=curl_exec($ch);$status=curl_getinfo($ch,CURLINFO_HTTP_CODE);curl_close($ch);if($text===false||$status<200||$status>=300)throw new RuntimeException('El proveedor no confirmó la operación.');$data=json_decode($text,true);if(!is_array($data))throw new RuntimeException('Respuesta no válida del proveedor.');return $data;
}
function module_permission(string $kind,string $mode='read'): bool {
 if(user()['superadmin']||has(['admin']))return true;$p=setting('permissions:'.tid());
 foreach(roles() as $r){if($mode==="write"&&!in_array($r,modules()[$kind]["roles"]??[],true))continue;if(!isset($p[$r][$kind])||(!empty($p[$r][$kind][$mode])&& !empty($p[$r][$kind]["read"])))return true;}return false;
}
function send_app_mail(string $to,string $subject,string $body): bool {
 $s=integration_settings();if(empty($s['smtp_host'])||empty($s['smtp_from']))return false;
 require_once ROOT.'/app/vendor/PHPMailer/Exception.php';require_once ROOT.'/app/vendor/PHPMailer/PHPMailer.php';require_once ROOT.'/app/vendor/PHPMailer/SMTP.php';
 $m=new \PHPMailer\PHPMailer\PHPMailer(true);$m->isSMTP();$m->Host=$s['smtp_host'];$m->Port=(int)($s['smtp_port']??587);$m->SMTPAuth=!empty($s['smtp_user']);$m->Username=$s['smtp_user']??'';$m->Password=unseal($s['smtp_password']??'');$m->SMTPSecure=($s['smtp_security']??'tls')==='ssl'?'ssl':'tls';$m->Timeout=15;$m->CharSet='UTF-8';$m->setFrom($s['smtp_from'],'SENUBIA');$m->addAddress($to);$m->Subject=$subject;$m->Body=$body;$m->send();return true;
}

require_once ROOT.'/app/academic.php';
require_once ROOT.'/app/grade_windows.php';
require_once ROOT.'/app/visits.php';

require_once ROOT.'/app/notifications.php';
