<?php // Hubtel Direct Receive Money + Transaction Status Check. Needs the PHP curl extension.
function hubtel_ready():bool{return HUBTEL_API_ID!==''&&HUBTEL_API_KEY!==''&&HUBTEL_COLLECTION_ACCOUNT!==''&&strpos(HUBTEL_CALLBACK_URL,'YOUR-DOMAIN')===false;}
function hubtel_msisdn(string $p):?string{$d=preg_replace('/\D/','',$p);if(preg_match('/^0\d{9}$/',$d))return '233'.substr($d,1);return preg_match('/^233\d{9}$/',$d)?$d:null;}
class HubtelGateway implements Gateway{
  private function http(string $method,string $url,?array $body=null):array{ // returns [httpCode|0, decoded json|null]
    $ch=curl_init($url);$h=['Accept: application/json'];
    curl_setopt_array($ch,[CURLOPT_RETURNTRANSFER=>true,CURLOPT_TIMEOUT=>20,CURLOPT_CONNECTTIMEOUT=>8,CURLOPT_USERPWD=>HUBTEL_API_ID.':'.HUBTEL_API_KEY,CURLOPT_CUSTOMREQUEST=>$method]);
    if($body!==null){$h[]='Content-Type: application/json';curl_setopt($ch,CURLOPT_POSTFIELDS,json_encode($body));}
    curl_setopt($ch,CURLOPT_HTTPHEADER,$h);$out=curl_exec($ch);$code=(int)curl_getinfo($ch,CURLINFO_HTTP_CODE);$err=curl_errno($ch);curl_close($ch);
    return [$err?0:$code,$out?json_decode($out,true):null];}
  public function charge(float $amount,string $currency,array $meta):array{
    $ref=$meta['reference'];
    [$code,$j]=$this->http('POST',HUBTEL_RMP_BASE.'/merchantaccount/merchants/'.rawurlencode(HUBTEL_COLLECTION_ACCOUNT).'/receive/mobilemoney',[
      'CustomerName'=>$meta['name']?:'Customer','CustomerMsisdn'=>$meta['phone'],'CustomerEmail'=>'','Channel'=>$meta['channel'],'Amount'=>round($amount,2),
      'PrimaryCallbackUrl'=>HUBTEL_CALLBACK_URL,'Description'=>'POS sale','ClientReference'=>$ref]);
    if($code===0)return ['status'=>'pending','reference'=>$ref,'message'=>'No response from Hubtel; will be confirmed by status check']; // may still have been sent
    $rc=(string)($j['ResponseCode']??$j['responseCode']??'');
    if($rc==='0001'||$rc==='0000')return ['status'=>'pending','reference'=>$ref,'message'=>''];
    if($code===401||$code===403)return ['status'=>'failed','reference'=>$ref,'message'=>'Hubtel rejected the API keys, or this server\'s IP is not allowlisted'];
    return ['status'=>'failed','reference'=>$ref,'message'=>substr((string)($j['Message']??$j['message']??'Hubtel declined the request'),0,120)];}
  public function status(string $reference):string{ // paid | refunded | unpaid | unknown
    [$code,$j]=$this->http('GET',HUBTEL_STATUS_BASE.'/transactions/'.rawurlencode(HUBTEL_COLLECTION_ACCOUNT).'/status?clientReference='.rawurlencode($reference));
    if($code!==200||!is_array($j)||!isset($j['data']['status']))return 'unknown';
    $s=strtolower((string)$j['data']['status']);return $s==='paid'?'paid':($s==='refunded'?'refunded':'unpaid');}
  public function verify(string $reference):bool{return $this->status($reference)==='paid';}
}
/** Confirms a payment with Hubtel itself (never trusts a callback body) and updates our record. */
function hubtel_apply(string $ref,?string $cbCode=null,?string $cbMsg=null):string{
  $s=db()->prepare("SELECT status FROM hubtel_payments WHERE client_reference=?");$s->execute([$ref]);$cur=$s->fetchColumn();
  if($cur===false)return 'unknown';if($cur==='paid'||$cur==='refunded')return $cur;
  $st=(new HubtelGateway)->status($ref);$now=date('Y-m-d H:i:s');$u=db()->prepare("UPDATE hubtel_payments SET status=?,message=?,last_checked=? WHERE client_reference=?");
  if($st==='paid'||$st==='refunded'){$u->execute([$st,null,$now,$ref]);return $st;}
  if($cbCode!==null&&$cbCode!==''&&!in_array($cbCode,['0000','0001'],true)){$u->execute(['failed',substr($cbMsg?:'Payment declined or cancelled',0,120),$now,$ref]);return 'failed';}
  db()->prepare("UPDATE hubtel_payments SET last_checked=? WHERE client_reference=?")->execute([$now,$ref]);return $cur;}
