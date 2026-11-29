<?php
// Read-only validation of the most recent delivered order.created event.
if (PHP_SAPI!=='cli') { http_response_code(404); exit; }
require_once __DIR__.'/../includes/database.php'; require_once __DIR__.'/../includes/events.php'; require_once __DIR__.'/../includes/exchange_rates.php';
function check(bool $ok,string $label):void {if(!$ok)throw new RuntimeException($label);}
function canon(mixed $v):mixed {if(!is_array($v))return $v;if(!array_is_list($v))ksort($v);foreach($v as &$x)$x=canon($x);return $v;}
try {
    $db=connect_database(); check(pending_event_count($db)===0,'Wait for worker to drain pending events');
    $row=$db->query("SELECT event_id,order_id,payload,broker_publish_count FROM integration_outbox WHERE event_type='order.created' AND delivered_at IS NOT NULL ORDER BY created_at DESC,event_id DESC LIMIT 1")->fetch_assoc();
    check((bool)$row&&(int)$row['broker_publish_count']>0,'Create a new Phase 6 COD order with worker running');
    $cursor=mongo_manager()->executeQuery(mongo_namespace(),new MongoDB\Driver\Query(['_id'=>$row['event_id']]));$cursor->setTypeMap(['root'=>'array','document'=>'array','array'=>'array']);$docs=$cursor->toArray();
    check(count($docs)===1,'Exactly one MongoDB event expected');$doc=$docs[0];$fx=$doc['fx_reporting']??null;
    check(is_array($fx)&&($fx['status']??null)==='available','Latest event lacks successful FX metadata; verify HTTPS and create a new order');
    check($fx['provider']==='Frankfurter'&&$fx['base']==='PHP'&&$fx['purpose']==='reporting_only'&&$fx['rate_basis']==='latest_at_processing','Reporting metadata');
    $doc['occurred_at_ms']=(int)(string)$doc['occurred_at'];unset($doc['occurred_at'],$doc['fx_reporting']);$original=json_decode($row['payload'],true,32,JSON_THROW_ON_ERROR);
    check(canon($doc)===canon($original),'Original SQL event changed');
    $rows=[];foreach(['USD','EUR'] as $code){$q=$fx['quotes'][$code];$rows[]=['base'=>'PHP','quote'=>$code,'date'=>$q['rate_date'],'rate'=>$q['rate']];}
    $rates=fx_parse_rates(json_encode($rows,JSON_THROW_ON_ERROR));$expected=fx_reporting($original['order']['total']['amount'],fn()=>['rates'=>$rates,'fetched_at'=>$fx['fetched_at']]);
    check(canon($expected)===canon($fx),'Stored conversion incorrect');
    check((bool)preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}Z$/D',$fx['fetched_at']),'Missing fetch time');
    echo 'PASS order #'.$row['order_id'].' RabbitMQ delivery and external rate metadata in MongoDB'.PHP_EOL;
    echo 'PASS original PHP amount and SQL event unchanged'.PHP_EOL;
    echo json_encode($fx,JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR).PHP_EOL;
    echo "ALL PHASE 6 LIVE DOCUMENT CHECKS PASSED\n";
} catch(Throwable $e){fwrite(STDERR,'FAIL: '.$e->getMessage().PHP_EOL);exit(1);}
