<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit;
require __DIR__.'/../app/bootstrap.php';
$n=0;
function check(bool $condition,string $label): void {global $n;if(!$condition)throw new RuntimeException('FAIL: '.$label);$n++;echo "PASS: $label\n";}
function reject(callable $f,string $label): void {try{$f();}catch(InputError|HttpError $e){check(true,$label);return;}check(false,$label);}
check(name_value('  Motion X  ')==='Motion X','trim name');
reject(fn()=>name_value('  '),'reject empty name');
reject(fn()=>name_value("bad\nname"),'reject control characters');
reject(fn()=>name_value(['x']),'reject array name');
reject(fn()=>name_value(str_repeat('a',121)),'reject oversized name');
check(drive_url('https://drive.google.com/drive/folders/demo123')==='https://drive.google.com/drive/folders/demo123','accept Drive folder');
check(drive_url('https://drive.google.com/drive/u/0/folders/demo123?usp=sharing')!== '', 'accept Drive account path and query');
foreach(['https://drive.google.com.evil.test/drive/folders/x','http://drive.google.com/drive/folders/x','https://drive.google.com/file/d/x','javascript:alert(1)','https://drive.google.com@evil.test/drive/folders/x'] as $url)reject(fn()=>drive_url($url),'reject '.$url);
check(score_value('70',70)==='70.00','Round 1 maximum');
check(score_value('0',30)==='0.00','zero marks');
check(score_value('29.25',30)==='29.25','fractional marks');
foreach(['70.01','-1','1e1','4.123','NaN','',true,[]] as $v) {reject(fn()=>score_value($v,70),'reject invalid marks '.json_encode($v));}
reject(fn()=>score_value('30.01',30),'Round 2 maximum enforced');
$s=['started_at'=>null,'deadline_at'=>null];check(phase($s,'2027-01-01 10:00:00.000000')==='waiting','waiting phase');
$s=['started_at'=>'2027-01-01 09:00:00.000000','deadline_at'=>'2027-01-01 10:00:00.000000'];
check(phase($s,'2027-01-01 09:59:59.999999')==='open','last instant before deadline');
check(phase($s,'2027-01-01 10:00:00.000000')==='closed','exact deadline closed');
check(phase($s,'2027-01-01 10:00:01.000000')==='closed','after deadline closed');
check(iso('2027-01-01 10:00:00.000000')==='2027-01-01T10:00:00.000000Z','UTC timestamp');
$_SESSION=['csrf'=>'abc'];csrf('abc');check(true,'valid CSRF');reject(fn()=>csrf('wrong'),'reject wrong CSRF');reject(fn()=>csrf(''),'reject blank CSRF');
check(password_verify('example-long-pass',password_hash('example-long-pass',PASSWORD_DEFAULT)),'password hashing and verification');
// V3 requirements: exact decimals, strict declaration, and safe CSV formatting.
check(score_value('850.25','999999.99')==='850.25','maxima above 100 supported');
check(score_value('999999.99','999999.99')==='999999.99','technical maximum inclusive');
check(maximum_value('0.01')==='0.01','smallest positive maximum');
foreach(['0','-1','1000000','0.001',true,null,[],INF] as $v)reject(fn()=>maximum_value($v),'invalid maximum rejected');
check(cents_value(mark_cents('0.10')+mark_cents('0.20'))==='0.30','exact decimal arithmetic');
reject(fn()=>score_value('85.01','85.00'),'configured score maximum enforced');
declaration_required(true);check(true,'boolean true declaration accepted');
foreach([false,null,'true',1,'1',[]] as $v)reject(fn()=>declaration_required($v),'non-boolean declaration rejected');
$onsite=['include_previous'=>0,'onsite_max'=>'85.00','previous_max'=>null];
$combined=['include_previous'=>1,'onsite_max'=>'85.00','previous_max'=>'70.00'];
check(complete_score_sql($onsite)==='s.round2 IS NOT NULL','onsite-only requires onsite mark only');
check(complete_score_sql($combined)==='s.round2 IS NOT NULL AND s.round1 IS NOT NULL','combined excludes missing previous marks');
check(total_sql($onsite)==='s.round2','onsite-only ignores previous marks');
check(total_sql($combined)==='(s.round1+s.round2)','combined total expression');
check(scoring_settings($onsite)['include_previous']===false,'boolean scoring mode');
reject(fn()=>scoring_settings([]),'unmigrated schema rejected');
foreach(['=1+1','+1','-1','@SUM(1)','  =x',"\t=x",'＝1'] as $v)check(csv_safe_text($v)==="'".$v,'spreadsheet formula neutralised');
check(csv_safe_text('QA Alpha')==='QA Alpha','normal name unchanged');
$rows=[['rank'=>1,'team_name'=>'=1+1','round1'=>'60.00','round2'=>'85.00','total'=>'145.00']];
$csv=result_csv($rows,$combined);check(str_contains($csv,'rank,team_name,previous_marks,onsite_marks,total,maximum'),'combined CSV schema');
check(str_contains($csv,"'=1+1,60.00,85.00,145.00,155.00"),'combined CSV values and neutralised name');
$rows[0]['total']='85.00';$csv=result_csv($rows,$onsite);check(str_contains($csv,'rank,team_name,onsite_marks,total,maximum')&&!str_contains($csv,'previous_marks'),'onsite CSV omits previous column');
$hist=history_rows([['submitted_at'=>'2026-12-10 12:00:00.000000','declaration'=>1],['submitted_at'=>'2026-12-10 11:00:00.000000','declaration'=>null]]);
check($hist[0]['current']===true&&$hist[0]['declaration']===true&&$hist[1]['current']===false&&$hist[1]['declaration']===null,'history preserves legacy unknown declaration');
echo "$n tests passed.\n";
