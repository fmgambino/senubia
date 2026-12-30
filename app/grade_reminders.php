<?php
// CLI only. Hostinger cron executes every five minutes; no public endpoint.
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require __DIR__.'/errors.php';
require __DIR__.'/bootstrap.php';
require __DIR__.'/extension.php';
extension_schema();
$mutex=fopen(ROOT.'/storage/grade-reminders.mutex','c');
if(!$mutex||!flock($mutex,LOCK_EX|LOCK_NB))exit;
$now=time();$count=0;$sent=0;
try{
 foreach(sql('SELECT w.*,t.name AS tenant_name FROM snb_grade_windows w JOIN tenants t ON t.id=w.tenant_id WHERE t.active=1 AND w.enabled=1 AND w.opens_at<=? AND w.closes_at>=? ORDER BY w.closes_at',[$now,$now-86400])->fetchAll() as $w){
  $left=(int)$w['closes_at']-$now;$stage=$left<=0?'closed':($left<=7200?'2h':($left<=86400?'24h':($left<=259200?'72h':'opened')));
  $title=match($stage){'closed'=>'Cerró la carga de notas','2h'=>'Últimas 2 horas para cargar notas','24h'=>'Queda menos de un día para cargar notas','72h'=>'Quedan menos de 3 días para cargar notas',default=>'Se habilitó la carga de notas'};
  $stages=($left>0&&$left<=7200)?['24h','2h']:[$stage];
  $ids=[];
  foreach(sql("SELECT id,data FROM resources WHERE tenant_id=? AND kind='course'",[$w['tenant_id']])->fetchAll() as $c){$d=json_decode($c['data'],true);if((string)($d['year']??'')!==$w['school_year']||($w['course_id']&&(int)$w['course_id']!==(int)$c['id']))continue;$id=(int)($d['teacher_id']??0);if($id)$ids[$id]=true;}
  $body=$w['tenant_name'].' · '.$w['school_year'].' · '.$w['period']."\n".($w['course_id']?'Materia asignada específica.':'Todas tus materias del ciclo.')."\nVencimiento: ".date('d/m/Y H:i',(int)$w['closes_at']).' (hora Argentina).'. "\nIngresá a SENUBIA > Calificaciones oficiales.";
  foreach($stages as $stage){
  $title=match($stage){'closed'=>'Cerró la carga de notas','2h'=>'Últimas 2 horas para cargar notas','24h'=>'Últimas 24 horas para cargar notas','72h'=>'Quedan menos de 3 días para cargar notas',default=>'Se habilitó la carga de notas'};
  foreach(array_keys($ids) as $uid){
   $u=sql('SELECT u.id,m.roles FROM users u JOIN memberships m ON m.user_id=u.id WHERE u.active=1 AND m.tenant_id=? AND u.id=?',[$w['tenant_id'],$uid])->fetch();if(!$u||!in_array('teacher',json_decode($u['roles'],true)??[],true))continue;
   db()->beginTransaction();try{
    $new=sql('INSERT IGNORE INTO snb_grade_reminders(window_id,revision,user_id,stage) VALUES(?,?,?,?)',[$w['id'],$w['revision'],$uid,$stage])->rowCount();
    if($new){$rid=(int)db()->lastInsertId();sql('INSERT INTO snb_notifications(tenant_id,recipient_id,created_by,title,body) VALUES(?,?,?,?,?)',[$w['tenant_id'],$uid,$w['created_by'],$title,$body]);$nid=(int)db()->lastInsertId();sql('UPDATE snb_grade_reminders SET notification_id=? WHERE id=?',[$nid,$rid]);$count++;}
    db()->commit();
   }catch(Throwable $e){if(db()->inTransaction())db()->rollBack();throw $e;}
  }
 }
 }
 $smtp=integration_settings();$configured=!empty($smtp['smtp_host'])&&!empty($smtp['smtp_from']);
 if($configured){
  foreach(sql("SELECT r.*,w.tenant_id,w.enabled,w.revision AS current_revision,u.email,u.active,n.title,n.body FROM snb_grade_reminders r JOIN snb_grade_windows w ON w.id=r.window_id JOIN users u ON u.id=r.user_id JOIN snb_notifications n ON n.id=r.notification_id WHERE r.email_status='pending' AND r.next_attempt<=? ORDER BY r.id DESC LIMIT 6",[$now])->fetchAll() as $r){
   $member=sql('SELECT roles FROM memberships WHERE tenant_id=? AND user_id=?',[$r['tenant_id'],$r['user_id']])->fetchColumn();
   if(!$r['enabled']||$r['revision']!=$r['current_revision']||!$r['active']||!in_array('teacher',json_decode($member?:'[]',true)??[],true)){sql("UPDATE snb_grade_reminders SET email_status='cancelled' WHERE id=?",[$r['id']]);continue;}
   // Do not send obsolete earlier warnings after a more recent one was queued.
   if(sql('SELECT id FROM snb_grade_reminders WHERE window_id=? AND revision=? AND user_id=? AND id>? LIMIT 1',[$r['window_id'],$r['revision'],$r['user_id'],$r['id']])->fetch()){sql("UPDATE snb_grade_reminders SET email_status='superseded' WHERE id=?",[$r['id']]);continue;}
   try{if(!send_app_mail($r['email'],$r['title'],$r['body']))throw new RuntimeException('SMTP unavailable');sql("UPDATE snb_grade_reminders SET email_status='sent',attempts=attempts+1 WHERE id=?",[$r['id']]);$sent++;}
   catch(Throwable $e){sql("UPDATE snb_grade_reminders SET attempts=attempts+1,next_attempt=?,email_status=IF(attempts>=5,'failed','pending') WHERE id=?",[$now+3600,$r['id']]);}
  }
 }
 require_once ROOT.'/app/grade_notify029.php';$sent+=grade_mail_worker029();
 echo json(['queued'=>$count,'emails_sent'=>$sent,'smtp_configured'=>$configured]).PHP_EOL;
}finally{flock($mutex,LOCK_UN);fclose($mutex);}
