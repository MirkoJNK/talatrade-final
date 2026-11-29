<?php
// Local-development AMQP integration. Web checkout never loads this file.
require_once __DIR__.'/events.php';
use PhpAmqpLib\Connection\AMQPStreamConnection;
use PhpAmqpLib\Message\AMQPMessage;
use PhpAmqpLib\Wire\AMQPTable;
const ORDER_QUEUE = 'talatrade.order_events.v1';
const DEAD_QUEUE = 'talatrade.order_events.invalid.v1';
function broker_autoload(): void {
    $file=__DIR__.'/vendor/autoload.php';
    if (!is_file($file)) throw new RuntimeException('Composer dependencies missing. Run composer install in the project folder.');
    require_once $file;
}
function broker_connect(): AMQPStreamConnection {
    broker_autoload();
    // Localhost only; no plaintext AMQP credentials are sent to a remote host.
    $port=filter_var(getenv('RABBITMQ_PORT')?:'5672',FILTER_VALIDATE_INT,['options'=>['min_range'=>1,'max_range'=>65535]]);
    if ($port===false) throw new RuntimeException('Invalid RABBITMQ_PORT');
    return new AMQPStreamConnection('127.0.0.1',$port,getenv('RABBITMQ_USER')?:'guest',getenv('RABBITMQ_PASSWORD')?:'guest',getenv('RABBITMQ_VHOST')?:'/',false,'AMQPLAIN',null,'en_US',3.0,8.0,null,false,0);
}
function broker_topology($ch): void {
    $ch->queue_declare(DEAD_QUEUE,false,true,false,false,false,new AMQPTable(['x-queue-type'=>'classic']));
    $ch->queue_declare(ORDER_QUEUE,false,true,false,false,false,new AMQPTable([
        'x-queue-type'=>'classic','x-dead-letter-exchange'=>'','x-dead-letter-routing-key'=>DEAD_QUEUE]));
}
function broker_event_id(string $body): ?string {
    if (strlen($body)>512) return null;
    try { $v=json_decode($body,true,4,JSON_THROW_ON_ERROR); } catch (JsonException $e) { return null; }
    if (!is_array($v) || ($v['version']??null)!==1 || !is_string($v['event_id']??null) || !preg_match('/^[a-f0-9]{32}$/D',$v['event_id'])) return null;
    return $v['event_id'];
}
function broker_publish($ch,string $id): void {
    if (!preg_match('/^[a-f0-9]{32}$/D',$id)) throw new InvalidArgumentException('Invalid event ID');
    $ack=false; $failed=false;
    $ch->set_ack_handler(function (AMQPMessage $m) use (&$ack): void { $ack=true; });
    $ch->set_nack_handler(function (AMQPMessage $m) use (&$failed): void { $failed=true; });
    $ch->set_return_listener(function (...$args) use (&$failed): void { $failed=true; });
    $ch->basic_publish(new AMQPMessage(json_encode(['version'=>1,'event_id'=>$id],JSON_THROW_ON_ERROR),[
        'content_type'=>'application/json','delivery_mode'=>2,'message_id'=>$id]),'',ORDER_QUEUE,true);
    $ch->wait_for_pending_acks_returns(7.0);
    if (!$ack || $failed) throw new RuntimeException('RabbitMQ did not confirm a routed message');
}
// Keep SQL as the recovery source. Only mark a publish after broker confirmation.
function broker_confirm_and_mark(string $id,callable $publish,callable $mark): void {
    $publish($id); $mark($id);
}
function broker_dispatch(mysqli $db,$ch,int $limit=25): int {
    // Serializes competing dispatchers; connection loss automatically releases the lock.
    if ((int)$db->query("SELECT GET_LOCK('talatrade_phase5_dispatch',0) AS n")->fetch_assoc()['n']!==1) return 0;
    try {
        $limit=max(1,min(100,$limit));
        $rows=$db->query("SELECT event_id FROM integration_outbox WHERE delivered_at IS NULL AND (broker_published_at IS NULL OR broker_published_at < UTC_TIMESTAMP(6)-INTERVAL 120 SECOND) ORDER BY created_at,event_id LIMIT $limit")->fetch_all(MYSQLI_ASSOC);
        $mark=$db->prepare('UPDATE integration_outbox SET broker_published_at=UTC_TIMESTAMP(6),broker_publish_count=broker_publish_count+1 WHERE event_id=?');
        foreach ($rows as $row) {
            broker_confirm_and_mark($row['event_id'],fn($id)=>broker_publish($ch,$id),function($id)use($mark){$mark->bind_param('s',$id);$mark->execute();});
            echo 'PUBLISHED '.$row['event_id'].PHP_EOL;
        }
        return count($rows);
    } finally { $db->query("SELECT RELEASE_LOCK('talatrade_phase5_dispatch')"); }
}
// $deliver returns false for an unknown event, true for a durable delivery or replay.
// ACK only after delivery succeeds. A transient error returns the message to the queue.
function broker_handle(string $body,callable $deliver,callable $ack,callable $reject): string {
    $id=broker_event_id($body);
    if ($id===null) { $reject(false); return 'INVALID'; }
    try { $known=$deliver($id); }
    catch (Throwable $e) { $reject(true); throw $e; }
    if (!$known) { $reject(false); return 'UNKNOWN'; }
    $ack(); return 'ACK '.$id;
}
function broker_deliver(mysqli $db,string $id): bool {
    $s=$db->prepare('SELECT delivered_at FROM integration_outbox WHERE event_id=?');
    $s->bind_param('s',$id);$s->execute();$row=$s->get_result()->fetch_assoc();
    if (!$row) return false;
    if ($row['delivered_at']===null) deliver_order_event($db,$id);
    return true;
}
function broker_consume(mysqli $db,$ch,int $limit=25): int {
    $n=0;
    while ($n<$limit && ($message=$ch->basic_get(ORDER_QUEUE,false))!==null) {
        $result=broker_handle($message->getBody(),fn($id)=>broker_deliver($db,$id),fn()=>$message->ack(),fn($requeue)=>$message->reject($requeue));
        echo $result.PHP_EOL; $n++;
    }
    return $n;
}
function broker_close($ch,$conn): void {
    try { if ($ch!==null) $ch->close(); } catch (Throwable $e) {}
    try { if ($conn!==null) $conn->close(); } catch (Throwable $e) {}
}
