<?php
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once __DIR__.'/../includes/jwt.php';
$path=jwt_key_path();
if (is_file($path)) {
    try { jwt_key(); } catch (Throwable $e) { fwrite(STDERR,"Existing key invalid; check $path manually.\n"); exit(1); }
    echo "JWT key already configured: $path\n"; exit;
}
umask(0077);
$f=@fopen($path,'x');
if (!$f) { fwrite(STDERR,"Cannot create key at $path. Check directory permissions.\n"); exit(1); }
$hex=bin2hex(random_bytes(32));
if (fwrite($f,$hex)!==64) { fclose($f); unlink($path); fwrite(STDERR,"Could not write key.\n"); exit(1); }
fclose($f);
@chmod($path,0600);
echo "JWT key created outside the project: $path\n";
