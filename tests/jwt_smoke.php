<?php
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once __DIR__.'/../includes/jwt.php';
require_once __DIR__.'/../includes/api.php';
function ok(bool $condition,string $message): void { if (!$condition) throw new RuntimeException($message); }
function reject(callable $f): void { try { $f(); } catch (DomainException $e) { return; } throw new RuntimeException('Invalid token accepted.'); }
$key=random_bytes(32); $now=1700000000; $user=['userID'=>2,'roleID'=>2,'password'=>'test-hash'];
$token=jwt_issue($user,$key,$now); $c=jwt_verify($token,$key,$now);
ok($c['sub']==='2' && $c['role']===2 && $c['exp']===$now+900,'Identity or expiration');
ok(jwt_verify($token,$key,$now+899)===$c,'Before expiration');
reject(fn()=>jwt_verify($token,$key,$now+900)); reject(fn()=>jwt_verify($token,$key,$now-1));
reject(fn()=>jwt_verify($token,random_bytes(32),$now));
[$h,$p,$sig]=explode('.',$token);
$forged=$c; $forged['role']=1;
reject(fn()=>jwt_verify($h.'.'.jwt_b64(json_encode($forged)).'.'.$sig,$key,$now));
reject(fn()=>jwt_verify(jwt_b64('{"alg":"none","typ":"JWT"}').'.'.$p.'.'.$sig,$key,$now));
reject(fn()=>jwt_verify($h.'.'.$p.'.'.$sig.'=',$key,$now));
foreach (['aud'=>'wrong','iss'=>'wrong','sub'=>'0','role'=>'2','iat'=>$now+1,'exp'=>$now+901,'ver'=>'bad','sid'=>'bad'] as $k=>$v) { $bad=$c; $bad[$k]=$v; reject(fn()=>jwt_verify(jwt_encode($bad,$key),$key,$now)); }
$bound=jwt_verify(jwt_issue($user,$key,$now,'session-A'),$key,$now);
ok($bound['sid']===hash_hmac('sha256','session:session-A',$key),'Session binding');
$changed=$user; $changed['password']='new'; ok(jwt_account_stamp($changed,$key)!==$c['ver'],'Password change must invalidate stamp');
$changed=$user; $changed['roleID']=1; ok(jwt_account_stamp($changed,$key)!==$c['ver'],'Role change must invalidate stamp');
$_SERVER['SCRIPT_NAME']='/talatrade-final/api/v1/index.php'; $_SERVER['REQUEST_URI']='/talatrade-final/api/v1/products?limit=5'; ok(api_route()==='/products','Clean URL route');
$_SERVER['REQUEST_URI']='/talatrade-final/api/v1/index.php/products'; ok(api_route()==='/products','Path info route');
$p=api_product(['productID'=>'1','productname'=>'Rice','category'=>'Food','price'=>'12.30','stockquantity'=>'8','img'=>'rice.jpg']); ok($p['id']===1&&$p['price']==='12.30'&&$p['stock']===8,'Product mapping');
echo "PASS: JWT signature, tampering, expiration, issuer/audience, claims, session binding, account stamp, routing and product mapping.\n";
