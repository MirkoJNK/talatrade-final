<?php
if (PHP_SAPI!=='cli') { http_response_code(404); exit; }
// Compatibility entry point: never bypass RabbitMQ with a direct MongoDB write.
$argv=[$argv[0],'--once']; require __DIR__.'/event_worker.php';
