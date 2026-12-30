<?php
function academic_levels(): array {
 $base=['Nivel Inicial','Nivel Primario','Nivel Secundario','Nivel Terciario','Nivel Superior'];
 $custom=setting('education-levels:'.tid())['levels']??[];
 return array_values(array_unique(array_merge($base,is_array($custom)?$custom:[])));
}
function academic_account(int $id,string $role): array {
 $r=sql('SELECT u.id,u.name,m.roles FROM users u JOIN memberships m ON u.id=m.user_id WHERE m.tenant_id=? AND u.id=?',[tid(),$id])->fetch();
 if(!$r||!in_array($role,json_decode($r['roles'],true)??[],true))fail('Seleccioná una cuenta con el rol correspondiente.',422);
 return $r;
}
function academic_student_name(array $d): array {
 if(empty($d['name'])&&!empty($d['user_id'])){
  $n=sql('SELECT u.name FROM users u JOIN memberships m ON m.user_id=u.id WHERE m.tenant_id=? AND u.id=?',[tid(),(int)$d['user_id']])->fetchColumn();
  if($n!==false)$d['name']=$n;
 }
 return $d;
}
function academic_validate_student(array $d): array {
 if(!empty($d['level'])&&!in_array($d['level'],academic_levels(),true))fail('Nivel educativo inválido.');
 if(!empty($d['user_id']))academic_account((int)$d['user_id'],'student');
 foreach(['guardian_id'=>'guardian_relationship','secondary_guardian_id'=>'secondary_guardian_relationship'] as $f=>$rel){
  if(!empty($d[$f]))academic_account((int)$d[$f],'guardian');
  else $d[$rel]='';
  if(strlen($d[$rel]??'')>100)fail('Parentesco demasiado largo.');
 }
 if(!empty($d['guardian_id'])&&(int)$d['guardian_id']===(int)($d['secondary_guardian_id']??0))fail('Los dos responsables deben ser cuentas diferentes.');
 return $d;
}
function academic_unique_student(array $d,int $id): void {
 if(!empty($d['user_id'])&&sql("SELECT id FROM resources WHERE tenant_id=? AND kind='student' AND JSON_UNQUOTE(JSON_EXTRACT(data,'$.user_id'))=? AND id<>?",[tid(),$d['user_id'],$id])->fetch())throw new RuntimeException('Esta cuenta ya está vinculada a otro legajo académico.');
}
function academic_unique_grade(array $d,int $id): void {
 if(sql("SELECT id FROM resources WHERE tenant_id=? AND kind='grade' AND JSON_UNQUOTE(JSON_EXTRACT(data,'$.course_id'))=? AND JSON_UNQUOTE(JSON_EXTRACT(data,'$.student_id'))=? AND JSON_UNQUOTE(JSON_EXTRACT(data,'$.period'))=? AND JSON_UNQUOTE(JSON_EXTRACT(data,'$.concept'))=? AND id<>?",[tid(),$d['course_id'],$d['student_id'],$d['period'],$d['concept'],$id])->fetch())throw new RuntimeException('Ya existe una calificación para este alumno, materia, período y evaluación. Editá el registro existente.');
}
function academic_fold(string $s): string {
 $s=trim($s);$s=strtr($s,['á'=>'a','é'=>'e','í'=>'i','ó'=>'o','ú'=>'u','Á'=>'a','É'=>'e','Í'=>'i','Ó'=>'o','Ú'=>'u','Ñ'=>'n','ñ'=>'n']);
 return strtolower(preg_replace('/[^a-zA-Z0-9]+/',' ',$s));
}
function academic_roster(int $course): array {
 $c=resource($course,'course');
 if(!has(['admin','secretary'])&&(!has(['teacher'])||(int)($c['data']['teacher_id']??0)!==(int)user()['id']))fail('Materia fuera de tu asignación.',403);
 if(!module_permission('grade','read')||!module_permission('grade','write'))fail('Sin permiso de acceso y carga de calificaciones.',403);
 $out=[];
 foreach(sql("SELECT data FROM resources WHERE tenant_id=? AND kind='enrollment' AND JSON_UNQUOTE(JSON_EXTRACT(data,'$.course_id'))=? AND JSON_UNQUOTE(JSON_EXTRACT(data,'$.status'))<>'Retirado'",[tid(),$course])->fetchAll() as $e){
  $d=json_decode($e['data'],true);$r=resource((int)$d['student_id'],'student');$s=academic_student_name($r['data']);
  $out[(int)$r['id']]=['id'=>(int)$r['id'],'name'=>$s['name'],'document'=>$s['document']];
 }
 return array_values($out);
}
