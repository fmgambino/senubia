<?php
// Simulate actual PHP entrypoint request in a disposable CLI fixture, without exposing a public endpoint.
declare(strict_types=1);
if($argc<9)die("Usage: root endpoint method action uid tenant header csrf [JSON] [query]\n");
[$script,$root,$endpoint,$method,$action,$uid,$tenant,$header,$csrf]=$argv;
$root=realpath($root);
if(!$root||!is_file($root.'/.security-test-only')||!str_contains(basename($root),'snb27-security-')||!in_array($endpoint,['api.php','file.php'],true))die("Invalid fixture\n");
ini_set("session.save_path",$root.'/storage/sessions');
session_name('SENUBIASESSID');session_start();
$_SESSION=['uid'=>(int)$uid,'last_seen'=>time(),'auth_epoch'=>'OLD','tenant_id'=>(int)$tenant,'session_seconds'=>7200];
if($csrf!=='no-session')$_SESSION['csrf']=str_repeat('a',64);
session_write_close();
$_SERVER['REQUEST_METHOD']=$method;$_SERVER['HTTP_HOST']='qa.invalid';
if($header!=='absent')$_SERVER['HTTP_X_TENANT_ID']=$header;
if($csrf==='valid')$_SERVER['HTTP_X_CSRF_TOKEN']=str_repeat('a',64);
if($csrf==='wrong')$_SERVER['HTTP_X_CSRF_TOKEN']=str_repeat('b',64);
$_GET=['action'=>$action];parse_str($argv[10]??'', $q);$_GET=array_merge($_GET,$q);
$GLOBALS['fixture_input']=json_decode($argv[9]??'{}',true);
register_shutdown_function(static function():void {fwrite(STDERR," STATUS ".(http_response_code()?:200).PHP_EOL);});
require $root.'/public_html/'.$endpoint;
