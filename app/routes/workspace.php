<?php
// Espacios personales, auditoría filtrada y estadísticas. Ningún dato privado se cachea en la PWA.
if($action==='platform_context'&&$method==='POST'){super();unset($_SESSION['tenant_id']);reply(['ok'=>true]);}
function notification_rows(): array {
    $u=user();$t=(int)($_SESSION['tenant_id']??0);if($t)tid();$id=(int)$u['id'];
    $rows=sql("SELECT n.*,r.read_at,r.dismissed,u.name AS sender FROM snb_notifications n JOIN users u ON u.id=n.created_by LEFT JOIN snb_notification_reads r ON r.notification_id=n.id AND r.user_id=? WHERE (n.tenant_id=0 OR n.tenant_id=?) AND (n.recipient_id IS NULL OR n.recipient_id=?) AND COALESCE(r.dismissed,0)=0 ORDER BY n.id DESC LIMIT 300",[$id,$t,$id])->fetchAll();
    $out=[];foreach($rows as $r)$out[]=['key'=>'n'.$r['id'],'title'=>$r['title'],'body'=>$r['body'],'created_at'=>$r['created_at'],'sender'=>$r['sender'],'read'=>(bool)$r['read_at']];
    if($t)foreach(sql("SELECT r.*,u.name AS sender FROM resources r LEFT JOIN users u ON u.id=r.created_by WHERE tenant_id=? AND kind='notice' ORDER BY id DESC",[$t])->fetchAll() as $r){$r['data']=json_decode($r['data'],true);if(can_read($r)){$d=$r['data'];$out[]=['key'=>'r'.$r['id'],'title'=>$d['title']??'Aviso','body'=>$d['body']??'','created_at'=>$r['created_at'],'sender'=>$r['sender']??'Sistema','read'=>!empty($d['read_by']['u'.$id])];}}
    usort($out,fn($a,$b)=>strcmp($b['created_at'],$a['created_at']));return array_slice($out,0,300);
}
if($action==='visit'&&$method==='POST'){
    // API incluida después de auth: las visitas públicas se registran al servir index.php.
    $b=input();$page=(string)($b['page']??'home');if(!preg_match('/^[a-z][a-z0-9_-]{0,79}$/',$page))fail('Página inválida.');
    record_visit($page,(string)($b['source']??''),!empty($b['heartbeat']));reply(['ok'=>true]);
}
if($action==='notifications'){
    if($method==='GET')reply(notification_rows());
    $b=input();$keys=!empty($b['all'])?array_column(notification_rows(),'key'):(array)($b['keys']??[]);$allowed=array_column(notification_rows(),null,'key');
    foreach(array_slice($keys,0,300) as $key){if(!isset($allowed[$key]))fail('Notificación no disponible.',403);$id=(int)substr($key,1);if($key[0]==='n')sql('INSERT INTO snb_notification_reads(notification_id,user_id,read_at) VALUES(?,?,UTC_TIMESTAMP()) ON DUPLICATE KEY UPDATE read_at=UTC_TIMESTAMP()',[$id,user()['id']]);else sql('UPDATE resources SET data=JSON_SET(data,?,?),rev=rev+1 WHERE tenant_id=? AND id=?',['$.read_by.u'.user()['id'],date(DATE_ATOM),tid(),$id]);}
    reply(['ok'=>true]);
}
if($action==='platform_notice'&&$method==='POST'){
    super();$b=input();$title=trim((string)($b['title']??''));$body=trim((string)($b['body']??''));if(!$title||strlen($title)>150||!$body||strlen($body)>10000)fail('Asunto o mensaje inválido.');
    $t=(int)($b['tenant_id']??0);if($t&&!sql('SELECT id FROM tenants WHERE id=?',[$t])->fetch())fail('Institución inválida.');
    // Un aviso de plataforma puede dirigirse a todas las instituciones o a una concreta.
    sql('INSERT INTO snb_notifications(tenant_id,created_by,title,body) VALUES(?,?,?,?)',[$t,user()['id'],$title,$body]);audit('platform.notice.sent',['tenant_id'=>$t],0);reply(['ok'=>true]);
}
if($action==='workspace'){
    $u=user();$t=(int)($_SESSION['tenant_id']??0);if($t)tid();$rs=$t?roles():[];$counts=[];$recent=[];
    if($t){foreach(sql('SELECT * FROM resources WHERE tenant_id=? ORDER BY id DESC',[$t])->fetchAll() as $r){$r['data']=json_decode($r['data'],true);if(!isset(modules()[$r['kind']])||!can_read($r))continue;$k=$r['kind'];$counts[$k]=($counts[$k]??0)+1;if(count($recent)<8)$recent[]=['kind'=>$k,'title'=>$r['data']['title']??$r['data']['name']??$r['data']['concept']??modules()[$k]['title']];}}
    $requested=(string)($_GET['role']??'');$profile=$u['superadmin']?'superadmin':(in_array($requested,$rs,true)?$requested:($rs[0]??'staff'));$cards=[];
    $sets=[
      'admin'=>['student','course','enrollment','notice'],'director'=>['student','course','student_attendance','conduct'],
      'secretary'=>['student','enrollment','course','notice'],'teacher'=>['grade','course','task','payslip'],
      'accountant'=>['fee','expense','payslip','notice'],'hr'=>['staff','leave','punch','payslip'],
      'preceptor'=>['student','student_attendance','conduct','notice'],'student'=>['course','task','grade','fee'],
      'guardian'=>['student','grade','fee','notice'],'staff'=>['payslip','leave','punch','notice']];
    foreach($sets[$profile]??[] as $k)if(isset(modules()[$k]))$cards[]=['kind'=>$k,'label'=>modules()[$k]['title'],'value'=>$counts[$k]??0];
    if($u['superadmin']){$cards=[['kind'=>'institutions','label'=>'Instituciones','value'=>(int)sql('SELECT COUNT(*) FROM tenants')->fetchColumn()],['kind'=>'users','label'=>'Cuentas de usuarios','value'=>(int)sql('SELECT COUNT(*) FROM users')->fetchColumn()],['kind'=>'plans','label'=>'Suscripciones activas','value'=>(int)sql("SELECT COUNT(*) FROM subscriptions WHERE status='active' AND starts_on<=CURDATE() AND ends_on>=CURDATE()")->fetchColumn()],['kind'=>'statistics','label'=>'Visitantes activos · 5 min','value'=>(int)sql('SELECT COUNT(DISTINCT visitor) FROM snb_visits WHERE seen_at>=DATE_SUB(UTC_TIMESTAMP(),INTERVAL 5 MINUTE)')->fetchColumn()]];}
    $activity=sql('SELECT action,created_at FROM audit WHERE user_id=? ORDER BY id DESC LIMIT 8',[$u['id']])->fetchAll();
    reply(['profile'=>$profile,'roles'=>$rs,'cards'=>$cards,'recent'=>$recent,'activity'=>$activity,'unread'=>count(array_filter(notification_rows(),fn($n)=>!$n['read']))]);
}
if($action==='directory'){
    $u=user();if($u['superadmin']&&($_GET['scope']??'')==='global'){$rows=sql('SELECT id,name,email,active,superadmin FROM users ORDER BY name')->fetchAll();foreach($rows as &$row){$row['memberships']=sql('SELECT m.tenant_id,t.name,m.roles FROM memberships m JOIN tenants t ON t.id=m.tenant_id WHERE m.user_id=?',[$row['id']])->fetchAll();}reply($rows);}
    permit(['admin']);$rows=sql('SELECT u.id,u.name,u.email,u.active,u.superadmin,m.roles FROM users u JOIN memberships m ON m.user_id=u.id WHERE m.tenant_id=? ORDER BY u.name',[tid()])->fetchAll();foreach($rows as &$row)$row['membership_status']=setting('membership:'.tid().':'.$row['id'])['status']??'active';reply($rows);
}
if($action==='audit_query'){
    $u=user();$where=[];$params=[];
    if(!$u['superadmin']){permit(['admin','director']);$where[]='a.tenant_id=?';$params[]=tid();}
    elseif(isset($_GET['tenant_id'])&&$_GET['tenant_id']!==''){$where[]='a.tenant_id=?';$params[]=(int)$_GET['tenant_id'];}
    foreach(['from','to'] as $k)if(!empty($_GET[$k])){if(!preg_match('/^\d{4}-\d{2}-\d{2}$/',$_GET[$k]))fail('Fecha inválida.');$where[]='a.created_at'.($k==='from'?'>=?':'<=?');$params[]=$_GET[$k].($k==='from'?' 00:00:00':' 23:59:59');}
    if(!empty($_GET['q'])){$where[]='(a.action LIKE ? OR u.name LIKE ?)';$params[]='%'.substr((string)$_GET['q'],0,100).'%';$params[]=end($params);}
    $filter=$where?' WHERE '.implode(' AND ',$where):'';$limit=(int)($_GET['limit']??50);if(!in_array($limit,[5,10,25,50,100,250,500,1000],true))$limit=50;$offset=max(0,min(1000000,(int)($_GET['offset']??0)));
    $base=' FROM audit a LEFT JOIN users u ON u.id=a.user_id LEFT JOIN tenants t ON t.id=a.tenant_id';
    $total=(int)sql('SELECT COUNT(*)'.$base.$filter,$params)->fetchColumn();$rows=sql('SELECT a.*,u.name,t.name AS institution'.$base.$filter.' ORDER BY a.id DESC LIMIT '.$limit.' OFFSET '.$offset,$params)->fetchAll();
    reply(['rows'=>$rows,'total'=>$total,'offset'=>$offset,'limit'=>$limit]);
}
if($action==='statistics'){
    super();$begin=microtime(true);$days=max(1,min(90,(int)($_GET['days']??7)));$range='created_at>=DATE_SUB(UTC_TIMESTAMP(),INTERVAL '.$days.' DAY)';
    $summary=sql('SELECT COUNT(*) AS views,COUNT(DISTINCT visitor) AS visitors FROM snb_visits WHERE '.$range)->fetch();
    $active=sql('SELECT COUNT(DISTINCT visitor) FROM snb_visits WHERE seen_at>=DATE_SUB(UTC_TIMESTAMP(),INTERVAL 5 MINUTE)')->fetchColumn();
    $groups=[];foreach(['source','device','page'] as $dim)$groups[$dim]=sql('SELECT '.$dim.' AS label,COUNT(*) AS value FROM snb_visits WHERE '.$range.' GROUP BY '.$dim.' ORDER BY value DESC LIMIT 15')->fetchAll();
    $series=sql('SELECT DATE(created_at) AS label,COUNT(*) AS value FROM snb_visits WHERE '.$range.' GROUP BY DATE(created_at) ORDER BY label')->fetchAll();
    $live=sql('SELECT page,device,source,MAX(seen_at) AS seen_at FROM snb_visits WHERE seen_at>=DATE_SUB(UTC_TIMESTAMP(),INTERVAL 5 MINUTE) GROUP BY visitor,page,device,source ORDER BY seen_at DESC LIMIT 30')->fetchAll();
    $storage=setting('stats:storage');if(empty($storage['measured_at'])||time()-$storage['measured_at']>60){$bytes=0;$count=0;$partial=false;try{$it=new RecursiveIteratorIterator(new RecursiveDirectoryIterator(ROOT.'/storage',FilesystemIterator::SKIP_DOTS));foreach($it as $f){if($f->isLink())continue;if($f->isFile()){$bytes+=$f->getSize();$count++;if($count>=20000){$partial=true;break;}}}}catch(Throwable $e){$partial=true;}$storage=['bytes'=>$bytes,'files'=>$count,'partial'=>$partial,'measured_at'=>time()];put_setting('stats:storage',$storage);}
    $dbBytes=(int)sql('SELECT COALESCE(SUM(data_length+index_length),0) FROM information_schema.tables WHERE table_schema=DATABASE()')->fetchColumn();
    $free=@disk_free_space(ROOT.'/storage');
    reply(['generated_at'=>gmdate(DATE_ATOM),'refresh_seconds'=>10,'days'=>$days,'views'=>(int)$summary['views'],'visitors'=>(int)$summary['visitors'],'active'=>(int)$active,'groups'=>$groups,'series'=>$series,'live'=>$live,'health'=>['application'=>'Operativa','database'=>'Conectada','php'=>PHP_VERSION,'version'=>app_version(),'query_ms'=>round((microtime(true)-$begin)*1000,1),'storage'=>$storage,'database_bytes'=>$dbBytes,'filesystem_free_bytes'=>$free===false?null:$free,'hosting_quota_bytes'=>null],'retention_days'=>90]);
}
