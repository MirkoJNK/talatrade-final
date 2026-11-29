<?php
// Deliberately limited JWT profile: HS256, fixed issuer/audience, 15-minute lifetime.
const JWT_TTL = 900;
const JWT_ISSUER = 'talatrade';
const JWT_AUDIENCE = 'talatrade-api-v1';
function jwt_key_path(): string {
    // Standard XAMPP installation: C:\xampp\talatrade-jwt.key (outside htdocs).
    return dirname(__DIR__, 3).DIRECTORY_SEPARATOR.'talatrade-jwt.key';
}
function jwt_key(): string {
    $hex = getenv('TALATRADE_JWT_SECRET');
    if ($hex === false || $hex === '') {
        $path = jwt_key_path();
        $hex = is_file($path) ? trim((string)file_get_contents($path)) : '';
    }
    if (!preg_match('/^[a-fA-F0-9]{64}$/D', $hex)) throw new RuntimeException('JWT key not configured.');
    return hex2bin($hex);
}
function jwt_b64(string $bytes): string { return rtrim(strtr(base64_encode($bytes), '+/', '-_'), '='); }
function jwt_unb64(string $s): string {
    if ($s === '' || !preg_match('/^[A-Za-z0-9_-]+$/D', $s) || strlen($s)%4===1) throw new DomainException('Invalid token.');
    $v = base64_decode(strtr($s, '-_', '+/'), true);
    if ($v === false || jwt_b64($v) !== $s) throw new DomainException('Invalid token.');
    return $v;
}
function jwt_encode(array $claims, string $key): string {
    $h=jwt_b64('{"alg":"HS256","typ":"JWT"}');
    $p=jwt_b64(json_encode($claims, JSON_THROW_ON_ERROR));
    return "$h.$p.".jwt_b64(hash_hmac('sha256', "$h.$p", $key, true));
}
function jwt_account_stamp(array $user, string $key): string {
    return hash_hmac('sha256', 'account:'.$user['userID'].':'.$user['roleID'].':'.$user['password'], $key);
}
function jwt_issue(array $user, string $key, ?int $now=null, ?string $sessionId=null): string {
    $now ??= time();
    $claims=['iss'=>JWT_ISSUER,'aud'=>JWT_AUDIENCE,'sub'=>(string)$user['userID'], 'role'=>(int)$user['roleID'], 'iat'=>$now,'exp'=>$now+JWT_TTL,'jti'=>bin2hex(random_bytes(16)), 'ver'=>jwt_account_stamp($user,$key)];
    if ($sessionId!==null) $claims['sid']=hash_hmac('sha256','session:'.$sessionId,$key);
    return jwt_encode($claims,$key);
}
function jwt_verify(string $token, string $key, ?int $now=null): array {
    $now ??= time();
    if (strlen($token)>4096 || substr_count($token,'.')!==2) throw new DomainException('Invalid token.');
    [$h,$p,$s]=explode('.',$token);
    // Exact algorithm profile; no untrusted algorithm negotiation.
    if (jwt_unb64($h)!=='{"alg":"HS256","typ":"JWT"}' || !hash_equals(hash_hmac('sha256',"$h.$p",$key,true),jwt_unb64($s))) throw new DomainException('Invalid token.');
    try { $c=json_decode(jwt_unb64($p),true,16,JSON_THROW_ON_ERROR); } catch (JsonException $e) { throw new DomainException('Invalid token.'); }
    if (!is_array($c) || ($c['iss']??null)!==JWT_ISSUER || ($c['aud']??null)!==JWT_AUDIENCE || !is_string($c['sub']??null) || !preg_match('/^[1-9][0-9]{0,9}$/D',$c['sub']) || (int)$c['sub']>2147483647 || !in_array($c['role']??null,[1,2],true) || !is_int($c['iat']??null) || !is_int($c['exp']??null) || $c['iat']>$now || $c['exp']<=$now || $c['exp']-$c['iat']!==JWT_TTL || !is_string($c['jti']??null) || !preg_match('/^[a-f0-9]{32}$/D',$c['jti']) || !is_string($c['ver']??null) || !preg_match('/^[a-f0-9]{64}$/D',$c['ver']) || (array_key_exists('sid',$c) && (!is_string($c['sid']) || !preg_match('/^[a-f0-9]{64}$/D',$c['sid'])))) throw new DomainException('Invalid or expired token.');
    return $c;
}
