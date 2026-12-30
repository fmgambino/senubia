<?php
// Pure provider-fixture tests. No HTTP calls and no real or test charge initiated.
require __DIR__.'/../app/mp_orders.php';
require __DIR__.'/../app/mp_subscriptions.php';
date_default_timezone_set('America/Argentina/Tucuman');
$n=0;
function t(bool $ok,string $label): void {global $n;$n++;if(!$ok){fwrite(STDERR,"FAIL: $label\n");exit(1);}echo "PASS: $label\n";}
function rejects(callable $fn,string $label): void {try{$fn();t(false,$label);}catch(RuntimeException){t(true,$label);}}
$c=['id'=>41,'tenant_id'=>1,'months'=>1,'amount'=>'1234.56','currency'=>'ARS','environment'=>'production','remote_id'=>'abc-ABC-123','external_reference'=>'SENUBIA-test-reference'];
foreach([1,3,6,12] as $m){
    $contract=$c;$contract['months']=$m;
    $payload=mp_recurring_payload($contract,'payer@example.test','https://example.test/index.php?payment=10');
    t($payload['auto_recurring']['frequency']===$m&&$payload['auto_recurring']['frequency_type']==='months',"payload ciclo $m meses");
    t($payload['status']==='pending'&&!isset($payload['card_token_id'],$payload['preapproval_plan_id'],$payload['account_money']),"sin autorización de vendedor ni tarjeta ciclo $m");
    t($payload['auto_recurring']['transaction_amount']===1234.56,"monto exacto ciclo $m");
}
rejects(fn()=>mp_recurring_payload(array_replace($c,['months'=>2]),'payer@example.test','https://example.test'),"rechaza ciclo inválido");
rejects(fn()=>mp_recurring_payload(array_replace($c,['currency'=>'USD']),'payer@example.test','https://example.test'),"rechaza moneda no admitida por MP Argentina");
rejects(fn()=>mp_recurring_payload($c,'payer@example.test','http://example.test'),"rechaza retorno no HTTPS");
rejects(fn()=>mp_recurring_payload(array_replace($c,['amount'=>'0']),'payer@example.test','https://example.test'),"rechaza monto cero");
$payload=mp_recurring_payload(array_replace($c,['start_on'=>'2027-02-01']),'payer@example.test','https://example.test');
t($payload['auto_recurring']['start_date']==='2027-02-01T03:00:00.000Z',"renovación programada luego de período ya pagado");
$remote=['id'=>$c['remote_id'],'external_reference'=>$c['external_reference'],'status'=>'pending','auto_recurring'=>['frequency'=>1,'frequency_type'=>'months','transaction_amount'=>1234.56,'currency_id'=>'ARS']];
t(mp_contract_matches($c,$remote),"contrato pendiente coincide");
$remote['status']='authorized';
t(mp_contract_matches($c,$remote),"contrato autorizado coincide sin acreditar pago por sí mismo");
foreach(['paused','cancelled'] as $s){$remote['status']=$s;t(mp_contract_matches($c,$remote),"estado remoto $s reconocido");}
t(!mp_contract_matches($c,array_replace($remote,['external_reference'=>'alien'])),"referencia ajena rechazada");
t(!mp_contract_matches($c,array_replace($remote,['id'=>'other'])),"otro contrato rechazado");
$r=$remote;$r['auto_recurring']['frequency']=3;t(!mp_contract_matches($c,$r),"ciclo remoto diferente rechazado");
$r=$remote;$r['auto_recurring']['transaction_amount']=1234.57;t(!mp_contract_matches($c,$r),"monto remoto alterado rechazado");
$r=$remote;$r['auto_recurring']['currency_id']='USD';t(!mp_contract_matches($c,$r),"moneda remota alterada rechazada");
$inv=['id'=>'987','preapproval_id'=>$c['remote_id'],'currency_id'=>'ARS','external_reference'=>$c['external_reference'],'transaction_amount'=>'1234.56','status'=>'processed','payment'=>['id'=>1001]];
$pay=['id'=>1001,'currency_id'=>'ARS','transaction_amount'=>1234.56,'external_reference'=>$c['external_reference'],'status'=>'approved','live_mode'=>true];
t(mp_invoice_matches($c,$inv),"factura enlazada al contrato");
t(mp_payment_matches($c,$inv,$pay),"pago aprobado del proveedor simulado coincide");
$reject=array_replace($pay,['status'=>'rejected']);
t(mp_payment_matches($c,$inv,$reject)&&$reject['status']!=='approved',"pago rechazado simulado es válido como evento pero no acredita");
t(!mp_payment_matches($c,$inv,array_replace($pay,['id'=>1002])),"pago ajeno rechazado");
t(!mp_payment_matches($c,$inv,array_replace($pay,['transaction_amount'=>1230.00])),"importe incorrecto no acredita");
t(!mp_payment_matches($c,$inv,array_replace($pay,['live_mode'=>false])),"pago prueba no acredita producción");
t(mp_payment_matches(array_replace($c,['environment'=>'test']),$inv,array_replace($pay,['live_mode'=>false])),"entorno de prueba independiente");
t(!mp_invoice_matches($c,array_replace($inv,['preapproval_id'=>'other'])),"factura de otra suscripción rechazada");
t(!mp_invoice_matches($c,array_replace($inv,['external_reference'=>'other'])),"factura referencia alterada rechazada");
t(mp_discounted_amount(['price'=>'100.01','discount'=>'12.50'])==='87.51',"descuento redondeado a centavos");
t(mp_discounted_amount(['price'=>'100.01','discount'=>'0'])==='100.01',"no alterar precio existente");
t(mp_decimal_cents(1234.56)===123456&&mp_decimal_cents('1234.56')===123456,"decimales del JSON y BD");
t(mp_decimal_cents(1.001)===null&&mp_decimal_cents('-1')===null,"rechaza importes de precisión excesiva o negativos");
foreach([1=>'2027-01-31',3=>'2027-03-31',6=>'2027-06-30',12=>'2027-12-31'] as $m=>$d)t(mp_coverage_end('2027-01-01',$m)===$d,"cobertura $m meses");
t(mp_coverage_end('2027-01-31',1)==='2027-02-27',"renovación fin de mes sin desborde");
t(mp_checkout_url_valid('https://www.mercadopago.com.ar/subscriptions/checkout?id=safe'),"checkout HTTPS MP");
t(!mp_checkout_url_valid('https://www.mercadopago.com.ar.evil.test/x')&&!mp_checkout_url_valid('http://www.mercadopago.com.ar/x'),"rechaza redirecciones ajenas");
$now=1760000000;$id='abc-ABC-123';$req='r-123';$secret='fixture-only';
$h=hash_hmac('sha256','id:'.strtolower($id).';request-id:'.$req.';ts:'.$now.';',$secret);
$sig='ts='.$now.',v1='.$h;
t(mp_sub_signature_valid($id,$sig,$req,$secret,$now),"webhook firma válida");
t(mp_sub_signature_valid($id,$sig,$req,$secret,$now),"repetición misma firma válida: deduplicación independiente por event_key/invoice UNIQUE");
t(!mp_sub_signature_valid($id,$sig,$req,'bad',$now),"webhook secreto incorrecto");
t(!mp_sub_signature_valid('otro',$sig,$req,$secret,$now),"ID alterado");
t(!mp_sub_signature_valid($id,$sig,'other',$secret,$now),"request ID alterado");
t(!mp_sub_signature_valid($id,$sig,$req,$secret,$now+601),"replay antiguo bloqueado");
t(!mp_sub_signature_valid($id,$sig.',ts='.$now,$req,$secret,$now),"cabecera duplicada inválida");
t(!mp_sub_signature_valid($id,'ts='.$now.',v1=invalid',$req,$secret,$now),"firma malformada inválida");
$ts=(string)($now*1000);$hash=hash_hmac('sha256','id:'.strtolower($id).';request-id:'.$req.';ts:'.$ts.';',$secret);
t(mp_sub_signature_valid($id,'ts='.$ts.',v1='.$hash,$req,$secret,$now),"timestamp webhook milisegundos");
echo "OK: $n aserciones unitarias con datos sintéticos; 0 solicitudes HTTP y 0 cobros.\n";
