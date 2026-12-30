<?php
require dirname(__DIR__)."/app/bootstrap.php";
require ROOT."/app/extension.php";
extension_schema();
if (!str_ends_with(config()["db_name"],"_snb027qa")) throw new Exception("Unsafe database");
if (sql("SELECT COUNT(*) FROM resources")->fetchColumn()) throw new Exception("Fixture already seeded");
$ids=[]; $create=function(int $tenant,string $kind,array $data,int $actor) {sql("INSERT INTO resources(tenant_id,kind,data,created_by) VALUES(?,?,?,?)",[$tenant,$kind,json($data),$actor]);return (int)db()->lastInsertId();};
$ids["course_a"]=$create(1,"course",["name"=>"1 A","year"=>"2026","subject"=>"Matemáticas","level"=>"Nivel Secundario","teacher_id"=>2],3);
$ids["course_b"]=$create(2,"course",["name"=>"1 B","year"=>"2026","subject"=>"Física","level"=>"Nivel Secundario","teacher_id"=>5],5);
$ids["student_a"]=$create(1,"student",["name"=>"Estudiante QA A","document"=>"QA-001","active"=>true,"user_id"=>4,"level"=>"Nivel Secundario"],3);
$ids["student_b"]=$create(2,"student",["name"=>"Estudiante QA B","document"=>"QA-002","active"=>true,"level"=>"Nivel Secundario"],5);
$create(1,"enrollment",["course_id"=>$ids["course_a"],"student_id"=>$ids["student_a"],"year"=>"2026","status"=>"Inscripto"],3);
$create(2,"enrollment",["course_id"=>$ids["course_b"],"student_id"=>$ids["student_b"],"year"=>"2026","status"=>"Inscripto"],5);
foreach(["1° Trimestre","2° Trimestre","Recuperación 1° Trimestre","Recuperación 2° Trimestre","Recuperación Diciembre","Recuperación Febrero"] as $p)sql("INSERT INTO snb_grade_windows(tenant_id,course_id,school_year,period,opens_at,closes_at,enabled,created_by) VALUES(1,?,'2026',?,?,?,1,3)",[$ids["course_a"],$p,time()-86400,time()+86400]);
sql("INSERT INTO snb_grade_windows(tenant_id,course_id,school_year,period,opens_at,closes_at,enabled,created_by) VALUES(1,?,'2026','3° Trimestre',?,?,1,3)",[$ids["course_a"],time()-86400,time()-60]);
file_put_contents(ROOT."/storage/qa-ids.json",json($ids));
echo "Synthetic academic courses, students, enrollments and open/closed windows.\n";
