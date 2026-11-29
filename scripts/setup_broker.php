<?php
if (PHP_SAPI!=='cli') { http_response_code(404); exit; }
require_once __DIR__.'/../includes/broker.php';
require_once __DIR__.'/../includes/database.php';
$conn=$ch=null;
try {
    $db=connect_database();
    $db->query('SELECT broker_published_at,broker_publish_count FROM integration_outbox LIMIT 0');
    $conn=broker_connect();$ch=$conn->channel();broker_topology($ch);$ch->confirm_select();
    echo 'PASS SQL outbox Phase 5 schema'.PHP_EOL.'PASS RabbitMQ AMQP connection and durable queues: '.ORDER_QUEUE.', '.DEAD_QUEUE.PHP_EOL;
} catch (Throwable $e) { fwrite(STDERR,'FAIL setup: '.$e->getMessage().PHP_EOL); exit(1); }
finally { broker_close($ch,$conn); }
