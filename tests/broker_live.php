<?php
// Run with worker stopped and all pending events drained. No orders or stock changed.
if (PHP_SAPI!=='cli') { http_response_code(404); exit; }
require_once __DIR__.'/../includes/broker.php';require_once __DIR__.'/../includes/database.php';
function check(bool $ok,string $label):void {if(!$ok)throw new RuntimeException($label);}
$conn=$ch=null;
try {
    $db=connect_database();check(pending_event_count($db)===0,'Pending SQL events: run worker until drained.');
    $conn=broker_connect();$ch=$conn->channel();broker_topology($ch);$ch->confirm_select();
    [, $ready]=$ch->queue_declare(ORDER_QUEUE,true,true,false,false);check($ready===0,'Queue is not empty. Drain worker first.');
    $id=null;
    foreach(['order.created','order.completed','order.cancelled'] as $type){
        $s=$db->prepare('SELECT event_id,payload FROM integration_outbox WHERE event_type=? AND broker_publish_count>0 AND broker_published_at IS NOT NULL AND delivered_at IS NOT NULL ORDER BY created_at DESC LIMIT 1');$s->bind_param('s',$type);$s->execute();$r=$s->get_result()->fetch_assoc();
        check((bool)$r,'Missing broker-delivered '.$type.'. Create new Phase 5 orders, complete and cancel in UI.');
        $id=$r['event_id'];$docs=mongo_manager()->executeQuery(mongo_namespace(),new MongoDB\Driver\Query(['_id'=>$id]))->toArray();check(count($docs)===1,'Expected one MongoDB document');
        echo 'PASS '.$type.' broker confirmation and MongoDB document'.PHP_EOL;
    }
    // Real broker replay, not a direct MongoDB call. Repeat a confirmed message twice.
    broker_publish($ch,$id);broker_publish($ch,$id);
    check(broker_consume($db,$ch)===2,'Expected two replay messages. Stop other workers before test.');
    check(count(mongo_manager()->executeQuery(mongo_namespace(),new MongoDB\Driver\Query(['_id'=>$id]))->toArray())===1,'Replay duplicated event');
    check(pending_event_count($db)===0,'Unexpected pending events');
    [, $ready]=$ch->queue_declare(ORDER_QUEUE,true,true,false,false);check($ready===0,'Messages not drained');
    echo "PASS real RabbitMQ duplicate replay and acknowledgments\nALL PHASE 5 LIVE CHECKS PASSED\n";
} catch(Throwable $e){fwrite(STDERR,'FAIL: '.$e->getMessage().PHP_EOL);exit(1);}
finally{broker_close($ch,$conn);}
