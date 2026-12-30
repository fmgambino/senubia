<?php
if($action==='grade_matrix028'){
 require_once ROOT.'/app/grade_service027.php';
 permit(['admin','secretary','teacher']);
 if(!in_array($method,['GET','POST'],true))fail('Método no permitido.',405);
 $body=$method==='POST'?input():$_GET;$course=(int)($body['course_id']??0);
 if($method==='POST'){
   // Older clients omit published; official matrix entries are published by default.
   $body['published']=$body['published']??true;
   snb027_grade_transaction($course,(int)($body['student_id']??0),$body);
 }
 reply(snb027_matrix($course));
}
