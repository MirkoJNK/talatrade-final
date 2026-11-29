<?php
if (PHP_SAPI!=='cli') { http_response_code(404); exit; }
require_once __DIR__.'/../includes/broker.php';
function check(bool $ok,string $label): void { if(!$ok) throw new RuntimeException($label); }
$id=str_repeat('a',32);$body=json_encode(['version'=>1,'event_id'=>$id]);
check(broker_event_id($body)===$id,'Valid envelope');
foreach (['{','{}',json_encode(['version'=>2,'event_id'=>$id]),json_encode(['version'=>1,'event_id'=>'bad']),str_repeat('a',513)] as $bad) check(broker_event_id($bad)===null,'Invalid envelope');
$log=[];$ack=function()use(&$log){$log[]='ack';};$reject=function($r)use(&$log){$log[]=$r?'requeue':'dead';};
$deliver=function($v)use(&$log,$id){check($v===$id,'Event ID');$log[]='deliver';return true;};
check(broker_handle($body,$deliver,$ack,$reject)==='ACK '.$id && $log===['deliver','ack'],'ACK after delivery');
$log=[];try { broker_handle($body,function()use(&$log){$log[]='fail';throw new RuntimeException('offline');},$ack,$reject);throw new LogicException('Expected failure'); } catch(RuntimeException $e){check($e->getMessage()==='offline','Original error');}
check($log===['fail','requeue'],'Transient failure requeues without ACK');
$log=[];check(broker_handle('{}',$deliver,$ack,$reject)==='INVALID'&&$log===['dead'],'Malformed message dead letters');
$log=[];check(broker_handle($body,fn()=>false,$ack,$reject)==='UNKNOWN'&&$log===['dead'],'Unknown ID dead letters');
$log=[];$mark=function($v)use(&$log){$log[]='mark';};
try{broker_confirm_and_mark($id,function()use(&$log){$log[]='publish';throw new RuntimeException('unconfirmed');},$mark);throw new LogicException('Expected publish failure');}catch(RuntimeException $e){check($e->getMessage()==='unconfirmed','Expected failure');}
check($log===['publish'],'No SQL mark on failed publish');
$log=[];broker_confirm_and_mark($id,function()use(&$log){$log[]='confirm';},$mark);check($log===['confirm','mark'],'Mark after confirmation');
$s=file_get_contents(__DIR__.'/../includes/orders.php');check(!str_contains($s,'deliver_order_event(')&&!str_contains($s,'broker_publish('),'Web requests independent of broker');
echo "PASS message validation, acknowledgement ordering, requeue, dead-letter routing decisions, confirmed publish ordering, asynchronous checkout invariants\n";
