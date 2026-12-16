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
// Fixed-point cents: no floating point comparison or arithmetic for marks.
const MARK_LIMIT = '999999.99';
function mark_cents(mixed $v): int {
    if ((!is_string($v) && !is_int($v) && !is_float($v)) || !preg_match('/^\d{1,6}(?:\.\d{1,2})?$/D',(string)$v)) throw new InputError('Marks must be non-negative numbers with at most six whole digits and two decimal places.');
    $parts=explode('.',(string)$v,2);
    return (int)$parts[0]*100+(int)str_pad($parts[1]??'',2,'0');
}
function cents_value(int $n): string {return intdiv($n,100).'.'.str_pad((string)($n%100),2,'0',STR_PAD_LEFT);}
function score_value(mixed $v,mixed $max): string {
    $n=mark_cents($v);if($n>mark_cents($max))throw new InputError('Marks must be between 0 and '.$max.', with up to two decimal places.');return cents_value($n);
}
function maximum_value(mixed $v): string {
    $n=mark_cents($v);if($n===0)throw new InputError('Maximum marks must be greater than zero.');return cents_value($n);
}
function scoring_settings(array $s): array {
    foreach(['include_previous','onsite_max','previous_max'] as $key)if(!array_key_exists($key,$s))throw new HttpError(503,'Backend V3 database migration required. Contact the organiser.');
    return ['include_previous'=>(bool)$s['include_previous'],'onsite_max'=>(string)$s['onsite_max'],'previous_max'=>$s['previous_max']===null?null:(string)$s['previous_max']];
}
function capabilities(): array {return ['submission_declaration'=>true,'results_csv_export'=>true];}
function complete_score_sql(array $s): string {return 's.round2 IS NOT NULL'.(scoring_settings($s)['include_previous']?' AND s.round1 IS NOT NULL':'');}
function total_sql(array $s): string {return scoring_settings($s)['include_previous']?'(s.round1+s.round2)':'s.round2';}
function rankings(PDO $pdo,?array $s=null): array {
    $s??=settings($pdo);
    $prior=scoring_settings($s)['include_previous']?'s.round1':'NULL AS round1';
    $rows=$pdo->query('SELECT t.team_name,'.$prior.',s.round2,'.total_sql($s).' AS total FROM scores s JOIN teams t ON t.id=s.team_id WHERE '.complete_score_sql($s).' ORDER BY total DESC,t.team_name ASC,t.id ASC')->fetchAll();
    $prev=null; $rank=0;
    foreach($rows as $i=>&$r) { $total=(string)$r['total'];if ($prev!==$total) $rank=$i+1; $prev=$total; $r['rank']=$rank; }
    unset($r);return $rows;
}
function declaration_required(mixed $v): void {if($v!==true)throw new InputError('Confirm the own-work and no-AI declaration before submitting.');}
function history_rows(array $rows): array {
    foreach($rows as $i=>&$r){$r['submitted_at']=iso($r['submitted_at']);$r['current']=$i===0;$r['declaration']=$r['declaration']===null?null:(bool)$r['declaration'];}unset($r);return $rows;
}
// Prefix spreadsheet formula starters (including whitespace/control-prefixed values).
function csv_safe_text(string $v): string {return preg_match('/^[\x00-\x20\x7f]*[=+\-@＝＋－＠]|^[\t\r\n]/u',$v)?"'".$v:$v;}
function result_csv(array $rows,array $s): string {
    $c=scoring_settings($s);$fp=fopen('php://temp','w+b');if(!$fp)throw new RuntimeException('CSV buffer unavailable.');
    $max=cents_value(mark_cents($c['onsite_max'])+($c['include_previous']?mark_cents($c['previous_max']):0));
    $header=['rank','team_name'];if($c['include_previous'])$header[]='previous_marks';array_push($header,'onsite_marks','total','maximum');
    try {fputcsv($fp,$header,',','"','',"\r\n");foreach($rows as $r){$line=[(int)$r['rank'],csv_safe_text((string)$r['team_name'])];if($c['include_previous'])$line[]=$r['round1'];array_push($line,$r['round2'],$r['total'],$max);fputcsv($fp,$line,',','"','',"\r\n");}rewind($fp);return "\xEF\xBB\xBF".stream_get_contents($fp);}finally{fclose($fp);}
}
