<?php
if (PHP_SAPI!=='cli') { http_response_code(404); exit; }
require_once __DIR__.'/../includes/exchange_rates.php';
try {
    $rates=fx_request_rates();
    echo "PASS Frankfurter HTTPS request, HTTP 200, validated PHP currency pairs\n";
    echo json_encode($rates,JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR).PHP_EOL;
} catch(Throwable $e) { fwrite(STDERR,'FAIL: '.$e->getMessage().PHP_EOL); exit(1); }
