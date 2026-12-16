<?php
declare(strict_types=1);
require_once __DIR__.'/bootstrap.php';
function respond(array $data,int $status=200): never {
    http_response_code($status);
    echo json_encode($data,JSON_INVALID_UTF8_SUBSTITUTE|JSON_THROW_ON_ERROR);
    exit;
}
function json_input(): array {
    if(!str_starts_with(strtolower($_SERVER['CONTENT_TYPE']??''),'application/json'))throw new HttpError(415,'Send application/json.');
    $raw=file_get_contents('php://input',false,null,0,8193);
    if($raw===false||strlen($raw)>8192)throw new HttpError(413,'Request too large.');
    try{$data=json_decode($raw,true,16,JSON_THROW_ON_ERROR);}catch(JsonException $e){throw new InputError('Invalid JSON.');}
    if(!is_array($data)||array_is_list($data))throw new InputError('Expected a JSON object.');
    return $data;
}
function require_admin(PDO $pdo): int {
    if(!isset($_SESSION['admin_id']))throw new HttpError(401,'Administrator access required.');
    $q=$pdo->prepare('SELECT id FROM admins WHERE id=?');$q->execute([$_SESSION['admin_id']]);
    if(!$q->fetchColumn()){unset($_SESSION['admin_id']);throw new HttpError(401,'Administrator access required.');}
    return (int)$_SESSION['admin_id'];
}
function public_settings(PDO $pdo): array {
    $s=settings($pdo);$now=now_db($pdo);
    return ['phase'=>phase($s,$now),'server_time'=>iso($now),'start'=>iso($s['started_at']),'deadline'=>iso($s['deadline_at']),'duration_minutes'=>$s['duration_minutes']===null?null:(int)$s['duration_minutes'],'results_published'=>(bool)$s['results_published'],'scoring'=>scoring_settings($s),'capabilities'=>capabilities()];
}
function run_api(string $role,callable $handler): never {
    ini_set('display_errors','0');
    header('Content-Type: application/json; charset=utf-8');header('Cache-Control: no-store');header('X-Content-Type-Options: nosniff');
    try{
        $action=$_GET['action']??'status';if(!is_string($action))throw new InputError('Invalid action.');
        $method=$_SERVER['REQUEST_METHOD']??'GET';
        if($method==='GET'&&$action==='health')respond(['ok'=>true,'service'=>'progenesis-round2','php_ready'=>true,'pdo_mysql_available'=>in_array('mysql',PDO::getAvailableDrivers(),true)]);
        session_boot($role);
        $handler($action,$method);
        throw new HttpError(404,'Unknown endpoint.');
    }catch(HttpError $e){respond(['ok'=>false,'error'=>$e->getMessage()],$e->status);}
    catch(InputError $e){respond(['ok'=>false,'error'=>$e->getMessage()],400);}
    catch(Throwable $e){error_log((string)$e);respond(['ok'=>false,'error'=>'Server unavailable or not configured. Contact the organiser.'],500);}
}
