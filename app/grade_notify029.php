<?php
function grade_notify029(int $sid,int $course,array $before,array $after): void {
 $s=resource($sid,'student')['data'];$c=resource($course,'course')['data'];
 $recipients=array_unique(array_filter([(int)($s['guardian_id']??0),(int)($s['secondary_guardian_id']??0)]));
 foreach([5=>'1° Trimestre',11=>'2° Trimestre',17=>'3° Trimestre',24=>'Promedio final'] as $i=>$label){
  if($after[$i]===null||($before[$i]!==null&&snb027_display_grade($after[$i])===snb027_display_grade($before[$i])))continue;
  $period=$i===24?'3° Trimestre':$label;
  if($i===24&&$after[23]!==null)$period='Recuperación Febrero';elseif($i===24&&$after[20]!==null)$period='Recuperación Diciembre';
  // Do not disclose draft grades outside official publication windows.
  $now=time();if(!sql('SELECT id FROM snb_grade_windows WHERE tenant_id=? AND school_year=? AND period=? AND (course_id IS NULL OR course_id=?) AND enabled=1 AND opens_at<=? AND closes_at>? LIMIT 1',[tid(),$c['year'],$period,$course,$now,$now])->fetch())continue;
  foreach($recipients as $uid){
   $u=sql('SELECT u.id,m.roles FROM users u JOIN memberships m ON m.user_id=u.id WHERE m.tenant_id=? AND u.id=? AND u.active=1',[tid(),$uid])->fetch();
   if(!$u||!in_array('guardian',json_decode($u['roles'],true)??[],true))continue;
   $title='Nueva calificación definitiva';$body=($s['name']??'Alumno').' · '.$c['subject'].' · '.$c['name'].' · '.$label.': '.rtrim(rtrim(number_format(snb027_display_grade($after[$i]),2,',',''),'0'),',');
   sql('INSERT INTO snb_notifications(tenant_id,recipient_id,created_by,title,body) VALUES(?,?,?,?,?)',[tid(),$uid,user()['id'],$title,$body]);
   $nid=(int)db()->lastInsertId();sql('INSERT INTO snb_grade_mail029(notification_id,tenant_id,user_id) VALUES(?,?,?)',[$nid,tid(),$uid]);
  }
 }
}
function grade_mail_schema029(): void {
 sql("CREATE TABLE IF NOT EXISTS snb_grade_mail029(notification_id BIGINT UNSIGNED PRIMARY KEY,tenant_id BIGINT UNSIGNED NOT NULL,user_id BIGINT UNSIGNED NOT NULL,status VARCHAR(16) NOT NULL DEFAULT 'pending',attempts INT NOT NULL DEFAULT 0,next_attempt BIGINT NOT NULL DEFAULT 0) ENGINE=InnoDB");
}
function grade_mail_worker029(): int {
 grade_mail_schema029();$s=integration_settings();if(empty($s['smtp_host'])||empty($s['smtp_from']))return 0;$sent=0;
 foreach(sql("SELECT q.*,u.email,u.active,m.roles,n.title,n.body FROM snb_grade_mail029 q JOIN users u ON u.id=q.user_id LEFT JOIN memberships m ON m.user_id=q.user_id AND m.tenant_id=q.tenant_id JOIN snb_notifications n ON n.id=q.notification_id WHERE q.status='pending' AND q.next_attempt<=? ORDER BY q.notification_id LIMIT 6",[time()])->fetchAll() as $r){
  if(!$r['active']||!in_array('guardian',json_decode($r['roles']??'[]',true)??[],true)){sql("UPDATE snb_grade_mail029 SET status='cancelled' WHERE notification_id=?",[$r['notification_id']]);continue;}
  try{if(!send_app_mail($r['email'],$r['title'],$r['body']))throw new RuntimeException('SMTP unavailable');sql("UPDATE snb_grade_mail029 SET status='sent',attempts=attempts+1 WHERE notification_id=?",[$r['notification_id']]);$sent++;}
  catch(Throwable $e){sql("UPDATE snb_grade_mail029 SET attempts=attempts+1,next_attempt=?,status=IF(attempts>=5,'failed','pending') WHERE notification_id=?",[time()+3600,$r['notification_id']]);}
 }return $sent;
}
