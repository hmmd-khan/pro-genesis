<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require __DIR__.'/../app/bootstrap.php';
function check(bool $condition,string $why='Unexpected migration state'):void{if(!$condition)throw new RuntimeException($why);}
function qaSetupPassword(): string {
 check(PHP_OS_FAMILY==='Windows','This masked MySQL password prompt requires Windows.');
 $ps=<<<'PS'
$ErrorActionPreference='Stop'
Add-Type -AssemblyName System.Windows.Forms
Add-Type -AssemblyName System.Drawing
$f=New-Object Windows.Forms.Form
$f.Text='ProGenesis V3 migration - MySQL setup password'
$f.ClientSize=New-Object Drawing.Size(465,160)
$f.StartPosition='CenterScreen'; $f.TopMost=$true; $f.FormBorderStyle='FixedDialog'; $f.MaximizeBox=$false; $f.MinimizeBox=$false
$l=New-Object Windows.Forms.Label; $l.Text='Enter the MySQL setup account password (not the website admin password).'; $l.Location=New-Object Drawing.Point(12,12); $l.Size=New-Object Drawing.Size(440,48); $f.Controls.Add($l)
$t=New-Object Windows.Forms.TextBox; $t.Location=New-Object Drawing.Point(12,64); $t.Width=435; $t.UseSystemPasswordChar=$true; $f.Controls.Add($t)
$b=New-Object Windows.Forms.Button; $b.Text='Continue'; $b.Location=New-Object Drawing.Point(250,108); $b.Size=New-Object Drawing.Size(100,32); $b.DialogResult=[Windows.Forms.DialogResult]::OK; $f.Controls.Add($b); $f.AcceptButton=$b
$c=New-Object Windows.Forms.Button; $c.Text='Cancel'; $c.Location=New-Object Drawing.Point(355,108); $c.Size=New-Object Drawing.Size(92,32); $c.DialogResult=[Windows.Forms.DialogResult]::Cancel; $f.Controls.Add($c); $f.CancelButton=$c
$f.Add_Shown({$t.Focus()})
try { if($f.ShowDialog() -eq [Windows.Forms.DialogResult]::OK){[Console]::Out.Write('OK:'+ [Convert]::ToBase64String([Text.Encoding]::UTF8.GetBytes($t.Text)))}else{[Console]::Out.Write('CANCEL')} } finally {$t.Clear();$f.Dispose()}
PS;
 // PowerShell EncodedCommand uses UTF-16LE; the script above is ASCII.
 $utf16='';for($i=0;$i<strlen($ps);$i++)$utf16.=$ps[$i]."\0";
 $exe=(getenv('SystemRoot')?:'C:\\Windows').'\\System32\\WindowsPowerShell\\v1.0\\powershell.exe';
 $proc=proc_open([$exe,'-NoLogo','-NoProfile','-STA','-EncodedCommand',base64_encode($utf16)],[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes,null,null,['bypass_shell'=>true]);
 check(is_resource($proc),'Could not open masked setup password dialog.');fclose($pipes[0]);$out=stream_get_contents($pipes[1]);fclose($pipes[1]);$ignored=stream_get_contents($pipes[2]);fclose($pipes[2]);$rc=proc_close($proc);unset($ignored);
 check($rc===0&&is_string($out)&&str_starts_with($out,'OK:'),'Setup password prompt cancelled or unavailable; no database provisioning attempted.');$pw=base64_decode(substr($out,3),true);unset($out);check(is_string($pw),'Password dialog returned invalid data.');return $pw;
}

function columns(PDO $p,string $table):array {
    $q=$p->prepare('SELECT COLUMN_NAME,COLUMN_TYPE,IS_NULLABLE,COLUMN_DEFAULT FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=?');$q->execute([$table]);$out=[];foreach($q->fetchAll() as $r)$out[$r['COLUMN_NAME']]=$r;return $out;
}
function checks(PDO $p,string $table):array {
    $q=$p->prepare("SELECT tc.CONSTRAINT_NAME,cc.CHECK_CLAUSE FROM information_schema.TABLE_CONSTRAINTS tc JOIN information_schema.CHECK_CONSTRAINTS cc ON cc.CONSTRAINT_SCHEMA=tc.CONSTRAINT_SCHEMA AND cc.CONSTRAINT_NAME=tc.CONSTRAINT_NAME WHERE tc.TABLE_SCHEMA=DATABASE() AND tc.TABLE_NAME=? AND tc.CONSTRAINT_TYPE='CHECK'");$q->execute([$table]);$out=[];foreach($q->fetchAll() as $r)$out[$r['CONSTRAINT_NAME']]=strtolower(preg_replace('/[\s`()]/','',$r['CHECK_CLAUSE']));return $out;
}
function ident(string $s):string {check((bool)preg_match('/^[A-Za-z0-9_]+$/D',$s),'Unexpected constraint identifier; stop and inspect.');return '`'.$s.'`';}
function ddl(PDO $p,string $sql,string $label):void {$p->exec($sql);echo "OK - $label\n";}
$stage='preflight';
try {
    echo "ProGenesis V3 migration - existing data retained\nStop START-WEBSITE.bat before continuing. Back up the database and backend folder first.\n";
    $socket=@stream_socket_client('tcp://127.0.0.1:8000',$errno,$errstr,0.5);if(is_resource($socket)){fclose($socket);throw new RuntimeException('Port 8000 is running. Stop your website first.');}
    check(extension_loaded('pdo_mysql'),'Enable pdo_mysql in your existing PHP installation.');
    $c=config();$dsn=$c['dsn']??'';check(is_string($dsn)&&str_starts_with($dsn,'mysql:'),'Expected MySQL configuration.');
    $parts=[];foreach(explode(';',substr($dsn,6)) as $part){if($part==='')continue;check(str_contains($part,'='),'Invalid DSN');[$k,$v]=explode('=',$part,2);check(in_array($k,['host','port','dbname','charset'],true)&&!isset($parts[$k]),'Unexpected DSN option.');$parts[$k]=$v;}
    check(in_array($parts['host']??null,['127.0.0.1','localhost'],true)&&($parts['dbname']??null)==='progenesis_round2'&&(!isset($parts['port'])||ctype_digit($parts['port'])),'Refusing non-local or unexpected database. Expected progenesis_round2.');
    $port=(int)($parts['port']??3306);check($port>=1&&$port<=65535,'Invalid MySQL port.');
    echo "Target: local MySQL / progenesis_round2\nType BACKUP to confirm you backed up the existing project and database: ";check(trim((string)fgets(STDIN))==='BACKUP','Migration cancelled. No changes made.');
    echo 'MySQL setup username [root]: ';$user=trim((string)fgets(STDIN))?:'root';check($user!==($c['username']??null),'Use a separate setup account, not the website account.');
    $password=qaSetupPassword();try{$pdo=new PDO('mysql:host='.$parts['host'].';port='.$port.';dbname='.$parts['dbname'].';charset=utf8mb4',$user,$password,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,PDO::ATTR_EMULATE_PREPARES=>false]);}finally{unset($password);}
    check($pdo->query('SELECT DATABASE()')->fetchColumn()==='progenesis_round2','Target verification failed.');$pdo->exec("SET time_zone = '+00:00'");
    $tables=$pdo->query('SHOW FULL TABLES')->fetchAll(PDO::FETCH_NUM);$names=[];foreach($tables as $t){check($t[1]==='BASE TABLE','Unexpected view; migration refused.');$names[]=$t[0];}sort($names);check($names===['admins','competition_settings','login_limits','scores','submissions','teams'],'Unexpected table layout. Migration refused.');
    check(!$pdo->query('SHOW TRIGGERS')->fetchAll(),'Unexpected triggers; migration refused.');
    $s=settings($pdo);check(is_array($s)&&phase($s,now_db($pdo))!=='open','Cannot migrate an active competition.');
    $before=[];foreach($names as $t)$before[$t]=(int)$pdo->query('SELECT COUNT(*) FROM '.ident($t))->fetchColumn();
    // Preflight all three tables before making any DDL changes. MySQL commits each ALTER separately.
    $scores=columns($pdo,'scores');$scoreChecks=checks($pdo,'scores');$old=[];$new=[];
    foreach($scoreChecks as $name=>$clause){if(in_array($clause,['round1between0and70','round2between0and30'],true))$old[$name]=$clause;elseif(in_array($clause,['round1>=0','round2>=0'],true))$new[$name]=$clause;else throw new RuntimeException('Unexpected score constraint; migration refused.');}
    $scoreOld=count($old)===2&&count($new)===0&&count(array_unique($old))===2&&($scores['round1']['COLUMN_TYPE']??'')==='decimal(5,2)'&&($scores['round2']['COLUMN_TYPE']??'')==='decimal(5,2)';
    $scoreNew=count($old)===0&&count($new)===2&&count(array_unique($new))===2&&($scores['round1']['COLUMN_TYPE']??'')==='decimal(8,2)'&&($scores['round2']['COLUMN_TYPE']??'')==='decimal(8,2)';
    check($scoreOld||$scoreNew,'Unexpected score schema. Migration refused.');
    $sub=columns($pdo,'submissions');$subChecks=checks($pdo,'submissions');$subOld=!isset($sub['declaration'])&&count($subChecks)===0;$subNew=isset($sub['declaration'])&&$sub['declaration']['IS_NULLABLE']==='YES'&&count($subChecks)===1&&isset($subChecks['pg_declaration_valid'])&&$subChecks['pg_declaration_valid']==='declarationisnullordeclaration=1';check($subOld||$subNew,'Unexpected declaration schema. Migration refused.');
    $settings=columns($pdo,'competition_settings');$setChecks=checks($pdo,'competition_settings');$setCount=count(array_intersect(['include_previous','onsite_max','previous_max'],array_keys($settings)));$setOld=$setCount===0&&count($setChecks)===0;$setNew=$setCount===3&&isset($setChecks['pg_scoring_valid'])&&($settings['onsite_max']['COLUMN_TYPE']??'')==='decimal(8,2)'&&($settings['previous_max']['COLUMN_TYPE']??'')==='decimal(8,2)';check($setOld||$setNew,'Unexpected scoring-settings schema. Migration refused.');
    echo "Preflight passed. No participant records will be deleted or replaced.\n";
    $stage='score column upgrade';if($scoreOld){$drops=[];foreach($old as $name=>$clause)$drops[]='DROP CHECK '.ident($name);ddl($pdo,'ALTER TABLE scores '.implode(', ',$drops).', MODIFY round1 DECIMAL(8,2) NULL, MODIFY round2 DECIMAL(8,2) NULL, ADD CONSTRAINT pg_round1_nonnegative CHECK (round1>=0), ADD CONSTRAINT pg_round2_nonnegative CHECK (round2>=0)','Score ranges upgraded');}else echo "OK - Score ranges already upgraded\n";
    $stage='declaration column upgrade';if($subOld)ddl($pdo,'ALTER TABLE submissions ADD COLUMN declaration TINYINT(1) NULL DEFAULT NULL, ADD CONSTRAINT pg_declaration_valid CHECK (declaration IS NULL OR declaration=1)','Declaration column added; historic consent remains unknown');else echo "OK - Declaration column already upgraded\n";
    $stage='scoring settings upgrade';if($setOld)ddl($pdo,'ALTER TABLE competition_settings ADD COLUMN include_previous TINYINT(1) NOT NULL DEFAULT 1, ADD COLUMN onsite_max DECIMAL(8,2) NOT NULL DEFAULT 30.00, ADD COLUMN previous_max DECIMAL(8,2) NULL DEFAULT 70.00, ADD CONSTRAINT pg_scoring_valid CHECK (include_previous IN (0,1) AND onsite_max>0 AND ((include_previous=0 AND previous_max IS NULL) OR (include_previous=1 AND previous_max IS NOT NULL AND previous_max>0)))','Configurable scoring added; prior 70/30 settings preserved until changed by admin');else echo "OK - Scoring settings already upgraded\n";
    $stage='verification';foreach($names as $t)check((int)$pdo->query('SELECT COUNT(*) FROM '.ident($t))->fetchColumn()===$before[$t],'Row count changed; inspect before starting website.');
    $after=scoring_settings(settings($pdo));$app=db();check($app->query('SELECT DATABASE()')->fetchColumn()==='progenesis_round2','Website account target mismatch.');scoring_settings(settings($app));$app->query('SELECT declaration FROM submissions LIMIT 0');$app->query('SELECT round1,round2 FROM scores LIMIT 0');
    echo "SUCCESS - V3 database upgrade verified. All six table row counts unchanged.\nCurrent maximums: onsite {$after['onsite_max']}; previous ".($after['include_previous']?$after['previous_max']:'disabled').".\nNow start your website and run the full QA suite.\n";
}catch(Throwable $e){$code=$e instanceof PDOException?(int)($e->errorInfo[1]??0):0;fwrite(STDERR,"Migration stopped at $stage. ".($e instanceof PDOException?"MySQL error $code (details suppressed).":$e->getMessage())."\nDo not start the website after a partial migration; correct the issue and rerun or restore the backup.\n");exit(1);}
