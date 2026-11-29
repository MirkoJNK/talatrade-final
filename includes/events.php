<?php
// Immutable event snapshots: SQL is authoritative, MongoDB is a read model.
function map_order_event(array $order, array $lines, string $type, int $actorId, string $actorRole, ?string $before, string $id, int $ms): array {
    if (!in_array($type,['order.created','order.completed','order.cancelled'],true)) throw new DomainException('Unknown event type.');
    $delta=match($type) {'order.created'=>-1,'order.cancelled'=>1,default=>0};
    return ['_id'=>$id,'schema_version'=>1,'event_type'=>$type,'occurred_at_ms'=>$ms,
        'source'=>'talatrade.sql','actor'=>['user_id'=>$actorId,'role'=>$actorRole],
        'order'=>['id'=>(int)$order['orderID'],'customer_id'=>(int)$order['userID'],
            'status_before'=>$before,'status_after'=>(string)$order['status'],
            'payment_method'=>$order['paymentmethod'],'discount_id'=>$order['discountID']===null?null:(int)$order['discountID'],
            'total'=>['amount'=>$order['totalamount']===null?null:(string)$order['totalamount'],'currency'=>'PHP'],
            'inventory_committed'=>(bool)$order['inventory_committed'],
            'items'=>array_map(fn($l)=>['line_id'=>(int)$l['orderlineID'],'product_id'=>(int)$l['productID'],
                'product_name'=>(string)$l['productname'],'quantity'=>(int)$l['quantity'],
                'line_total'=>(string)$l['totalamount'],'inventory_delta'=>$delta*(int)$l['quantity']],$lines)]];
}
// Called inside the same transaction as the order and inventory mutation.
function stage_order_event(mysqli $db,int $orderId,string $type,int $actorId,string $actorRole,?string $before): string {
    $s=$db->prepare('SELECT orderID,userID,status,paymentmethod,discountID,totalamount,inventory_committed FROM orders WHERE orderID=?');
    $s->bind_param('i',$orderId); $s->execute(); $order=$s->get_result()->fetch_assoc();
    if (!$order) throw new RuntimeException('Missing event order');
    $s=$db->prepare('SELECT l.orderlineID,l.productID,l.quantity,l.totalamount,p.productname FROM orderlines l JOIN products p ON p.productID=l.productID WHERE l.orderID=? ORDER BY l.orderlineID');
    $s->bind_param('i',$orderId); $s->execute(); $lines=$s->get_result()->fetch_all(MYSQLI_ASSOC);
    $id=bin2hex(random_bytes(16));
    $payload=json_encode(map_order_event($order,$lines,$type,$actorId,$actorRole,$before,$id,(int)floor(microtime(true)*1000)),JSON_THROW_ON_ERROR|JSON_INVALID_UTF8_SUBSTITUTE);
    $s=$db->prepare('INSERT INTO integration_outbox(event_id,order_id,event_type,payload) VALUES (?,?,?,?)');
    $s->bind_param('siss',$id,$orderId,$type,$payload); $s->execute(); return $id;
}
function mongo_manager(): MongoDB\Driver\Manager {
    if (!extension_loaded('mongodb')) throw new RuntimeException('MongoDB PHP extension not enabled.');
    static $manager=null;
    return $manager ??= new MongoDB\Driver\Manager(getenv('MONGO_URI')?:'mongodb://127.0.0.1:27017', ['serverSelectionTimeoutMS'=>1500,'connectTimeoutMS'=>1500,'socketTimeoutMS'=>3000]);
}
function mongo_database(): string {
    $name=getenv('MONGO_DB')?:'talatrade_events';
    if (!preg_match('/^[A-Za-z0-9_]{1,50}$/D',$name)) throw new RuntimeException('Invalid MongoDB database name.');
    return $name;
}
function mongo_namespace(): string { return mongo_database().'.order_events'; }
function mongo_write_event(array $event): void {
    $id=$event['_id']; unset($event['_id']);
    $event['occurred_at']=new MongoDB\BSON\UTCDateTime($event['occurred_at_ms']); unset($event['occurred_at_ms']);
    // Upsert by stable ID; retries cannot duplicate or rewrite existing documents.
    $bulk=new MongoDB\Driver\BulkWrite();
    $bulk->update(['_id'=>$id],['$setOnInsert'=>$event],['upsert'=>true]);
    mongo_manager()->executeBulkWrite(mongo_namespace(),$bulk,['writeConcern'=>new MongoDB\Driver\WriteConcern('majority',3000)]);
}
function deliver_order_event(mysqli $db,string $id): void {
    $s=$db->prepare('SELECT payload FROM integration_outbox WHERE event_id=? AND delivered_at IS NULL');
    $s->bind_param('s',$id); $s->execute(); $row=$s->get_result()->fetch_assoc(); if (!$row) return;
    require_once __DIR__.'/exchange_rates.php';
    $event=fx_enrich_event(json_decode($row['payload'],true,32,JSON_THROW_ON_ERROR));
    mongo_write_event($event);
    if (PHP_SAPI==='cli') echo 'FX '.$id.' '.$event['fx_reporting']['status'].PHP_EOL;
    $s=$db->prepare('UPDATE integration_outbox SET delivered_at=UTC_TIMESTAMP(6) WHERE event_id=? AND delivered_at IS NULL');
    $s->bind_param('s',$id); $s->execute();
}
function pending_event_count(mysqli $db): int { return (int)$db->query('SELECT COUNT(*) AS n FROM integration_outbox WHERE delivered_at IS NULL')->fetch_assoc()['n']; }
function read_order_events(?int $orderId,int $limit,int $offset): array {
    $filter=$orderId===null?(object)[]:['order.id'=>$orderId];
    $cursor=mongo_manager()->executeQuery(mongo_namespace(),new MongoDB\Driver\Query($filter,['sort'=>['occurred_at'=>-1,'_id'=>-1],'limit'=>$limit,'skip'=>$offset]));
    $cursor->setTypeMap(['root'=>'array','document'=>'array','array'=>'array']);
    $rows=[];
    foreach ($cursor as $event) {
        $event['occurred_at']=$event['occurred_at']->toDateTime()->format('Y-m-d\TH:i:s.v\Z'); $rows[]=$event;
    }
    return $rows;
}
