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
echo "$n tests passed.\n";
