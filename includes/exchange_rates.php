<?php
// Reporting enrichment only. Never used for charging, inventory or SQL order amounts.
const FX_ENDPOINT = 'https://api.frankfurter.dev/v2/rates?base=PHP&quotes=USD,EUR';
function fx_parse_rates(string $raw): array {
    $rows=json_decode($raw,true,16,JSON_THROW_ON_ERROR);
    if (!is_array($rows)||!array_is_list($rows)) throw new RuntimeException('Invalid rate response');
    $rates=[];
    foreach ($rows as $row) {
        if (!is_array($row)||($row['base']??null)!=='PHP'||!in_array($row['quote']??null,['USD','EUR'],true)) throw new RuntimeException('Unexpected currency pair');
        $quote=$row['quote']; $date=$row['date']??null; $rate=$row['rate']??null;
        if (isset($rates[$quote])||!is_string($date)||!preg_match('/^\d{4}-\d{2}-\d{2}$/D',$date)||!checkdate((int)substr($date,5,2),(int)substr($date,8,2),(int)substr($date,0,4))||$date>gmdate('Y-m-d')||(!is_int($rate)&&!is_float($rate))||!is_finite((float)$rate)||$rate<=0||$rate>1) throw new RuntimeException('Invalid rate observation');
        $rates[$quote]=['date'=>$date,'rate'=>(float)$rate];
    }
    if (!isset($rates['USD'],$rates['EUR'])) throw new RuntimeException('Missing currency quote');
    return ['USD'=>$rates['USD'],'EUR'=>$rates['EUR']];
}
function fx_request_rates(): array {
    if (!extension_loaded('curl')) throw new RuntimeException('PHP cURL extension required');
    $ch=curl_init(FX_ENDPOINT); if ($ch===false) throw new RuntimeException('Cannot initialize cURL');
    $body='';
    try {
        curl_setopt_array($ch,[CURLOPT_HTTPHEADER=>['Accept: application/json'],CURLOPT_CONNECTTIMEOUT_MS=>2000,CURLOPT_TIMEOUT_MS=>4000,
            CURLOPT_FOLLOWLOCATION=>false,CURLOPT_SSL_VERIFYPEER=>true,CURLOPT_SSL_VERIFYHOST=>2,CURLOPT_PROTOCOLS_STR=>'https',
            CURLOPT_WRITEFUNCTION=>function($handle,string $chunk)use(&$body):int {if(strlen($body)+strlen($chunk)>32768)return 0;$body.=$chunk;return strlen($chunk);}]);
        if (curl_exec($ch)===false) throw new RuntimeException('HTTPS request failed (cURL '.curl_errno($ch).')');
        $status=curl_getinfo($ch,CURLINFO_RESPONSE_CODE);
        if ($status!==200) throw new RuntimeException('Rate API HTTP '.$status);
        return fx_parse_rates($body);
    } finally { unset($ch); }
}
function fx_rate_snapshot(): array {
    // In-memory cache: avoid contacting an external API for every individual order.
    static $snapshot=null,$expires=0,$failureUntil=0;
    $now=time();
    if ($snapshot!==null && $now<$expires) return $snapshot;
    if ($now<$failureUntil) throw new RuntimeException('Rate service temporarily unavailable');
    try {
        $snapshot=['rates'=>fx_request_rates(),'fetched_at'=>gmdate('Y-m-d\TH:i:s\Z')];
        $expires=time()+300; return $snapshot;
    } catch (Throwable $e) { $failureUntil=time()+15; throw $e; }
}
function fx_reporting(string $amount, callable $fetch): array {
    $meta=['provider'=>'Frankfurter','base'=>'PHP','purpose'=>'reporting_only','rate_basis'=>'latest_at_processing'];
    // SQL DECIMAL(10,2); never use foreign estimates to change the exact PHP total.
    if (!preg_match('/^\d{1,8}\.\d{2}$/D',$amount)) return $meta+['status'=>'unavailable','reason'=>'invalid_original_amount'];
    try {
        $snapshot=$fetch(); $quotes=[];
        foreach (['USD','EUR'] as $code) {
            $r=$snapshot['rates'][$code];
            $quotes[$code]=['rate'=>$r['rate'],'rate_date'=>$r['date'],'estimated_amount'=>number_format(round((float)$amount*$r['rate'],2,PHP_ROUND_HALF_UP),2,'.','')];
        }
        return $meta+['status'=>'available','fetched_at'=>$snapshot['fetched_at'],'quotes'=>$quotes];
    } catch (Throwable $e) {
        // Optional reporting must never block core order event delivery or ACK.
        return $meta+['status'=>'unavailable','reason'=>'rate_service_unavailable'];
    }
}
function fx_enrich_event(array $event,?callable $fetch=null): array {
    $event['fx_reporting']=fx_reporting((string)($event['order']['total']['amount']??''),$fetch??'fx_rate_snapshot');
    return $event;
}
