<?php
require_once __DIR__.'/grade_engine028.php';
function grade_periods(): array {return ['1° Trimestre','2° Trimestre','3° Trimestre','Recuperación 1° Trimestre','Recuperación 2° Trimestre','Recuperación 3° Trimestre','Recuperación Diciembre','Recuperación Febrero','Recuperación Marzo'];}
function grade_category(array $d): string {return snb027_category($d['category']??null);}
function grade_normalize(array $d): array {
 $cat=grade_category($d);$d['category']=$cat;
 if($cat==='Oficial'){
  if(!in_array($d['period'],grade_periods(),true))fail('Seleccioná un trimestre o recuperación oficial.');
  if(!in_array($d['period'],['Recuperación Diciembre','Recuperación Febrero'],true)||!in_array($d['concept'],['Oral','Escrita'],true))$d['concept']=str_starts_with($d['period'],'Recuperación')?'Nota de recuperación':'Nota trimestral';
 }else{
  $d['published']=false;
  if(!in_array($d['period'],array_slice(grade_periods(),0,3),true))fail('Seleccioná un trimestre para el registro interno.');
  $name=snb027_activity_name($d['concept'],$cat);if($name===''||strlen($name)>150)fail('Indicá un nombre de actividad válido (hasta 150 caracteres).');$d['concept']=$cat.' · '.$name;
 }
 return $d;
}
function grade_manager(): bool {return has(['admin','director','secretary']);}
function grade_assert_window027(array $d): void {
 $c=resource((int)$d['course_id'],'course')['data'];$now=time();
 if(!sql('SELECT id FROM snb_grade_windows WHERE tenant_id=? AND school_year=? AND period=? AND (course_id IS NULL OR course_id=?) AND enabled=1 AND opens_at<=? AND closes_at>? LIMIT 1',[tid(),$c['year'],$d['period'],(int)$d['course_id'],$now,$now])->fetch())fail('La institución no tiene habilitada la carga de este período o ya venció.',403);
}
function grade_assert_write(array $d,?array $old=null): void {
 if($old){
  $prior=$old['data'];
  if(grade_category($prior)!==grade_category($d)||(int)$prior['course_id']!==(int)$d['course_id']||(int)$prior['student_id']!==(int)$d['student_id'])
   fail('No podés trasladar una nota a otra categoría, materia o alumno.',403);
  if($prior['period']!==$d['period']){
   if(grade_category($d)==='Oficial')fail('No podés trasladar una nota oficial a otro período.',403);
   grade_assert_window027($prior); // the source and destination must both be open
  }
 }
 grade_assert_window027($d);
}
function grade_windows_list(): array {
 permit(['admin','director','secretary','teacher']);
 $all=sql('SELECT * FROM snb_grade_windows WHERE tenant_id=? ORDER BY closes_at DESC,id DESC',[tid()])->fetchAll();
 if(grade_manager())return $all;
 $courses=sql("SELECT id,data FROM resources WHERE tenant_id=? AND kind='course' AND JSON_UNQUOTE(JSON_EXTRACT(data,'$.teacher_id'))=?",[tid(),user()['id']])->fetchAll();
 return array_values(array_filter($all,function($w)use($courses){foreach($courses as $c){$d=json_decode($c['data'],true);if($d['year']===$w['school_year']&&(!$w['course_id']||(int)$c['id']===(int)$w['course_id']))return true;}return false;}));
}
function grade_datetime(string $v): int {
 $dt=DateTimeImmutable::createFromFormat('!Y-m-d\TH:i',$v,new DateTimeZone('America/Argentina/Tucuman'));
 if(!$dt||$dt->format('Y-m-d\TH:i')!==$v)fail('Fecha y hora inválidas.');return $dt->getTimestamp();
}
function grade_window_save(array $b): int {
 permit(['admin','director','secretary']);writable(true);
 $year=trim((string)($b['school_year']??''));if(!preg_match('/^\d{4}$/',$year))fail('Ciclo lectivo inválido.');
 $period=(string)($b['period']??'');if(!in_array($period,grade_periods(),true))fail('Período inválido.');
 $course=(int)($b['course_id']??0);if($course&&resource($course,'course')['data']['year']!==$year)fail('La materia no corresponde al ciclo lectivo.');
 $start=grade_datetime((string)($b['opens_at']??''));$end=grade_datetime((string)($b['closes_at']??''));if($end<=$start)fail('El cierre debe ser posterior a la apertura.');
 $id=(int)($b['id']??0);$enabled=!empty($b['enabled'])?1:0;
 db()->beginTransaction();try{
 sql('SELECT id FROM tenants WHERE id=? FOR UPDATE',[tid()]);
 if($enabled&&sql('SELECT id FROM snb_grade_windows WHERE tenant_id=? AND school_year=? AND period=? AND enabled=1 AND id<>? AND (course_id IS NULL OR ?=0 OR course_id=?) AND opens_at<? AND closes_at>?',[tid(),$year,$period,$id,$course,$course,$end,$start])->fetch())throw new RuntimeException('Ya existe una ventana superpuesta para este período y materia.');
 if($id){$r=sql('SELECT id FROM snb_grade_windows WHERE tenant_id=? AND id=? AND revision=?',[tid(),$id,(int)($b['revision']??0)])->fetch();if(!$r)throw new RuntimeException('El período cambió. Recargá antes de guardar.');sql('UPDATE snb_grade_windows SET course_id=?,school_year=?,period=?,opens_at=?,closes_at=?,enabled=?,revision=revision+1 WHERE tenant_id=? AND id=?',[$course?:null,$year,$period,$start,$end,$enabled,tid(),$id]);}
 else{sql('INSERT INTO snb_grade_windows(tenant_id,course_id,school_year,period,opens_at,closes_at,enabled,created_by) VALUES(?,?,?,?,?,?,?,?)',[tid(),$course?:null,$year,$period,$start,$end,$enabled,user()['id']]);$id=(int)db()->lastInsertId();}
 audit('grade_window.saved',['id'=>$id,'period'=>$period,'enabled'=>$enabled]);db()->commit();return $id;
 }catch(Throwable $e){if(db()->inTransaction())db()->rollBack();fail($e->getMessage(),409);}
}
