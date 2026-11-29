<?php
// CLI only; does not connect to a database.
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once __DIR__.'/../includes/orders.php';
function expect($condition, string $label): void { if (!$condition) throw new RuntimeException($label); }
function rejects(callable $f): void { try { $f(); } catch (DomainException $e) { return; } throw new RuntimeException('Expected validation error.'); }
foreach ([['0',0],['12.3',1230],['12.34',1234],['99999999.99',9999999999],['0.10',10]] as [$str,$c]) { expect(money_cents($str)===$c,'Money parse'); expect(money_cents(decimal_amount($c))===$c,'Money roundtrip'); }
foreach (['-1','1.001','NaN','1e2','100000000.00',''] as $v) rejects(fn()=>money_cents($v));
foreach ([0,-1,'1.5','1e2',null,[],2147483648] as $v) rejects(fn()=>positive_int($v));
expect(positive_int('2')===2,'Quantity');
$service=file_get_contents(__DIR__.'/../includes/orders.php');
expect(str_contains($service,'FOR UPDATE'),'Row locking');
expect(str_contains($service,'$db->rollback()'),'Rollback');
expect(!str_contains(file_get_contents(__DIR__.'/../payment.php'),'WHERE orderID IS NULL'),'No global orphan claim');
echo "PASS: quantity and money validation, amount roundtrip, checkout source invariants.\n";
