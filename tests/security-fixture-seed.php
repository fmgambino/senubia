<?php
// This script initializes ONLY a named disposable SQLite fixture. Never use live configuration or MySQL.
declare(strict_types=1);
if($argc!==2||!is_dir($argv[1])||!str_contains(basename($argv[1]),'snb27-security-'))die("Invalid fixture path\n");
$root=realpath($argv[1]);$pdo=new PDO('sqlite:'.$root.'/fixture.sqlite');
$pdo->setAttribute(PDO::ATTR_ERRMODE,PDO::ERRMODE_EXCEPTION);
$pdo->exec("
CREATE TABLE users(id INTEGER PRIMARY KEY,name TEXT,email TEXT,password_hash TEXT,superadmin INTEGER,active INTEGER);
CREATE TABLE tenants(id INTEGER PRIMARY KEY,name TEXT,slug TEXT,active INTEGER);
CREATE TABLE memberships(tenant_id INTEGER,user_id INTEGER,roles TEXT,PRIMARY KEY(tenant_id,user_id));
CREATE TABLE resources(id INTEGER PRIMARY KEY,tenant_id INTEGER,kind TEXT,data TEXT,rev INTEGER,created_by INTEGER,created_at TEXT);
CREATE TABLE files(id INTEGER PRIMARY KEY,tenant_id INTEGER,user_id INTEGER,purpose TEXT,original_name TEXT,disk_name TEXT,mime TEXT,size_bytes INTEGER);
CREATE TABLE audit(id INTEGER PRIMARY KEY,tenant_id INTEGER,user_id INTEGER,action TEXT,detail TEXT,created_at TEXT DEFAULT CURRENT_TIMESTAMP);
CREATE TABLE snb_settings(scope_id TEXT PRIMARY KEY,data TEXT);
CREATE TABLE snb_notifications(id INTEGER PRIMARY KEY,tenant_id INTEGER,recipient_id INTEGER,created_by INTEGER,title TEXT,body TEXT);
CREATE TABLE snb_notification_reads(notification_id INTEGER,user_id INTEGER,read_at TEXT,dismissed INTEGER);
CREATE TABLE payment_settings(owner_id INTEGER PRIMARY KEY,mp_token TEXT,mp_webhook_secret TEXT,mp_enabled INTEGER);
CREATE TABLE snb_cue_registry(cue TEXT PRIMARY KEY,name TEXT,province TEXT);
");
$hash=password_hash('TEST-fixture-only',PASSWORD_DEFAULT);
$u=$pdo->prepare("INSERT INTO users VALUES(?,?,?,?,?,?)");
foreach([[1,'ADMIN_A','a@example.invalid',0,1],[2,'TEACHER_A','t@example.invalid',0,1],[3,'STUDENT_B','s@example.invalid',0,1],[4,'SHARED','x@example.invalid',0,1],[5,'SUPER','p@example.invalid',1,1],[6,'PENDING','w@example.invalid',0,1],[7,'REVOKED','r@example.invalid',0,1],[8,'TEACHER_A_2','tt@example.invalid',0,1]] as [$id,$name,$email,$super,$active])$u->execute([$id,$name,$email,$hash,$super,$active]);
$pdo->exec("INSERT INTO tenants VALUES(1,'ALFA','alpha',1),(2,'BETA','beta',1),(3,'DISABLED','disabled',0)");
$m=$pdo->prepare("INSERT INTO memberships VALUES(?,?,?)");
foreach([[1,1,['admin']],[1,2,['teacher']],[2,3,['student']],[1,4,['teacher']],[2,4,['teacher']],[1,6,['student']],[1,7,['teacher']],[1,8,['teacher']]] as [$t,$id,$roles])$m->execute([$t,$id,json_encode($roles)]);
$rs=$pdo->prepare("INSERT INTO resources VALUES(?,?,?,?,1,1,CURRENT_TIMESTAMP)");
$rs->execute([101,1,'student',json_encode(['name'=>'ALFA_STUDENT','user_id'=>2])]);
$rs->execute([202,2,'student',json_encode(['name'=>'BETA_STUDENT','user_id'=>3])]);
$rs->execute([103,1,'course',json_encode(['name'=>'ALFA_COURSE','teacher_id'=>2])]);
$rs->execute([203,2,'course',json_encode(['name'=>'BETA_COURSE','teacher_id'=>4])]);
$rs->execute([105,1,'enrollment',json_encode(['student_id'=>101,'course_id'=>103,'status'=>'Inscripto'])]);
$rs->execute([106,1,'grade',json_encode(['student_id'=>101,'course_id'=>103,'grade'=>'7','published'=>true])]);
$fi=$pdo->prepare("INSERT INTO files VALUES(?,?,?,?,?,?,?,?)");
foreach([[301,1,4,'material','ALFA_FILE.txt','alpha.txt'],[302,2,4,'material','BETA_FILE.txt','beta.txt'],[303,2,4,'profile','PERSONAL.txt','profile.txt']] as [$id,$t,$u,$p,$n,$disk]){$val=basename($n,'.txt');file_put_contents($root.'/storage/private/'.$disk,$val);$fi->execute([$id,$t,$u,$p,$n,$disk,'text/plain',strlen($val)]);}
$set=$pdo->prepare('INSERT INTO snb_settings VALUES(?,?)');
$set->execute(['membership:1:6',json_encode(['status'=>'pending'])]);
$set->execute(['session-revoked:7',json_encode(['epoch'=>'NEW'])]);
$set->execute(['permissions:1',json_encode(['teacher'=>['notice'=>['read'=>false,'write'=>false]]])]);
$pdo->exec("INSERT INTO audit(tenant_id,user_id,action,detail) VALUES(1,1,'ALFA_EVENT','{}'),(2,3,'BETA_EVENT','{}')");

$pdo->exec("
CREATE TABLE plans(id INTEGER PRIMARY KEY,name TEXT,max_students INTEGER,price TEXT,months INTEGER,enabled INTEGER);
CREATE TABLE subscriptions(tenant_id INTEGER PRIMARY KEY,plan_id INTEGER,starts_on TEXT,ends_on TEXT,status TEXT);
CREATE TABLE payments(id INTEGER PRIMARY KEY,tenant_id INTEGER,owner_id INTEGER,payer_user_id INTEGER,purpose TEXT,method TEXT,status TEXT,amount TEXT,currency TEXT,created_at TEXT,paid_at TEXT,plan_snapshot TEXT,mp_order_id TEXT,checkout_url TEXT);
CREATE TABLE snb_mp_contracts(id INTEGER PRIMARY KEY,tenant_id INTEGER,payment_id INTEGER,environment TEXT,status TEXT,payment_status TEXT,plan_id INTEGER,months INTEGER,amount TEXT,currency TEXT,last_paid_at TEXT,next_debit_at TEXT);
CREATE TABLE snb_mp_charges(id INTEGER PRIMARY KEY,contract_id INTEGER,invoice_id TEXT,amount TEXT,currency TEXT,debit_date TEXT,invoice_status TEXT,payment_status TEXT,coverage_end TEXT);
INSERT INTO plans VALUES(1,'FIXTURE_PLAN',150,'100.00',1,1);
INSERT INTO subscriptions VALUES(1,1,'2026-01-01','2027-01-01','active'),(2,1,'2026-01-01','2027-01-01','active');
INSERT INTO payments VALUES(401,1,0,2,'subscription',NULL,'pending','100.00','ARS','2026-12-29',NULL,'{}',NULL,NULL),
 (402,2,0,4,'subscription','mercadopago','paid','100.00','ARS','2026-12-29','2026-12-29','{}',NULL,NULL),
 (403,1,0,5,'subscription','mp_test','pending','100.00','ARS','2026-12-29',NULL,'{}',NULL,NULL);
INSERT INTO snb_mp_contracts VALUES(601,2,402,'production','authorized','approved',1,1,'100.00','ARS',NULL,NULL),
 (603,1,403,'test','pending','pending',1,1,'100.00','ARS',NULL,NULL);
");
