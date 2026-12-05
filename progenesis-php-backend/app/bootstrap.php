<?php
declare(strict_types=1);
date_default_timezone_set('UTC');
function config(): array {
    static $config;
    if ($config===null) {
        $file=__DIR__.'/config.local.php';
        if (!is_file($file)) throw new RuntimeException('Create config.local.php from config.example.php.');
        $config=require $file;
    }
    return $config;
}
function db(): PDO {
    static $pdo;
    if (!$pdo) {
        $c = config();
        $pdo = new PDO($c['dsn'], $c['username'], $c['password'], [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC, PDO::ATTR_EMULATE_PREPARES=>false]);
        $pdo->exec("SET time_zone = '+00:00'");
    }
    return $pdo;
}
class InputError extends RuntimeException {}
class HttpError extends RuntimeException {
    public function __construct(public readonly int $status,string $message){parent::__construct($message);}
}
function session_boot(string $role='team'): void {
    ini_set('session.use_strict_mode','1');
    ini_set('session.use_only_cookies','1');
    ini_set('session.gc_maxlifetime','86400');
    session_name($role==='admin'?'PGADMIN':'PGTEAM');
    $secure=!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS']!=='off';
    if(is_file(__DIR__.'/config.local.php')) $secure=$secure||(bool)(config()['secure_cookies']??false);
    session_set_cookie_params(['httponly'=>true,'secure'=>$secure,'samesite'=>'Strict','path'=>'/']);
    session_start();
    $timeout=$role==='admin'?1800:86400;
    if(isset($_SESSION['last_activity']) && time()-$_SESSION['last_activity']>$timeout){$_SESSION=[];session_regenerate_id(true);}
    $_SESSION['last_activity']=time();
    $_SESSION['csrf']??=bin2hex(random_bytes(32));
    header('Cache-Control: no-store');
    header('X-Content-Type-Options: nosniff');
    header('Referrer-Policy: no-referrer');
}
function rotate_session(): void {
    session_regenerate_id(true);
    $_SESSION['csrf']=bin2hex(random_bytes(32));
}
function login_limit(PDO $pdo,string $scope): void {
    // Use REMOTE_ADDR only; configure trusted proxies at web server level.
    $key=hash('sha256',$_SERVER['REMOTE_ADDR']??'unknown');
    $max=$scope==='admin'?10:120;
    $allowed=transaction($pdo,function()use($pdo,$scope,$key,$max){
        $now=now_db($pdo);
        $q=$pdo->prepare('INSERT INTO login_limits(scope,client_key,window_started,attempts) VALUES(?,?,?,0) ON DUPLICATE KEY UPDATE attempts=attempts');
        $q->execute([$scope,$key,$now]);
        $q=$pdo->prepare('SELECT attempts,TIMESTAMPDIFF(SECOND,window_started,UTC_TIMESTAMP(6)) AS elapsed FROM login_limits WHERE scope=? AND client_key=? FOR UPDATE');
        $q->execute([$scope,$key]);$r=$q->fetch();
        if((int)$r['elapsed']>=300){$pdo->prepare('UPDATE login_limits SET window_started=UTC_TIMESTAMP(6),attempts=1 WHERE scope=? AND client_key=?')->execute([$scope,$key]);return true;}
        if((int)$r['attempts'] >= $max)return false;
        $pdo->prepare('UPDATE login_limits SET attempts=attempts+1 WHERE scope=? AND client_key=?')->execute([$scope,$key]);return true;
    });
    if(!$allowed)throw new HttpError(429,'Too many login attempts. Try again later or contact an organiser.');
}
function csrf(string $token): void {
    if (!hash_equals($_SESSION['csrf'] ?? '', $token) || $token === '') throw new HttpError(403,'Invalid session token. Refresh and retry.');
}
function h(mixed $v): string { return htmlspecialchars((string)$v, ENT_QUOTES|ENT_SUBSTITUTE, 'UTF-8'); }
function name_value(mixed $s): string {
    if (!is_string($s)) throw new InputError('Name is required.');
    $s = trim($s);
    if ($s === '' || strlen($s)>120 || preg_match('/[\x00-\x1f\x7f]/', $s) || !preg_match('//u',$s)) throw new InputError('Invalid name (maximum 120 bytes).');
    return $s;
}
function drive_url(mixed $value): string {
    if (!is_string($value)) throw new InputError('Enter a Google Drive folder URL.');
    $value=trim($value);
    if (strlen($value)>512 || !preg_match('~^https://drive\.google\.com/drive/(?:u/[0-9]+/)?folders/[A-Za-z0-9_-]+(?:\?[A-Za-z0-9_=&.%+\~-]*)?$~D', $value)) throw new InputError('Enter a valid HTTPS Google Drive folder link.');
    return $value;
}
function settings(PDO $pdo, bool $lock=false): array {
    return $pdo->query('SELECT * FROM competition_settings WHERE id=1'.($lock?' FOR UPDATE':''))->fetch();
}
function now_db(PDO $pdo): string { return $pdo->query('SELECT UTC_TIMESTAMP(6)')->fetchColumn(); }
function phase(array $s,string $now): string {
    if (!$s['started_at']) return 'waiting';
    return $now < $s['deadline_at'] ? 'open' : 'closed';
}
function iso(?string $s): ?string { return $s === null ? null : str_replace(' ','T',$s).'Z'; }
function transaction(PDO $pdo, callable $fn): mixed {
    $pdo->beginTransaction();
    try { $result=$fn(); $pdo->commit(); return $result; }
    catch(Throwable $e) { if($pdo->inTransaction()) $pdo->rollBack(); throw $e; }
}
function score_value(mixed $v,int $max): string {
    if ((!is_string($v) && !is_int($v) && !is_float($v)) || !preg_match('/^\d{1,2}(?:\.\d{1,2})?$/D',(string)$v) || (float)$v>$max) throw new InputError("Marks must be between 0 and $max, with up to two decimal places.");
    return number_format((float)$v,2,'.','');
}
function rankings(PDO $pdo): array {
    $rows=$pdo->query('SELECT t.team_name,s.round1,s.round2,(s.round1+s.round2) AS total FROM scores s JOIN teams t ON t.id=s.team_id WHERE s.round1 IS NOT NULL AND s.round2 IS NOT NULL ORDER BY total DESC,t.team_name ASC')->fetchAll();
    $prev=null; $rank=0;
    foreach($rows as $i=>&$r) { if ($prev!==$r['total']) $rank=$i+1; $prev=$r['total']; $r['rank']=$rank; }
    return $rows;
}
