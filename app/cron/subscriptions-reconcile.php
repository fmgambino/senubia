<?php
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require dirname(__DIR__).'/bootstrap.php';
require ROOT.'/app/extension.php';
extension_schema();
require ROOT.'/app/payments.php';
mp_subscription_schema();
echo json_encode(mp_subscription_maintenance()).PHP_EOL;
