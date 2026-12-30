<?php
declare(strict_types=1);

require_once __DIR__.'/grade_engine028.php';
require_once __DIR__.'/grade_notify029.php';

/** All grade reads are scoped by authenticated institution AND course; caller checks roster. */
function snb027_course_grades(int $course, ?int $sid=null): array {
    $out = []; $params=[tid(),$course];
    $query="SELECT id,rev,data FROM resources WHERE tenant_id=? AND kind='grade' AND JSON_UNQUOTE(JSON_EXTRACT(data,'$.course_id'))=?";
    if($sid!==null){$query.=" AND JSON_UNQUOTE(JSON_EXTRACT(data,'$.student_id'))=?";$params[]=$sid;}
    foreach (sql($query." ORDER BY id",$params)->fetchAll() as $row) {
        $d = json_decode($row['data'], true);
        if (!is_array($d) || empty($d['student_id'])) continue;
        $d = snb027_canonical_record($d);
        $d['id'] = (int) $row['id'];
        $d['rev'] = (int) $row['rev'];
        $out[(int)$d['student_id']][] = $d;
    }
    return $out;
}
function snb027_matrix(int $course, ?array $roster = null): array {
    $roster ??= academic_roster($course);
    $records = snb027_course_grades($course); $result = [];
    foreach ($roster as $s) {
        $id = (int) $s['id'];
        $r = $records[$id] ?? [];
        $cells = snb028_row($r);
        $eligible = [];
        foreach (grade_periods() as $period) $eligible[$period] = snb027_recovery_allowed($cells,$period);
        $result[] = $s + ['records'=>array_map('snb027_display_record',$r),'cells'=>snb027_display_cells($cells),'eligible'=>$eligible];
    }
    return $result;
}
function snb027_same_activity(array $a, array $b): bool {
    $a=snb027_canonical_record($a);$b=snb027_canonical_record($b);
    return ($a['period']??'')===($b['period']??'') && $a['category']===$b['category'] && ($a['concept']??'')===($b['concept']??'');
}
function snb027_audit_change(string $event, int $id, ?array $before, ?array $after): void {
    $r=$after??$before??[];
    $safe=function(?array $v){if($v===null)return null;$display=snb027_display_record($v);$display['grade']=$v['grade']??null;return array_intersect_key($display,array_flip(['period','category','concept','grade','published','rev']));};
    audit($event,['resource_id'=>$id,'course_id'=>(int)($r['course_id']??0),'student_id'=>(int)($r['student_id']??0),'before'=>$safe($before),'after'=>$safe($after)]);
}

