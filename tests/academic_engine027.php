<?php
declare(strict_types=1);
require_once __DIR__.'/../app/grade_engine028.php';
$count=0;
function expect($actual,$expected,string $message): void {
    global $count;$count++;
    $ok=is_numeric($actual)&&is_numeric($expected)?abs((float)$actual-(float)$expected)<1e-9:$actual===$expected;
    if(!$ok){fwrite(STDERR,"FAIL $message — expected ".var_export($expected,true).", got ".var_export($actual,true)."\n");exit(1);}
}
function records($a,$b,$c,$e,$r=null,int $term=1): array {
    $p=$term.'° Trimestre';$out=[];
    foreach(['Aptitudes'=>$a,'Responsabilidades'=>$b,'Trabajos Prácticos'=>$c] as $cat=>$grade){
        if($grade!==null)$out[]=['period'=>$p,'category'=>$cat,'concept'=>'Actividad '.$cat,'grade'=>$grade];
    }
    if($e!==null)$out[]=['period'=>$p,'category'=>'Oficial','concept'=>'Nota trimestral','grade'=>$e];
    if($r!==null)$out[]=['period'=>'Recuperación '.$p,'category'=>'Oficial','concept'=>'Nota de recuperación','grade'=>$r];
    return $out;
}
foreach([
 [5.6,2,7,5,null,4.9,true],
 [5.6,2,7,5,4,5,true],
 [5.6,2,7,5,8,8,true],
 [8,8,8,8,null,8,false],
 [6,6,6,6,null,6,false],
 [8,8,8,4,null,7,false],
 [null,7,7,7,null,null,false],
] as $i=>[$a,$b,$c,$e,$r,$expected,$eligible]){
    $row=snb028_row(records($a,$b,$c,$e,$r));
    expect($row[5],$expected,'required case '.($i+1));
    expect(snb027_recovery_allowed($row,'Recuperación 1° Trimestre'),$eligible,'eligibility '.($i+1));
}
$r=records(null,7,7,7);
foreach([7,8,10,0,'',null,'bad'] as $i=>$grade)$r[]=['period'=>'1° Trimestre','category'=>$i%2?'Actitudes':'Aptitudes','concept'=>'Aptitudes · A'.$i,'grade'=>$grade];
$row=snb028_row($r);expect($row[0],25/3,'historical zero and empty ignored, canonical aliases');expect(snb027_display_cells($row)[0],8.33,'display 8,33');
expect($row[5],(25/3+21)/4,'no premature rounding');
expect(snb027_display_grade(8.666666666),8.66,'not rounded upwards');
$border=snb028_row(records(5.99,6,6,6));expect($border[5],5.9975,'threshold precision');expect(snb027_display_cells($border)[5],5.99,'threshold not visually promoted');expect(snb027_recovery_allowed($border,'Recuperación 1° Trimestre'),true,'recovery when exact mean <6');
$passed=snb028_row(records(8,8,8,4,10));expect($passed[4],null,'no recovery when initial passes');expect($passed[5],7,'recovery ignored when initial passes');
$annual=snb028_row(array_merge(records(5,5,5,5),records(10,10,10,10,null,2),records(10,10,10,10,null,3)));expect($annual[24],null,'annual must pass all trimesters');expect(snb027_recovery_allowed($annual,'Recuperación Diciembre'),true,'annual recovery eligible even high average');
$three=snb028_row(array_merge(records(6,6,6,6),records(7,7,7,7,null,2),records(8,8,8,8,null,3)));expect($three[24],7,'all 3 pass');expect(snb027_recovery_allowed($three,'Recuperación Diciembre'),false,'no December');
$dec=array_merge(records(5,5,5,5),records(8,8,8,8,null,2),records(7,7,7,7,null,3),[['period'=>'Recuperación Diciembre','category'=>'Oficial','concept'=>'Oral','grade'=>6],['period'=>'Recuperación Diciembre','category'=>'Oficial','concept'=>'Escrita','grade'=>8]]);
$row=snb028_row($dec);expect($row[20],7,'December oral + written /2');expect($row[24],7,'December approved');
$dec[array_key_last($dec)]['grade']=4;
$row=snb028_row($dec);expect($row[20],5,'December failed');expect(snb027_recovery_allowed($row,'Recuperación Febrero'),true,'February eligible');
$dec[]=['period'=>'Recuperación Febrero','category'=>'Oficial','concept'=>'Oral','grade'=>7];$dec[]=['period'=>'Recuperación Febrero','category'=>'Oficial','concept'=>'Escrita','grade'=>9];
$row=snb028_row($dec);expect($row[23],8,'February oral and written');expect($row[24],6.5,'existing December/February annual rule retained');
foreach([null,'', '  ',0,'0,00','0.0'] as $v)expect(snb027_grade_value($v),null,'empty/zero clears');
foreach([1,'1','5,6','7.25',10,'10.0'] as $v)expect(snb027_grade_value($v),(float)str_replace(',','.',(string)$v),'valid range');
foreach([-1,0.99,10.01,'abc','NaN',INF,NAN,[],false,'1e1','5,5,1'] as $v){$rejected=false;try{snb027_grade_value($v);}catch(InvalidArgumentException $e){$rejected=true;}expect($rejected,true,'invalid rejected');}
expect(snb027_display_record(['category'=>'Actitudes','concept'=>'Actitudes · Trabajo','grade'=>9])['category'],'Aptitudes','display legacy category');
expect(snb027_display_record(['category'=>'Actitudes','concept'=>'Actitudes · Trabajo','grade'=>9])['concept'],'Aptitudes · Trabajo','display legacy prefix');
echo "PASS $count assertions: academic engine\n";
