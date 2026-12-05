<?php
declare(strict_types=1);
require __DIR__.'/../app/http.php';
require __DIR__.'/../app/admin-actions.php';
run_api('admin',function(string $action,string $method){
    if($method==='GET'&&$action==='session')respond(['ok'=>true,'csrf'=>$_SESSION['csrf'],'signed_in'=>isset($_SESSION['admin_id'])]);
    if(!($method==='POST'&&$action==='login')&&!isset($_SESSION['admin_id']))throw new HttpError(401,'Administrator access required.');
    $pdo=db();
    if($method==='GET'){
        require_admin($pdo);
        if($action==='status'){
            $counts=$pdo->query('SELECT (SELECT COUNT(*) FROM teams) AS teams,(SELECT COUNT(DISTINCT team_id) FROM submissions) AS submitted_teams,(SELECT COUNT(*) FROM submissions) AS submissions,(SELECT COUNT(*) FROM scores WHERE round1 IS NOT NULL AND round2 IS NOT NULL) AS fully_scored')->fetch();
            $counts=array_map('intval',$counts);$counts['pending_teams']=$counts['teams']-$counts['submitted_teams'];
            respond(['ok'=>true,'csrf'=>$_SESSION['csrf'],'counts'=>$counts]+public_settings($pdo));
        }
        if($action==='teams'){
            $rows=$pdo->query('SELECT t.id,t.team_name,t.leader_name,s.round1,s.round2,(s.round1+s.round2) AS total,(SELECT COUNT(*) FROM submissions x WHERE x.team_id=t.id) AS submission_count FROM teams t LEFT JOIN scores s ON t.id=s.team_id ORDER BY t.team_name')->fetchAll();respond(['ok'=>true,'teams'=>$rows]);
        }
        if($action==='submissions'){
            $team=filter_var($_GET['team_id']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);if($team===false)throw new InputError('Supply a valid team_id.');
            $q=$pdo->prepare('SELECT id,team_id,drive_url,submitted_at FROM submissions WHERE team_id=? ORDER BY id DESC');$q->execute([$team]);$rows=$q->fetchAll();foreach($rows as $i=>&$r){$r['submitted_at']=iso($r['submitted_at']);$r['current']=$i===0;}unset($r);respond(['ok'=>true,'submissions'=>$rows]);
        }
        if($action==='rankings')respond(['ok'=>true,'rankings'=>rankings($pdo),'published'=>(bool)settings($pdo)['results_published']]);
        throw new HttpError(404,'Unknown endpoint.');
    }
    if($method!=='POST')throw new HttpError(405,'Method not allowed.');
    if(!in_array($action,['login','logout','import','import-round1','duration','start','score','publish','unpublish'],true))throw new HttpError(404,'Unknown endpoint.');
    if(in_array($action,['import','import-round1'],true)){
        if(!str_starts_with(strtolower($_SERVER['CONTENT_TYPE']??''),'multipart/form-data'))throw new HttpError(415,'Send multipart/form-data with csv and csrf fields.');$data=$_POST;
    }else $data=json_input();
    csrf(is_string($data['csrf']??null)?$data['csrf']:'');
    if($action!=='login')require_admin($pdo);elseif(isset($_SESSION['admin_id']))throw new HttpError(409,'Sign out before switching administrator.');
    $_POST=$data;$message=admin_action($pdo,$action);respond(['ok'=>true,'message'=>$message,'csrf'=>$_SESSION['csrf']]);
});