/** Calculate and validate an operation against a locked course's grade records. */
function snb027_grade_operation(int $course,int $sid,array $body,array $records,bool $strictId,bool $preview=false,?array $expected=null): array {
    $value=snb027_grade_value($body['grade']??null);$clear=$value===null;
    $cat=snb027_category($body['category']??null);
    $period=(string)($body['period']??'');$concept=trim((string)($body['concept']??''));
    if(!in_array($cat,['Actitudes','Responsabilidades','Trabajos Prácticos','Oficial','Evaluativo','Carpeta'],true))throw new InvalidArgumentException('Categoría inválida.');
    if($concept===''||strlen($concept)>200)throw new InvalidArgumentException('Indicá una actividad válida.');
    if($cat==='Oficial'&&in_array($period,['Recuperación Diciembre','Recuperación Febrero'],true)&&!in_array($concept,['Oral','Escrita'],true))throw new InvalidArgumentException('Seleccioná nota oral o escrita.');
    $d=validate('grade',['course_id'=>$course,'student_id'=>$sid,'period'=>$period,'category'=>$cat,'concept'=>$concept,'grade'=>$clear?1:$value,'published'=>$cat==='Oficial'&&!empty($body['published']),'notes'=>$body['notes']??'']);
    $match=[];$byId=null;$id=(int)($body['id']??0);
    foreach($records as $r){
        if((int)$r['id']===$id)$byId=$r;
        if(snb027_same_activity($r,$d))$match[]=$r;
    }
    if($id>0){
        if(!$byId)throw new DomainException('La calificación no existe en esta materia y alumno.');
        $old=$byId;
        // Clearing a record removes exactly the selected ID, not a renamed or different record.
        if($clear){
            $d=validate('grade',['course_id'=>$course,'student_id'=>$sid,'period'=>$old['period'],'category'=>$old['category'],'concept'=>$old['concept'],'grade'=>1,'published'=>!empty($old['published']),'notes'=>$old['notes']??'']);
        }
        foreach($match as $m)if(!$clear&&(int)$m['id']!==$id)throw new DomainException('Ya existe una actividad con ese nombre, categoría y trimestre.');
    }else{
        if(count($match)>1)throw new DomainException('Hay notas duplicadas; editá o eliminá por ID antes de reemplazar.');
        $old=$match[0]??null;
        // Interactive create cannot replace an existing activity by accident.
        if($strictId&&$old&&$cat!=='Oficial')throw new DomainException('La actividad ya existe. Abrila para editar por ID.');
    }
    if($strictId && (int)($body['rev']??0)!==(int)($old['rev']??0))throw new DomainException('La nota cambió. Recargá la planilla.');
    if(!$strictId&&!$preview){
        if($expected===null||!array_key_exists('id',$expected)||!array_key_exists('rev',$expected)||(int)$expected['id']!==(int)($old['id']??0)||(int)$expected['rev']!==(int)($old['rev']??0)){
            throw new DomainException('La planilla cambió. Volvé a validar la carga antes de guardar.');
        }
    }
    // Re-check the actual stored row's scope/permissions. Source/destination windows checked in grade_assert_write.
    allowed_write('grade',$d,$old?['data'=>$old,'id'=>$old['id'],'kind'=>'grade','rev'=>$old['rev']]:null);
    if(!$clear&&$cat==='Oficial'&&!snb027_recovery_allowed(snb028_row($records),$d['period']))throw new DomainException('El período no requiere recuperación o faltan calificaciones obligatorias.');
    if(!$clear && $old && !array_key_exists('notes',$body))$d['notes']=$old['notes']??'';
    return ['old'=>$old,'data'=>$d,'clear'=>$clear,'result'=>$clear?($old?'deleted':'unchanged'):($old?'updated':'created')];
}
/** A guardian notification may include only a published official result. */
function snb027_notification_cells(array $records): array {
    return snb028_row(array_values(array_filter($records,fn($r)=>snb027_category($r['category']??null)!=='Oficial'||!empty($r['published']))));
}
/** Must run inside a transaction holding SELECT tenant FOR UPDATE. */
function snb027_write_grade(int $course,int $sid,array $op,array $records): array {
    $old=$op['old'];$d=$op['data'];$clear=$op['clear'];$id=(int)($old['id']??0);
    if($clear&&!$old)return ['id'=>0,'result'=>'unchanged'];
    $before=snb027_notification_cells($records);
    if($clear){
        if(sql("DELETE FROM resources WHERE tenant_id=? AND id=? AND kind='grade' AND rev=?",[tid(),$id,$old['rev']])->rowCount()!==1)throw new DomainException('Conflicto de edición; recargá.');
        snb027_audit_change('grade.cleared',$id,$old,null);
    }elseif($old){
        if(sql("UPDATE resources SET data=?,rev=rev+1 WHERE tenant_id=? AND id=? AND kind='grade' AND rev=?",[json($d),tid(),$id,$old['rev']])->rowCount()!==1)throw new DomainException('Conflicto de edición; recargá.');
        snb027_audit_change('grade.updated',$id,$old,$d+['rev'=>$old['rev']+1]);
    }else{
        sql("INSERT INTO resources(tenant_id,kind,data,created_by) VALUES(?,'grade',?,?)",[tid(),json($d),user()['id']]);
        $id=(int)db()->lastInsertId();
        snb027_audit_change('grade.created',$id,null,$d+['rev'=>1]);
    }
    // Invalidate an old recovery when the initial average now approves its trimester.
    // Any moved activity affects both the source and destination trimester.
    $current=snb027_course_grades($course,$sid)[$sid]??[];
    $after=snb028_row($current);
    $periods=array_unique([$d['period'],$old['period']??'']);
    foreach($periods as $period){
        if(!preg_match('/^([123])° Trimestre$/u',$period,$m))continue;
        $base=snb028_avg(array_slice($after,((int)$m[1]-1)*6,4));
        if($base===null||$base<6)continue;
        foreach($current as $r){
            if($r['category']!=='Oficial'||$r['period']!=='Recuperación '.$period)continue;
            if(sql("DELETE FROM resources WHERE tenant_id=? AND id=? AND kind='grade' AND rev=?",[tid(),$r['id'],$r['rev']])->rowCount()!==1)throw new DomainException('Conflicto al anular recuperación; recargá.');
            snb027_audit_change('grade.recovery.cancelled',$r['id'],$r,null);
        }
    }
    $afterRecords=snb027_course_grades($course,$sid)[$sid]??[];
    grade_notify029($sid,$course,$before,snb027_notification_cells($afterRecords));
    return ['id'=>$id,'result'=>$op['result']];
}
function snb027_grade_failure(Throwable $e): never {
    if(db()->inTransaction())db()->rollBack();
    if($e instanceof InvalidArgumentException)fail($e->getMessage(),422);
    if($e instanceof DomainException)fail($e->getMessage(),409);
    error_log('SENUBIA grade operation failed: '.get_class($e));
    fail('No se pudo guardar la calificación. No se aplicaron cambios.',500);
}
function snb027_grade_transaction(int $course,int $sid,array $body): array {
    writable(true);permit(['admin','secretary','teacher']);
    // Verify course, institution, roster and module permission before database mutation.
    $roster=array_column(academic_roster($course),null,'id');
    if(!isset($roster[$sid]))fail('Alumno no matriculado.',403);
    grade_mail_schema029();
    db()->beginTransaction();
    try{
        sql('SELECT id FROM tenants WHERE id=? FOR UPDATE',[tid()]);
        $lockedRoster=array_column(academic_roster($course),null,'id');
        if(!isset($lockedRoster[$sid]))throw new DomainException('Alumno no matriculado.');
        $records=snb027_course_grades($course,$sid)[$sid]??[];
        $op=snb027_grade_operation($course,$sid,$body,$records,true);
        $result=snb027_write_grade($course,$sid,$op,$records);
        db()->commit();
        return $result;
    }catch(Throwable $e){snb027_grade_failure($e);}
}
