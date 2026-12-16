<?php
declare(strict_types=1);
require __DIR__.'/../app/http.php';
run_api('team',function(string $action,string $method){
    if($method==='GET'&&$action==='session')respond(['ok'=>true,'csrf'=>$_SESSION['csrf'],'signed_in'=>isset($_SESSION['team_id'])]);
    if($method==='POST'&&$action==='submit'&&!isset($_SESSION['team_id']))throw new HttpError(401,'Identify your team first.');
    $pdo=db();
    if($method==='GET'&&$action==='status'){
        $team=null;$history=[];
        if(isset($_SESSION['team_id'])){
            $q=$pdo->prepare('SELECT id,team_name,leader_name FROM teams WHERE id=?');$q->execute([$_SESSION['team_id']]);$team=$q->fetch()?:null;
            if($team){$q=$pdo->prepare('SELECT id,drive_url,submitted_at,declaration FROM submissions WHERE team_id=? ORDER BY id DESC');$q->execute([$team['id']]);$history=history_rows($q->fetchAll());}else unset($_SESSION['team_id']);
        }
        respond(['ok'=>true,'csrf'=>$_SESSION['csrf'],'team'=>$team,'submissions'=>$history]+public_settings($pdo));
    }
    if($method==='GET'&&$action==='rankings'){
        $result=transaction($pdo,function()use($pdo){$s=settings($pdo,true);$published=(bool)$s['results_published'];return ['published'=>$published,'rankings'=>$published?rankings($pdo,$s):[],'scoring'=>scoring_settings($s),'capabilities'=>capabilities()];});
        respond(['ok'=>true]+$result);
    }
    if($method!=='POST')throw new HttpError(404,'Unknown endpoint or method.');
    $data=json_input();csrf(is_string($data['csrf']??null)?$data['csrf']:'');
    if($action==='team-login'){
        if(isset($_SESSION['team_id']))throw new HttpError(409,'Sign out before switching teams.');
        login_limit($pdo,'team');
        $q=$pdo->prepare('SELECT id,team_name,leader_name FROM teams WHERE team_name=? AND leader_name=?');$q->execute([name_value($data['team_name']??null),name_value($data['leader_name']??null)]);$team=$q->fetch();
        if(!$team)throw new HttpError(401,'Team details do not match the registration list.');
        rotate_session();$_SESSION['team_id']=$team['id'];respond(['ok'=>true,'team'=>$team,'csrf'=>$_SESSION['csrf']]);
    }
    if($action==='team-logout'){unset($_SESSION['team_id']);rotate_session();respond(['ok'=>true,'csrf'=>$_SESSION['csrf']]);}
    if($action==='submit'){
        if(!isset($_SESSION['team_id']))throw new HttpError(401,'Identify your team first.');
        $url=drive_url($data['drive_url']??null);
        declaration_required($data['declaration']??null);
        $receipt=transaction($pdo,function()use($pdo,$url){
            $s=settings($pdo,true);$now=now_db($pdo);
            if(phase($s,$now)!=='open')throw new HttpError(409,'Submissions are not open.');
            $q=$pdo->prepare('SELECT id FROM teams WHERE id=?');$q->execute([$_SESSION['team_id']]);if(!$q->fetchColumn())throw new HttpError(401,'Team is not registered.');
            $q=$pdo->prepare('INSERT INTO submissions(team_id,drive_url,submitted_at,declaration) VALUES(?,?,?,1)');$q->execute([$_SESSION['team_id'],$url,$now]);
            return ['submission_id'=>$pdo->lastInsertId(),'submitted_at'=>iso($now),'drive_url'=>$url,'declaration'=>true];
        });respond(['ok'=>true,'receipt'=>$receipt],201);
    }
    throw new HttpError(404,'Unknown endpoint.');
});
