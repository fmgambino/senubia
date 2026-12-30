<?php
if($action==='education_levels'){
 tid();user();
 if($method==='GET')reply(academic_levels());
 permit(['admin','secretary']);writable(true);$v=trim((string)(input()['level']??''));
 if(!$v||strlen($v)>100)fail('Indicá un nivel válido.');
 $levels=academic_levels();
 if(!in_array($v,$levels,true)){$levels[]=$v;put_setting('education-levels:'.tid(),['levels'=>$levels]);audit('education_level.created');}
 reply($levels);
}
if($action==='grade_roster'&&$method==='GET'){
 permit(['admin','secretary','teacher']);reply(academic_roster((int)($_GET['course_id']??0)));
}
if($action==='grades_batch'&&$method==='POST'){
 require_once ROOT.'/app/grade_service027.php';
 writable(true);permit(['admin','secretary','teacher']);$b=input();$course=(int)($b['course_id']??0);
 $roster=array_column(academic_roster($course),null,'id');
 $items=$b['items']??[];if(!is_array($items)||!count($items)||count($items)>1000)fail('Cargá entre 1 y 1000 registros.');
 $preview=!empty($b['preview']);$existing=[];$expected=[];$seen=[];$counts=['created'=>0,'updated'=>0,'deleted'=>0,'unchanged'=>0];
 if(!$preview){grade_mail_schema029();db()->beginTransaction();}
 try{
  if(!$preview){sql('SELECT id FROM tenants WHERE id=? FOR UPDATE',[tid()]);$roster=array_column(academic_roster($course),null,'id');}
  $records=snb027_course_grades($course);
  foreach($items as $i=>$item){
   if(!is_array($item))throw new InvalidArgumentException('Fila inválida.');
   $sid=(int)($item['student_id']??0);if(!isset($roster[$sid]))throw new InvalidArgumentException('Alumno no matriculado: fila '.($i+1));
   if(isset($seen[$sid]))throw new InvalidArgumentException('Alumno duplicado en la carga.');$seen[$sid]=true;
   if(!array_key_exists('grade',$item))throw new InvalidArgumentException('Falta la celda de calificación.');
   $body=['period'=>$b['period']??'','concept'=>$b['concept']??'','category'=>$b['category']??'','grade'=>$item['grade'],'published'=>!empty($b['published']),'notes'=>$item['notes']??''];
   $rs=$records[$sid]??[];
   $expectedRow=$b['expected'][$sid]??null;
   $op=snb027_grade_operation($course,$sid,$body,$rs,false,$preview,is_array($expectedRow)?$expectedRow:null);
   $old=$op['old'];$expected[$sid]=['id'=>(int)($old['id']??0),'rev'=>(int)($old['rev']??0)];
   if($old)$existing[]=$sid;
   $counts[$op['result']]++;
   if(!$preview){
    if($old&&empty($b['replace']))throw new DomainException('Confirmá expresamente la actualización o eliminación de notas existentes.');
    snb027_write_grade($course,$sid,$op,$rs);
   }
  }
  if(!$preview){audit('grades.batch',$counts+['course_id'=>$course]);db()->commit();}
 }catch(Throwable $e){snb027_grade_failure($e);}
 reply($counts+['existing'=>$existing,'preview'=>$preview,'expected'=>$expected]);
}
if($action==='grade_sheet_parse'&&$method==='POST'){
 writable(true);permit(['admin','secretary','teacher']);if(!module_permission('grade','write'))fail('Sin permiso.',403);
 $f=$_FILES['sheet']??null;if(!$f||$f['error']!==UPLOAD_ERR_OK||$f['size']>5*1024*1024||!is_uploaded_file($f['tmp_name']))fail('Seleccioná un archivo CSV o XLSX de hasta 5 MB.');
 $ext=strtolower(pathinfo($f['name'],PATHINFO_EXTENSION));$out=[];
 if($ext==='csv'||$ext==='txt'){
  $h=fopen($f['tmp_name'],'r');$first=fgets($h);if($first===false)fail('Archivo vacío.');$delim=substr_count($first,';')>=substr_count($first,',')?';':',';if(substr_count($first,"\t")>max(substr_count($first,';'),substr_count($first,',')))$delim="\t";rewind($h);
  while(($row=fgetcsv($h,0,$delim,'"',''))!==false&&count($out)<1001){$out[]=array_map(fn($s)=>substr(trim((string)$s),0,500),array_slice($row,0,60));}fclose($h);
 }elseif($ext==='xlsx'){
  if(!class_exists('ZipArchive')||!function_exists('simplexml_load_string'))fail('El servidor requiere ZIP y SimpleXML para XLSX.');
  $z=new ZipArchive();if($z->open($f['tmp_name'])!==true)fail('XLSX inválido.');$ss=[];$xml=function($name)use($z){$stat=$z->statName($name);if(!$stat)return null;if($stat['size']>15*1024*1024)fail('Hoja demasiado grande.');$raw=$z->getFromName($name);if(stripos($raw,'<!DOCTYPE')!==false)fail('XML no permitido.');return simplexml_load_string($raw,'SimpleXMLElement',LIBXML_NONET);};
  $strings=$xml('xl/sharedStrings.xml');if($strings)foreach($strings->si as $si){$v='';if(isset($si->t))$v=(string)$si->t;foreach($si->r as $r)$v.=(string)$r->t;$ss[]=$v;}
  $sh=$xml('xl/worksheets/sheet1.xml');if(!$sh)fail('No se encontró la primera hoja del Excel.');
  foreach($sh->sheetData->row as $row){if(count($out)>=1001)break;$cells=[];foreach($row->c as $c){preg_match('/^([A-Z]+)/',(string)$c['r'],$m);$idx=0;foreach(str_split($m[1]??'A') as $a)$idx=$idx*26+ord($a)-64;$idx--;if($idx<0||$idx>=60)continue;$v=(string)$c->v;$typ=(string)$c['t'];if($typ==='s')$v=$ss[(int)$v]??'';elseif($typ==='inlineStr')$v=(string)$c->is->t;$cells[$idx]=substr(trim($v),0,500);}if($cells){$a=array_fill(0,max(array_keys($cells))+1,'');foreach($cells as $i=>$v)$a[$i]=$v;$out[]=$a;}}
  $z->close();
 }else fail('Formato admitido: CSV o XLSX.');
 if(!count($out))fail('Archivo vacío.');reply(['rows'=>$out,'truncated'=>count($out)>=1001]);
}
if($action==='grade_windows'){
 if($method==='GET'){if(!module_permission('grade','read'))fail('Sin permiso para consultar calificaciones.',403);reply(['windows'=>grade_windows_list(),'periods'=>grade_periods(),'server_now'=>time(),'manager'=>grade_manager()]);}
 if($method==='POST')reply(['id'=>grade_window_save(input())]);
}
