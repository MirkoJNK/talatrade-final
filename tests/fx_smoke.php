<?php
if (PHP_SAPI!=='cli') { http_response_code(404); exit; }
require_once __DIR__.'/../includes/exchange_rates.php';
function check(bool $ok,string $label):void {if(!$ok)throw new RuntimeException($label);}
$rows=[['date'=>'2025-01-02','base'=>'PHP','quote'=>'EUR','rate'=>0.016],['date'=>'2025-01-03','base'=>'PHP','quote'=>'USD','rate'=>0.0175]];
$rates=fx_parse_rates(json_encode($rows));
$event=['_id'=>str_repeat('a',32),'order'=>['total'=>['amount'=>'500.00','currency'=>'PHP']]];
$fetch=fn()=>['rates'=>$rates,'fetched_at'=>'2025-01-04T00:00:00Z'];
$out=fx_enrich_event($event,$fetch); $fx=$out['fx_reporting']; unset($out['fx_reporting']);
check($out===$event,'Core order unchanged');
check($fx['status']==='available'&&$fx['quotes']['USD']['estimated_amount']==='8.75'&&$fx['quotes']['EUR']['estimated_amount']==='8.00','Conversion');
check($fx['quotes']['USD']['rate_date']==='2025-01-03'&&$fx['quotes']['EUR']['rate_date']==='2025-01-02','Per quote date');
foreach (['{}','not json',json_encode([$rows[0]]),json_encode([$rows[0],$rows[0]]),json_encode([array_replace($rows[0],['rate'=>0]),$rows[1]]),json_encode([array_replace($rows[0],['base'=>'USD']),$rows[1]]),json_encode([array_replace($rows[0],['date'=>'2025-02-30']),$rows[1]])] as $bad) {
    $rejected=false;try{fx_parse_rates($bad);}catch(Throwable $e){$rejected=true;} check($rejected,'Reject malformed API response');
}
$fail=fx_enrich_event($event,function(){throw new RuntimeException('simulated timeout');});
check($fail['fx_reporting']['status']==='unavailable'&&!isset($fail['fx_reporting']['quotes']),'No fabricated rates on outage'); unset($fail['fx_reporting']);check($fail===$event,'Order unaffected by API failure');
check(fx_reporting('bad',$fetch)['status']==='unavailable','Invalid total rejected');
check(fx_reporting('1.00',$fetch)['quotes']['USD']['estimated_amount']==='0.02','Round to cents');
$s=file_get_contents(__DIR__.'/../includes/orders.php');check(!str_contains($s,'fx_')&&!str_contains($s,'frankfurter'),'Checkout independent of FX');
echo "PASS response validation, conversion, date mapping, unchanged original order, simulated external outage and checkout independence\n";
