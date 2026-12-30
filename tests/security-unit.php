<?php
// No database, no live users, no session state outside a disposable local directory.
declare(strict_types=1);
$sessionDir=sys_get_temp_dir().'/snb27-security-unit-'.bin2hex(random_bytes(6));
if(!is_dir($sessionDir))mkdir($sessionDir,0700);
ini_set('session.save_path',$sessionDir);
require __DIR__.'/../app/bootstrap.php';
$GLOBALS['migration_validation']=true;
$count=0;
function expect(bool $value,string $label): void {global $count;if(!$value)throw new RuntimeException("FAIL ".$label);$count++;echo "PASS ".$label.PHP_EOL;}
function denied(callable $fn,int $status): bool {try{$fn();return false;}catch(RuntimeException $e){return $e->getCode()===$status;}}
$_SESSION=[];unset($_SERVER['HTTP_X_CSRF_TOKEN']);expect(denied(fn()=>csrf(),403),'CSRF absent on both sides rejects');
$_SESSION['csrf']=str_repeat('a',64);expect(denied(fn()=>csrf(),403),'CSRF expected only rejects');
$_SERVER['HTTP_X_CSRF_TOKEN']=str_repeat('b',64);expect(denied(fn()=>csrf(),403),'CSRF wrong token rejects');
$_SERVER['HTTP_X_CSRF_TOKEN']=$_SESSION['csrf'];csrf();expect(true,'CSRF valid token accepts');
$_SESSION['csrf']='';$_SERVER['HTTP_X_CSRF_TOKEN']='';expect(denied(fn()=>csrf(),403),'CSRF empty token rejects');
$_SESSION['tenant_id']=17;$_SERVER['HTTP_X_TENANT_ID']='17';assert_tenant_request();expect(true,'matching tenant header accepts');
$_SERVER['HTTP_X_TENANT_ID']='0';expect(denied(fn()=>assert_tenant_request(),409),'stale platform tab rejects');
$_SERVER['HTTP_X_TENANT_ID']='18';expect(denied(fn()=>assert_tenant_request(),409),'stale institution tab rejects');
$_SERVER['HTTP_X_TENANT_ID']='17abc';expect(denied(fn()=>assert_tenant_request(),409),'malformed tenant header rejects');
$_SERVER['HTTP_X_TENANT_ID']=[];expect(denied(fn()=>assert_tenant_request(),409),'non-string tenant header rejects');
unset($_SESSION['tenant_id']);$_SERVER['HTTP_X_TENANT_ID']='0';assert_tenant_request();expect(true,'platform context accepts exact zero');
expect(!valid_new_password(str_repeat('x',11)),'11 byte password rejects');
expect(valid_new_password(str_repeat('x',12)),'12 byte password accepts');
expect(valid_new_password(str_repeat('x',72)),'72 byte password accepts');
expect(!valid_new_password(str_repeat('x',73)),'73 byte password rejects');
expect(!valid_new_password(str_repeat('x',12)."\0"),'NUL password rejects');
expect(!valid_new_password([]),'non-string password rejects');
session_destroy();rmdir($sessionDir);echo "TOTAL $count assertions".PHP_EOL;
