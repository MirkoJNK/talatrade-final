<?php
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once __DIR__.'/../includes/events.php';
try {
    $m=mongo_manager(); $db=mongo_database();
    $m->executeCommand($db,new MongoDB\Driver\Command(['ping'=>1]));
    $m->executeCommand($db,new MongoDB\Driver\Command(['createIndexes'=>'order_events','indexes'=>[
        ['key'=>['occurred_at'=>-1,'_id'=>-1],'name'=>'events_by_time'],
        ['key'=>['order.id'=>1,'occurred_at'=>-1,'_id'=>-1],'name'=>'events_by_order']]]));
    echo "PASS MongoDB connection and indexes: ".mongo_namespace()."\n";
} catch (Throwable $e) { fwrite(STDERR,"FAIL MongoDB setup: check extension, server and permissions. (".get_class($e).")\n"); exit(1); }
