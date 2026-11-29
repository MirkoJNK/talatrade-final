<?php
require_once __DIR__.'/database.php';
require_once __DIR__.'/jwt.php';
require_once __DIR__.'/auth.php';
require_once __DIR__.'/orders.php';
class ApiError extends RuntimeException {
    public function __construct(public int $status, public string $errorCode, string $message) { parent::__construct($message); }
}
function api_error(int $status,string $code,string $message): never { throw new ApiError($status,$code,$message); }
function api_json(mixed $data,int $status=200): never {
    http_response_code($status);
    echo json_encode($data, JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE | JSON_UNESCAPED_SLASHES);
    exit;
}
function api_method(string $actual,string ...$allowed): void {
    if (!in_array($actual,$allowed,true)) { header('Allow: '.implode(', ',$allowed)); api_error(405,'method_not_allowed','HTTP method not allowed.'); }
}
function api_body(): array {
    if (!preg_match('~^application/json(?:\s*;|$)~i',$_SERVER['CONTENT_TYPE']??'')) api_error(415,'unsupported_media_type','Use application/json.');
    $raw=file_get_contents('php://input',false,null,0,65537);
    if ($raw===false || strlen($raw)>65536) api_error(413,'body_too_large','Request body is too large.');
    try { $obj=json_decode($raw,false,16,JSON_THROW_ON_ERROR); } catch (JsonException $e) { api_error(400,'invalid_json','Malformed JSON.'); }
    if (!$obj instanceof stdClass) api_error(400,'invalid_json','Expected a JSON object.');
    return (array)$obj;
}
function api_user(mysqli $db,int $id): ?array {
    $s=$db->prepare('SELECT userID,roleID,password FROM users WHERE userID=?'); $s->bind_param('i',$id); $s->execute();
    $u=$s->get_result()->fetch_assoc();
    return $u && in_array((int)$u['roleID'],[1,2],true) ? $u : null;
}
function api_identity(array $u): array { return ['user_id'=>(int)$u['userID'],'role'=>(int)$u['roleID']===1?'admin':'customer']; }
function api_token_reply(array $u,?string $sid=null): never {
    api_json(['access_token'=>jwt_issue($u,jwt_key(),null,$sid),'token_type'=>'Bearer','expires_in'=>JWT_TTL,'user'=>api_identity($u)]);
}
function api_claims(): array {
    $auth=$_SERVER['HTTP_AUTHORIZATION']??$_SERVER['REDIRECT_HTTP_AUTHORIZATION']??'';
    if ($auth==='' && function_exists('getallheaders')) foreach (getallheaders() as $k=>$v) if (strcasecmp($k,'Authorization')===0) { $auth=$v; break; }
    if (!is_string($auth) || !preg_match('/^Bearer ([A-Za-z0-9_.-]+)$/iD',$auth,$m)) api_error(401,'unauthorized','A Bearer token is required.');
    $key=jwt_key();
    try { $c=jwt_verify($m[1],$key); } catch (DomainException $e) { api_error(401,'invalid_token','Invalid or expired token.'); }
    if (isset($c['sid'])) {
        start_app_session();
        $valid=(int)($_SESSION['userID']??0)===(int)$c['sub'] && hash_equals(hash_hmac('sha256','session:'.session_id(),$key),$c['sid']);
        session_write_close();
        if (!$valid) api_error(401,'invalid_token','The browser session has ended.');
    }
    return $c;
}
function api_db(): mysqli { try { return connect_database(); } catch (Throwable $e) { api_error(503,'database_unavailable','Database unavailable.'); } }
function api_actor(mysqli $db,array $c): array {
    $u=api_user($db,(int)$c['sub']);
    if (!$u || (int)$u['roleID']!==$c['role'] || !hash_equals(jwt_account_stamp($u,jwt_key()),$c['ver'])) api_error(401,'invalid_token','Account credentials or role changed.');
    return $u;
}
function api_query_string(string $name,int $max=100): string {
    $v=$_GET[$name]??'';
    if (!is_string($v) || strlen($v)>$max) api_error(400,'invalid_parameter','Invalid '.$name.' parameter.');
    return trim($v);
}
function api_page(): array {
    $limit=api_query_string('limit',3); $offset=api_query_string('offset',9);
    if ($limit==='') $limit='100'; if ($offset==='') $offset='0';
    if (!ctype_digit($limit)||!ctype_digit($offset)||(int)$limit<1||(int)$limit>100||(int)$offset>1000000) api_error(400,'invalid_parameter','Invalid pagination.');
    return [(int)$limit,(int)$offset];
}
function api_id(string $value): int { try { return positive_int($value); } catch (DomainException $e) { api_error(400,'invalid_id','Invalid resource ID.'); } }
function api_product(array $r): array { return ['id'=>(int)$r['productID'],'name'=>(string)$r['productname'],'category'=>(string)$r['category'],'price'=>(string)$r['price'],'currency'=>'PHP','stock'=>(int)$r['stockquantity'],'image'=>(string)$r['img']]; }
function api_order(array $r): array { return ['id'=>(int)$r['orderID'],'user_id'=>(int)$r['userID'],'created_at'=>$r['orderdatetime'],'total'=>$r['totalamount'],'currency'=>'PHP','status'=>$r['status'],'completed_at'=>$r['completeddatetime'],'payment_method'=>$r['paymentmethod'],'discount_id'=>$r['discountID']===null?null:(int)$r['discountID']]; }
function api_order_row(mysqli $db,int $id,array $actor): array {
    $s=$db->prepare('SELECT * FROM orders WHERE orderID=? AND (?=1 OR userID=?)'); $role=(int)$actor['roleID']; $uid=(int)$actor['userID']; $s->bind_param('iii',$id,$role,$uid); $s->execute();
    $r=$s->get_result()->fetch_assoc(); if (!$r) api_error(404,'not_found','Order not found.'); return $r;
}
function api_route(): string {
    $path=parse_url($_SERVER['REQUEST_URI']??'',PHP_URL_PATH);
    $prefix=rtrim(str_replace('\\','/',dirname($_SERVER['SCRIPT_NAME']??'')),'/');
    if (!is_string($path) || !str_starts_with($path,$prefix.'/')) api_error(404,'not_found','Endpoint not found.');
    $route=substr($path,strlen($prefix));
    if (str_starts_with($route,'/index.php/')) $route=substr($route,10);
    return rtrim($route,'/');
}
function api_run(): never {
    ini_set('display_errors','0');
    header('Content-Type: application/json; charset=utf-8'); header('Cache-Control: no-store'); header('X-Content-Type-Options: nosniff');
    try {
        $route=api_route(); $method=$_SERVER['REQUEST_METHOD']??'GET';
        if ($route==='/auth/login') {
            api_method($method,'POST'); $b=api_body();
            $id=$b['user_id']??null; $password=$b['password']??null;
            if ((!is_int($id)&&!is_string($id)) || !is_string($password) || strlen($password)>72 || $password==='') api_error(400,'invalid_credentials','Provide user_id and password.');
            $id=api_id((string)$id); $db=api_db(); $u=api_user($db,$id);
            // Fixed dummy hash keeps unknown-user password verification comparable.
            $hash=$u['password']??'$2y$12$h/rikNPpMCimymw.nHm6JO3oC16NCE686QSZxf/rB0WO1bWiLkVYS';
            if (!password_verify($password,$hash)||!$u) api_error(401,'invalid_credentials','Invalid user ID or password.');
            api_token_reply($u);
        }
        if ($route==='/auth/session') {
            api_method($method,'POST'); $b=api_body(); start_app_session();
            $id=(int)($_SESSION['userID']??0); $csrf=$b['form_token']??null;
            if (!$id) api_error(401,'unauthorized','Sign in first.');
            if (!is_string($csrf)||!is_string($_SESSION['form_token']??null)||!hash_equals($_SESSION['form_token'],$csrf)) api_error(403,'forbidden','Invalid form token.');
            $sid=session_id(); session_write_close(); $db=api_db(); $u=api_user($db,$id);
            if (!$u) api_error(401,'unauthorized','Sign in first.'); api_token_reply($u,$sid);
        }
        $claims=api_claims(); $db=api_db(); $actor=api_actor($db,$claims); $role=(int)$actor['roleID']; $uid=(int)$actor['userID'];
        if ($route==='/me') { api_method($method,'GET'); api_json(['data'=>api_identity($actor)]); }
        if ($route==='/events') {
            api_method($method,'GET');
            if ($role!==1) api_error(403,'forbidden','Only administrators can view transaction events.');
            [$limit,$offset]=api_page(); $order=api_query_string('order_id',10);
            $id=$order===''?null:api_id($order);
            $pending=pending_event_count($db);
            try { $events=read_order_events($id,$limit,$offset); }
            catch (Throwable $e) { api_error(503,'event_store_unavailable','MongoDB unavailable. Orders remain in SQL; queued events can be retried.'); }
            api_json(['data'=>$events,'pending_events'=>$pending,'pagination'=>['limit'=>$limit,'offset'=>$offset]]);
        }
        if ($route==='/products') {
            api_method($method,'GET'); [$limit,$offset]=api_page(); $category=api_query_string('category'); $search=api_query_string('search');
            $pattern='%'.$search.'%';
            $s=$db->prepare("SELECT productID,productname,category,price,stockquantity,img FROM products WHERE (?=1 OR stockquantity>0) AND (?='' OR category=?) AND (?='' OR productname LIKE ? OR category LIKE ?) ORDER BY productID LIMIT ? OFFSET ?");
            $s->bind_param('isssssii',$role,$category,$category,$search,$pattern,$pattern,$limit,$offset); $s->execute();
            api_json(['data'=>array_map('api_product',$s->get_result()->fetch_all(MYSQLI_ASSOC)), 'pagination'=>['limit'=>$limit,'offset'=>$offset]]);
        }
        if (preg_match('~^/products/([0-9]+)$~D',$route,$m)) {
            api_method($method,'GET'); $id=api_id($m[1]); $s=$db->prepare('SELECT * FROM products WHERE productID=? AND (?=1 OR stockquantity>0)'); $s->bind_param('ii',$id,$role); $s->execute(); $r=$s->get_result()->fetch_assoc();
            if (!$r) api_error(404,'not_found','Product not found.'); api_json(['data'=>api_product($r)]);
        }
        if ($route==='/orders') {
            api_method($method,'GET'); [$limit,$offset]=api_page();
            $s=$db->prepare('SELECT * FROM orders WHERE (?=1 OR userID=?) ORDER BY orderID DESC LIMIT ? OFFSET ?'); $s->bind_param('iiii',$role,$uid,$limit,$offset); $s->execute();
            api_json(['data'=>array_map('api_order',$s->get_result()->fetch_all(MYSQLI_ASSOC)), 'pagination'=>['limit'=>$limit,'offset'=>$offset]]);
        }
        if (preg_match('~^/orders/([0-9]+)(/status)?$~D',$route,$m)) {
            $id=api_id($m[1]); $statusRoute=isset($m[2]); api_method($method,$statusRoute?'PATCH':'GET');
            if ($statusRoute) {
                $b=api_body(); $target=$b['status']??null;
                if (!is_string($target)||!in_array($target,['Completed','Cancelled'],true)) api_error(400,'invalid_status','Status must be Completed or Cancelled.');
                if ($role===2 && $target!=='Cancelled') api_error(403,'forbidden','Customers cannot complete orders.');
                api_order_row($db,$id,$actor);
                try { change_order_status($db,$id,$target,$role===2?$uid:null,$uid); } catch (DomainException $e) { api_error(409,'order_conflict',$e->getMessage()); }
                api_json(['data'=>api_order(api_order_row($db,$id,$actor))]);
            }
            $order=api_order(api_order_row($db,$id,$actor));
            $s=$db->prepare('SELECT orderlineID,productID,quantity,totalamount FROM orderlines WHERE orderID=? ORDER BY orderlineID'); $s->bind_param('i',$id); $s->execute();
            $order['lines']=array_map(fn($r)=>['id'=>(int)$r['orderlineID'],'product_id'=>(int)$r['productID'],'quantity'=>(int)$r['quantity'],'total'=>(string)$r['totalamount']],$s->get_result()->fetch_all(MYSQLI_ASSOC));
            api_json(['data'=>$order]);
        }
        api_error(404,'not_found','Endpoint not found.');
    } catch (ApiError $e) {
        if ($e->status===401) header('WWW-Authenticate: Bearer realm="TalaTrade"');
        api_json(['error'=>['code'=>$e->errorCode,'message'=>$e->getMessage()]],$e->status);
    } catch (Throwable $e) {
        error_log('TalaTrade API error: '.$e->getMessage());
        api_json(['error'=>['code'=>'server_error','message'=>'API operation failed. Check local configuration.']],500);
    }
}
