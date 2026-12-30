<?php
function chat_thread(int $id): array {$r=sql('SELECT t.* FROM snb_threads t JOIN snb_chat_members m ON m.thread_id=t.id WHERE t.id=? AND t.tenant_id=? AND m.user_id=?',[$id,tid(),user()['id']])->fetch();if(!$r)fail('Conversación no encontrada.',404);return $r;}
if(str_starts_with($action,'chat_')){
 if(!general_settings(tid())['chatEnabled'])fail('El chat está deshabilitado por la institución.',403);
 sql('INSERT INTO snb_presence(tenant_id,user_id,seen_at) VALUES(?,?,NOW()) ON DUPLICATE KEY UPDATE seen_at=NOW()',[tid(),user()['id']]);
}
if($action==='chat_contacts'){
 $out=sql('SELECT u.id,u.name,m.roles,p.seen_at FROM memberships m JOIN users u ON u.id=m.user_id LEFT JOIN snb_presence p ON p.user_id=u.id AND p.tenant_id=m.tenant_id WHERE m.tenant_id=? AND u.active=1 AND u.id<>? ORDER BY u.name',[tid(),user()['id']])->fetchAll();$out=array_values(array_filter($out,fn($r)=>!membership_pending(tid(),(int)$r['id'])));foreach($out as &$r){$p=setting('user:'.$r['id']);$r['oficina']=$p['oficina']??'';$r['online']=$r['seen_at']&&strtotime($r['seen_at'])>time()-60;}reply($out);
}
if($action==='chat_threads'){
 reply(sql('SELECT t.*,m.last_read,(SELECT COUNT(*) FROM snb_messages x WHERE x.thread_id=t.id AND x.id>m.last_read AND x.user_id<>m.user_id) AS unread FROM snb_threads t JOIN snb_chat_members m ON m.thread_id=t.id WHERE t.tenant_id=? AND m.user_id=? ORDER BY t.id DESC',[tid(),user()['id']])->fetchAll());
}
if($action==='chat_create'&&$method==='POST'){
 $b=input();$ids=array_values(array_unique(array_map('intval',(array)($b['members']??[]))));$ids=array_values(array_diff($ids,[(int)user()['id']]));if(!$ids||count($ids)>60)fail('Seleccioná entre 1 y 60 contactos.');foreach($ids as $id)if(!sql('SELECT 1 FROM memberships m JOIN users u ON u.id=m.user_id WHERE m.tenant_id=? AND m.user_id=? AND u.active=1',[tid(),$id])->fetch()||membership_pending(tid(),$id))fail('Contacto no válido.');$ids[]=(int)user()['id'];$title=trim($b['title']??'Conversación');if(!$title||strlen($title)>150)fail('Nombre inválido.');db()->beginTransaction();try{sql('INSERT INTO snb_threads(tenant_id,title,created_by) VALUES(?,?,?)',[tid(),$title,user()['id']]);$id=(int)db()->lastInsertId();foreach($ids as $member)sql('INSERT INTO snb_chat_members(thread_id,user_id) VALUES(?,?)',[$id,$member]);db()->commit();reply(['id'=>$id]);}catch(Throwable $e){db()->rollBack();throw $e;}
}
if($action==='chat_messages'){
 $id=(int)($_GET['thread_id']??0);chat_thread($id);$after=max(0,(int)($_GET['after']??0));$rows=sql('SELECT x.*,u.name FROM snb_messages x JOIN users u ON u.id=x.user_id WHERE x.thread_id=? AND x.id>? ORDER BY x.id LIMIT 200',[$id,$after])->fetchAll();$members=sql('SELECT m.user_id,m.last_read,u.name FROM snb_chat_members m JOIN users u ON u.id=m.user_id WHERE m.thread_id=?',[$id])->fetchAll();reply(['messages'=>$rows,'members'=>$members]);
}
if($action==='chat_send'&&$method==='POST'){
 $b=input();$id=(int)($b['thread_id']??0);chat_thread($id);$text=trim($b['body']??'');$file=(int)($b['file_id']??0);if((!$text&&!$file)||strlen($text)>10000)fail('Mensaje vacío o demasiado largo.');if($file&&!sql('SELECT id FROM files WHERE tenant_id=? AND id=? AND user_id=? AND purpose=\'chat\'',[tid(),$file,user()['id']])->fetch())fail('Adjunto inválido.');sql('INSERT INTO snb_messages(thread_id,user_id,body,file_id) VALUES(?,?,?,?)',[$id,user()['id'],$text,$file?:null]);reply(['id'=>(int)db()->lastInsertId()]);
}
if($action==='chat_read'&&$method==='POST'){$b=input();$id=(int)($b['thread_id']??0);chat_thread($id);$last=(int)sql('SELECT COALESCE(MAX(id),0) FROM snb_messages WHERE thread_id=?',[$id])->fetchColumn();sql('UPDATE snb_chat_members SET last_read=GREATEST(last_read,?) WHERE thread_id=? AND user_id=?',[$last,$id,user()['id']]);reply(['ok'=>true]);}
