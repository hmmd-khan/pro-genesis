<?php
declare(strict_types=1);
// Local QA router. Keep in backend root, OUTSIDE public. PHP development server only.
$public = realpath(__DIR__ . DIRECTORY_SEPARATOR . 'public');
$path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
$path = is_string($path) ? rawurldecode($path) : '';
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: no-referrer');
header('X-Frame-Options: DENY');
header("Content-Security-Policy: default-src 'self'; script-src 'self'; style-src 'self' 'unsafe-inline'; img-src 'self' data:; media-src 'self'; connect-src 'self'; font-src 'self'; object-src 'none'; base-uri 'none'; frame-ancestors 'none'; form-action 'self'");
function reject(int $code): never { http_response_code($code); header('Content-Type: text/plain; charset=utf-8'); echo $code === 404 ? 'Not found' : 'Method not allowed'; exit; }
if ($public === false || str_contains($path, '\\') || preg_match('/[\x00-\x1f\x7f]/', $path)) reject(404);
if ($path === '/') $path = '/index.html';
$allowed = ['/index.html','/style.css','/app.js','/assets/logo.png','/assets/wordmark.png','/assets/sample.mp4','/assets/sample.webm','/assets/hero-title.svg','/assets/arena-title.svg','/assets/rankings-title.svg','/assets/admin-title.svg','/api.php','/admin-api.php'];
if (!in_array($path,$allowed,true)) reject(404);
$file = realpath($public . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR,ltrim($path,'/')));
$prefix = $public . DIRECTORY_SEPARATOR;
if ($file === false || !is_file($file) || !str_starts_with(PHP_OS_FAMILY === 'Windows' ? strtolower($file) : $file, PHP_OS_FAMILY === 'Windows' ? strtolower($prefix) : $prefix)) reject(404);
if ($path === '/api.php' || $path === '/admin-api.php') { require $file; return true; }
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
if (!in_array($method,['GET','HEAD'],true)) {header('Allow: GET, HEAD'); reject(405);}
$types = ['html'=>'text/html; charset=utf-8','css'=>'text/css; charset=utf-8','js'=>'application/javascript; charset=utf-8','png'=>'image/png','svg'=>'image/svg+xml','mp4'=>'video/mp4','webm'=>'video/webm'];
header('Content-Type: '.$types[pathinfo($file, PATHINFO_EXTENSION)]);
header('Cache-Control: no-cache');
$size = filesize($file);
$start = 0; $end = $size - 1;
if (in_array($path,['/assets/sample.mp4','/assets/sample.webm'],true)) {
 header('Accept-Ranges: bytes');
 if (isset($_SERVER['HTTP_RANGE'])) {
  if (!preg_match('/^bytes=(\d*)-(\d*)$/D', $_SERVER['HTTP_RANGE'], $m) || ($m[1]==='' && $m[2]==='')) {http_response_code(416);header("Content-Range: bytes */$size");exit;}
  if ($m[1]==='') {$suffix=(int)$m[2];$start=max(0,$size-$suffix);} else {$start=(int)$m[1];if($m[2]!=='')$end=min($end,(int)$m[2]);}
  if ($start>$end || $start>=$size) {http_response_code(416);header("Content-Range: bytes */$size");exit;}
  http_response_code(206);header("Content-Range: bytes $start-$end/$size");
 }
}
$length=max(0,$end-$start+1);header('Content-Length: '.$length);
if ($method==='HEAD') exit;
$fp=fopen($file,'rb');if($fp===false)exit;
fseek($fp,$start);while($length>0&&!feof($fp)){ $chunk=fread($fp,min(65536,$length));if($chunk===false||$chunk==='')break;echo $chunk;$length-=strlen($chunk); }fclose($fp);return true;
