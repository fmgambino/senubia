<?php
require dirname(__DIR__)."/app/bootstrap.php";
require ROOT."/app/extension.php";
extension_schema();
if (!str_ends_with(config()["db_name"],"_snb027qa")) throw new Exception("Unsafe database");
if (sql("SELECT COUNT(*) FROM users")->fetchColumn()) throw new Exception("Fixture already seeded");
$pw=bin2hex(random_bytes(16));
file_put_contents(ROOT."/storage/test-password",$pw);
chmod(ROOT."/storage/test-password",0600);
$db=db();$db->beginTransaction();
try{
 $hash=password_hash($pw,PASSWORD_DEFAULT);
 foreach([["SENUBIA QA SuperAdmin","qa-super@example.invalid",1],["QA Docente","qa-teacher@example.invalid",0],["QA Admin","qa-admin@example.invalid",0],["QA Alumno","qa-student@example.invalid",0],["QA Otra","qa-other@example.invalid",0]] as $u)sql("INSERT INTO users(name,email,password_hash,superadmin) VALUES(?,?,?,?)",[$u[0],$u[1],$hash,$u[2]]);
 foreach([["QA Institución A","qa-institution-a"],["QA Institución B","qa-institution-b"]] as $t)sql("INSERT INTO tenants(name,slug,active) VALUES(?,?,1)",$t);
 foreach([[1,2,["teacher"]],[1,3,["admin"]],[1,4,["student"]],[2,5,["teacher"]]] as $m)sql("INSERT INTO memberships(tenant_id,user_id,roles) VALUES(?,?,?)",[$m[0],$m[1],json($m[2])]);
 foreach([["QA 150",150,1000,1],["QA 300",300,3000,3],["QA 500",500,6000,6],["QA 750",750,12000,12],["QA +1000",null,0,1]] as $p)sql("INSERT INTO plans(name,max_students,price,months,enabled) VALUES(?,?,?,?,?)",[$p[0],$p[1],$p[2],$p[3],$p[2]>0?1:0]);
 foreach([1,2] as $t)sql("INSERT INTO subscriptions(tenant_id,plan_id,starts_on,ends_on,status) VALUES(?,1,DATE_SUB(CURDATE(),INTERVAL 1 DAY),DATE_ADD(CURDATE(),INTERVAL 30 DAY),'active')",[$t]);
 $db->commit();echo "Synthetic fixture: 5 users, 2 tenants, 5 plans and 2 active subscriptions.\n";
}catch(Throwable $e){$db->rollBack();throw $e;}
