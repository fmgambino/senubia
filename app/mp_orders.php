<?php
// Checkout Pro Orders (v0.2.25).
function mp_order_id_valid(string $id): bool {
    return preg_match('/^ORD[A-Z0-9]{10,90}$/D',$id)===1 && !str_starts_with($id,'ORDTST');
}
function mp_amount_cents(mixed $v): ?int {
    if(!is_string($v)&&!is_int($v))return null;
    if(!preg_match('/^([0-9]{1,10})(?:\.([0-9]{1,2}))?$/D',(string)$v,$m))return null;
    return (int)$m[1]*100+(int)str_pad($m[2]??'',2,'0',STR_PAD_RIGHT);
}
function mp_order_payload(array $p,string $email,string $return): array {
    $c=mp_amount_cents($p['amount']);
    if($c===null||$c<=0||$p['currency']!=='ARS'||!filter_var($email,FILTER_VALIDATE_EMAIL))throw new RuntimeException('Datos de la orden inválidos.');
    $amount=sprintf('%d.%02d',intdiv($c,100),$c%100);
    return ['type'=>'online','processing_mode'=>'manual','capture_mode'=>'automatic_async','total_amount'=>$amount,'external_reference'=>$p['reference'],'payer'=>['email'=>$email],
        'items'=>[['title'=>$p['purpose']==='subscription'?'Suscripción SENUBIA':'Cuota institucional','quantity'=>1,'unit_price'=>$amount]],
        'config'=>['online'=>['success_url'=>$return,'failure_url'=>$return,'pending_url'=>$return,'auto_return'=>'all']]];
}
function mp_checkout_url_valid(string $url): bool {
    $u=parse_url($url);
    return is_array($u)&&($u['scheme']??'')==='https'&&!isset($u['user'])&&!isset($u['pass'])&&(!isset($u['port'])||$u['port']===443)&&preg_match('/^(?:[a-z0-9-]+\.)*mercadopago\.(?:com|com\.ar)$/iD',$u['host']??'')===1;
}
function mp_order_matches(array $p,array $o,string $id): bool {
    $amount=mp_amount_cents($p['amount']);
    return mp_order_id_valid($id)&&($o['id']??'')===$id&&(empty($p['mp_order_id'])||$p['mp_order_id']===$id)&&($o['type']??'')==='online'&&($o['processing_mode']??'')==='manual'&&($o['external_reference']??'')===$p['reference']&&($o['currency']??'')===$p['currency']&&($o['country_code']??'')==='ARG'&&$amount!==null&&$amount>0&&mp_amount_cents($o['total_amount']??null)===$amount;
}
function mp_order_accredited(array $p,array $o): bool {
    $amount=mp_amount_cents($p['amount']);
    return $amount!==null&&$amount>0&&($o['status']??'')==='processed'&&($o['status_detail']??'')==='accredited'&&mp_amount_cents($o['total_paid_amount']??null)===$amount;
}
function reconcile_mp_order(array $p,string $id,?array $o=null): array {
    if(!mp_order_id_valid($id)||empty($p['mp_order_id'])||$p['mp_order_id']!==$id)fail('La orden no corresponde a esta operación.',400);
    if($o===null) {
        $s=sql('SELECT * FROM payment_settings WHERE owner_id=?',[$p['owner_id']])->fetch();
        if(!$s||empty($s['mp_token']))fail('Mercado Pago no está configurado.');
        $o=api_mp('GET','/v1/orders/'.rawurlencode($id),unseal($s['mp_token']));
    }
    if(!mp_order_matches($p,$o,$id))throw new RuntimeException('La orden no coincide con la operación esperada.');
    $approved=mp_order_accredited($p,$o);
    if($approved)settle_payment((int)$p['id'],'mercadopago');
    return ['status'=>$o['status']??'unknown','status_detail'=>$o['status_detail']??'','order_id'=>$id,'accredited'=>$approved];
}
function mp_webhook_signature_valid(string $id,string $sig,string $requestId,string $secret,int $now): bool {
    if((!mp_order_id_valid($id)&&!preg_match('/^\d{1,30}$/D',$id))||!$secret||!$requestId)return false;
    $parts=[];
    foreach(explode(',',$sig) as $part){$kv=explode('=',trim($part),2);if(count($kv)===2)$parts[$kv[0]]=$kv[1];}
    $ts=$parts['ts']??'';$v1=$parts['v1']??'';
    if(!ctype_digit($ts)||strlen($ts)>16||!preg_match('/^[a-f0-9]{64}$/D',$v1))return false;
    $timestamp=(int)$ts;if($timestamp>100000000000)$timestamp=intdiv($timestamp,1000);
    if(abs($now-$timestamp)>600)return false;
    return hash_equals(hash_hmac('sha256','id:'.strtolower($id).';request-id:'.$requestId.';ts:'.$ts.';',$secret),$v1);
}
