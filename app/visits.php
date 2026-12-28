<?php
function record_visit(string $page,string $source='',bool $heartbeat=false): void {
    if(preg_match('/bot|spider|crawler|headless|curl|wget/i',$_SERVER['HTTP_USER_AGENT']??''))return;
    $_SESSION['visit_identity']??=bin2hex(random_bytes(24));$visitor=hash('sha256',$_SESSION['visit_identity']);$t=(int)($_SESSION['tenant_id']??0);
    if($heartbeat){sql('UPDATE snb_visits SET seen_at=UTC_TIMESTAMP() WHERE id=? AND visitor=?',[(int)($_SESSION['last_visit_id']??0),$visitor]);return;}
    if(time()-(int)($_SESSION['visit_last']??0)<3)return;
    $host=strtolower((string)parse_url($source,PHP_URL_HOST));$local=strtolower(explode(':',$_SERVER['HTTP_HOST']??'')[0]);
    $host=($host&&$host!==$local&&preg_match('/^[a-z0-9.-]{1,190}$/',$host))?$host:'Directo / interno';
    $ua=$_SERVER['HTTP_USER_AGENT']??'';$device=preg_match('/iPad|Tablet/i',$ua)?'Tablet':(preg_match('/Mobile|Android|iPhone/i',$ua)?'Móvil':'Escritorio');
    sql('INSERT INTO snb_visits(visitor,tenant_id,page,source,device,created_at,seen_at) VALUES(?,?,?,?,?,UTC_TIMESTAMP(),UTC_TIMESTAMP())',[$visitor,$t,$page,$host,$device]);$_SESSION['last_visit_id']=(int)db()->lastInsertId();$_SESSION['visit_last']=time();
    if(empty($_SESSION['visit_cleaned'])){sql('DELETE FROM snb_visits WHERE created_at<DATE_SUB(UTC_TIMESTAMP(),INTERVAL 90 DAY) LIMIT 1000');$_SESSION['visit_cleaned']=true;}
}
