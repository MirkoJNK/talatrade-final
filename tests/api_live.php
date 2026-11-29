<?php
// Read-only live test suite for local XAMPP. Uses PHP streams, no extra dependencies.
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
$base='http://localhost/talatrade-final/api/v1/';
function request(string $method,string $route,?array $body=null,?string $token=null): array {
    global $base;
    $headers=['Accept: application/json'];
    if ($body!==null) $headers[]='Content-Type: application/json';
    if ($token!==null) $headers[]='Authorization: Bearer '.$token;
    $ctx=stream_context_create(['http'=>['method'=>$method,'header'=>implode("\r\n",$headers),'content'=>$body===null?'':json_encode($body),'ignore_errors'=>true,'timeout'=>15,'follow_location'=>0]]);
    $raw=@file_get_contents($base.$route,false,$ctx);
    if ($raw===false) throw new RuntimeException('Cannot reach local API. Start Apache and check the URL.');
    preg_match('~HTTP/\S+ (\d+)~',$http_response_header[0]??'',$m);
    $data=json_decode($raw,true); if (!is_array($data)) throw new RuntimeException('Non-JSON API response: '.substr(strip_tags($raw),0,200));
    return [(int)($m[1]??0),$data];
}
function expect_status(int $expected,array $result,string $name): array {
    [$status,$data]=$result; if ($status!==$expected) throw new RuntimeException("$name: expected HTTP $expected, got $status: ".json_encode($data['error']??[]));
    echo "PASS $name (HTTP $status)\n"; return $data;
}
try {
    expect_status(401,request('GET','products'),'No token rejected');
    expect_status(401,request('GET','products',null,'invalid.token.value'),'Invalid token rejected');
    expect_status(401,request('POST','auth/login',['user_id'=>2,'password'=>'wrong-password']),'Wrong password rejected');
    $customer=expect_status(200,request('POST','auth/login',['user_id'=>2,'password'=>'TalaTrade-Customer-Local!']),'Customer token issued')['access_token'];
    $admin=expect_status(200,request('POST','auth/login',['user_id'=>1,'password'=>'TalaTrade-Admin-Local!']),'Admin token issued')['access_token'];
    $me=expect_status(200,request('GET','me',null,$customer),'Customer identity')['data']; if ($me['user_id']!==2||$me['role']!=='customer') throw new RuntimeException('Incorrect customer identity');
    $p=expect_status(200,request('GET','products?limit=2',null,$customer),'Protected product list')['data']; if (!$p||count($p)>2) throw new RuntimeException('Expected 1-2 demo products');
    expect_status(200,request('GET','products/'.$p[0]['id'],null,$customer),'Product details');
    $o=expect_status(200,request('GET','orders',null,$customer),'Customer orders')['data']; foreach ($o as $row) if ($row['user_id']!==2) throw new RuntimeException('Order ownership leak');
    $all=expect_status(200,request('GET','orders',null,$admin),'Administrator orders')['data'];
    $foreign=null; foreach ($all as $row) if ($row['user_id']!==2) { $foreign=$row['id']; break; }
    if ($foreign!==null) {
        expect_status(200,request('GET','orders/'.$foreign,null,$admin),'Admin order detail');
        expect_status(404,request('GET','orders/'.$foreign,null,$customer),'Other customer order inaccessible');
        expect_status(404,request('PATCH','orders/'.$foreign.'/status',['status'=>'Cancelled'],$customer),'Other customer order mutation blocked');
    } else echo "SKIP ownership cross-check: no foreign order in first 100 results.\n";
    expect_status(403,request('PATCH','orders/1/status',['status'=>'Completed'],$customer),'Customer completion forbidden');
    expect_status(405,request('POST','products',[],$admin),'Unsupported method rejected');
    echo "Read-only API checks passed. Test a successful PATCH separately with a new demo order in the admin UI.\n";
} catch (Throwable $e) { fwrite(STDERR,'FAIL: '.$e->getMessage()."\n"); exit(1); }
