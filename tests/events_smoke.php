<?php
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once __DIR__.'/../includes/events.php';
function check(bool $ok,string $msg): void { if (!$ok) throw new RuntimeException($msg); }
$o=['orderID'=>'31','userID'=>'2','status'=>'Pending','paymentmethod'=>'COD','discountID'=>null,'totalamount'=>'10.00','inventory_committed'=>'1'];
$l=[['orderlineID'=>'8','productID'=>'3','productname'=>'Demo','quantity'=>'2','totalamount'=>'10.00']];
foreach ([['order.created','Pending',null,-2],['order.completed','Completed','Pending',0],['order.cancelled','Cancelled','Pending',2]] as [$type,$after,$before,$delta]) {
    $o['status']=$after; $e=map_order_event($o,$l,$type,2,'customer',$before,str_repeat('a',32),1730000000000);
    check($e['order']['id']===31 && $e['order']['customer_id']===2,'IDs');
    check($e['order']['total']===['amount'=>'10.00','currency'=>'PHP'],'Exact money');
    check($e['order']['items'][0]['inventory_delta']===$delta,'Inventory delta');
    check($e['order']['status_before']===$before && $e['order']['status_after']===$after,'Status');
    check($e['order']['discount_id']===null && $e['order']['inventory_committed']===true,'Types');
    check(json_decode(json_encode($e,JSON_THROW_ON_ERROR),true)===$e,'JSON roundtrip');
    echo "PASS $type mapping\n";
}
$s=file_get_contents(__DIR__.'/../includes/orders.php');
check(substr_count($s,'stage_order_event(')===2,'Both mutations stage events');
check(!str_contains($s,'try_deliver_order_event(') && !str_contains($s,'mongo_write_event(') && !str_contains($s,'broker_publish('),'Web mutations do not deliver events');
check(strpos($s,'stage_order_event(')<strpos($s,'$db->commit()'),'Checkout staging order');
echo "PASS event mapping and transaction source invariants\n";
