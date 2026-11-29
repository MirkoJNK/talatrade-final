<?php
if (PHP_SAPI!=='cli') { http_response_code(404); exit; }
require_once __DIR__.'/../includes/broker.php';
require_once __DIR__.'/../includes/database.php';
$flags=array_slice($argv,1);
if (array_diff($flags,['--once','--publish-only','--consume-only']) || (in_array('--publish-only',$flags,true)&&in_array('--consume-only',$flags,true))) {
    fwrite(STDERR,"Usage: php scripts/event_worker.php [--once] [--publish-only | --consume-only]\n"); exit(2);
}
$once=in_array('--once',$flags,true); $publish=!in_array('--consume-only',$flags,true); $consume=!in_array('--publish-only',$flags,true);
try { broker_autoload(); } catch (Throwable $e) { fwrite(STDERR,$e->getMessage().PHP_EOL);exit(1); }
set_time_limit(0);
echo 'TalaTrade RabbitMQ worker ('.($publish&&$consume?'publish + consume':($publish?'publish only':'consume only')).'). Ctrl+C to stop.'.PHP_EOL;
$conn=$ch=$db=null;
while (true) {
    try {
        if ($db===null) $db=connect_database();
        if ($conn===null) { $conn=broker_connect();$ch=$conn->channel();broker_topology($ch);if($publish)$ch->confirm_select(); }
        // Drain before republishing stale events; a MongoDB outage pauses dispatch if queued work already exists.
        if ($consume) broker_consume($db,$ch);
        if ($publish) broker_dispatch($db,$ch);
        if ($consume) broker_consume($db,$ch);
        if ($once) { echo 'Pending events: '.pending_event_count($db).PHP_EOL; broker_close($ch,$conn);$db->close();exit(0); }
        sleep(2);
    } catch (Throwable $e) {
        // Do not disclose connection strings or credentials. Pending SQL rows remain durable.
        fwrite(STDERR,'RETRY: '.get_class($e).' — check RabbitMQ, SQL and MongoDB. Pending events retained.'.PHP_EOL);
        broker_close($ch,$conn); $ch=$conn=null;
        if ($db!==null) { try {$db->close();}catch(Throwable $ignored){} $db=null; }
        if ($once) exit(1);
        sleep(5);
    }
}
