<?php
declare(strict_types=1);
function admin_action(PDO $pdo,string $action): string {
    if($action==='login') {
        login_limit($pdo,'admin');
        if(($_SESSION['admin_blocked_until']??0)>time()) throw new InputError('Too many attempts. Try again in a minute.');
        $username=name_value($_POST['username']??null); $password=$_POST['password']??'';
        if(!is_string($password) || strlen($password)>72) throw new InputError('Invalid credentials.');
        $q=$pdo->prepare('SELECT id,password_hash FROM admins WHERE username=?'); $q->execute([$username]); $row=$q->fetch();
        if(!$row || !password_verify($password,$row['password_hash'])) {
            $_SESSION['admin_attempts']=($_SESSION['admin_attempts']??0)+1;
            if($_SESSION['admin_attempts']>=5){$_SESSION['admin_blocked_until']=time()+60; $_SESSION['admin_attempts']=0;}
            throw new HttpError(401,'Invalid credentials.');
        }
        rotate_session(); $_SESSION['admin_id']=$row['id']; unset($_SESSION['admin_attempts'],$_SESSION['admin_blocked_until']);
        return 'Signed in.';
    }
    require_admin($pdo);
    if($action==='logout'){unset($_SESSION['admin_id']);rotate_session();return 'Signed out.';}
    if(in_array($action,['import','import-round1'],true)) {
        $marks=$action==='import-round1';
        $f=$_FILES['csv']??null;
        if(!$f || $f['error']!==UPLOAD_ERR_OK || $f['size']>1048576 || !is_uploaded_file($f['tmp_name'])) throw new InputError('Upload a CSV file under 1 MB.');
        $fp=fopen($f['tmp_name'],'r'); if(!$fp) throw new InputError('Cannot read CSV.');
        $rows=[]; $line=1;
        try {
            $head=fgetcsv($fp,0,',','"','');
            if($head) $head[0]=preg_replace('/^\xEF\xBB\xBF/','',$head[0]);
            $expected=$marks?['team_name','round1_marks']:['team_name','leader_name'];
            if($head!==$expected) throw new InputError('CSV header must be '.implode(',',$expected).'.');
            while(($r=fgetcsv($fp,0,',','"',''))!==false){
                $line++; if($r===[null])continue;
                if(count($r)!==2)throw new InputError('CSV record '.$line.' needs exactly two columns.');
                try{$rows[]=[name_value($r[0]),$marks?trim((string)$r[1]):name_value($r[1])];}
                catch(InputError $e){throw new InputError('CSV record '.$line.': '.$e->getMessage());}
                if(count($rows)>5000)throw new InputError('Maximum 5,000 rows per import.');
            }
        } finally {fclose($fp);}
        if(!$rows)throw new InputError('CSV has no data rows.');
        transaction($pdo,function()use($pdo,$rows,$marks){
            $s=settings($pdo,true);
            if($marks){
                if($s['results_published'])throw new InputError('Unpublish results before importing marks.');
                $scoring=scoring_settings($s);if(!$scoring['include_previous'])throw new InputError('Enable previous-round marks before importing them.');
                $find=$pdo->prepare('SELECT id FROM teams WHERE team_name=?');
                $save=$pdo->prepare('INSERT INTO scores(team_id,round1) VALUES(?,?) ON DUPLICATE KEY UPDATE round1=VALUES(round1)');
                $seen=[];
                foreach($rows as [$name,$score]){
                    $find->execute([$name]);$id=$find->fetchColumn();
                    if($id===false)throw new InputError('Unknown team: '.$name.'. Entire import cancelled.');
                    if(isset($seen[$id]))throw new InputError('Duplicate team in marks CSV: '.$name.'. Entire import cancelled.');
                    $seen[$id]=true;$save->execute([$id,score_value($score,$scoring['previous_max'])]);
                }
            }else{
                if($s['started_at'])throw new InputError('Team imports are locked after the contest starts.');
                $q=$pdo->prepare('INSERT INTO teams(team_name,leader_name) VALUES(?,?)');
                foreach($rows as $r){try{$q->execute($r);}catch(PDOException $e){if($e->getCode()==='23000')throw new InputError('Duplicate team name: '.$r[0].'. Entire import cancelled.');throw $e;}}
            }
        });return count($rows).($marks?' Round 1 scores imported.':' teams imported.');
    }
    return transaction($pdo,function()use($pdo,$action){
        $s=settings($pdo,true);$now=now_db($pdo);$phase=phase($s,$now);
        if($action==='scoring-settings'){
            if($s['results_published'])throw new InputError('Unpublish results before changing scoring settings.');
            $include=$_POST['include_previous']??null;if(!is_bool($include))throw new InputError('Specify whether previous marks are included.');
            $onsite=maximum_value($_POST['onsite_max']??null);
            $previous=$include?maximum_value($_POST['previous_max']??null):null;
            $existing=$pdo->query('SELECT MAX(round1) AS previous_max,MAX(round2) AS onsite_max FROM scores')->fetch();
            if($existing['onsite_max']!==null && mark_cents($existing['onsite_max'])>mark_cents($onsite))throw new InputError('Onsite maximum cannot be lower than an existing score.');
            if($include && $existing['previous_max']!==null && mark_cents($existing['previous_max'])>mark_cents($previous))throw new InputError('Previous maximum cannot be lower than an existing score.');
            $pdo->prepare('UPDATE competition_settings SET include_previous=?,onsite_max=?,previous_max=? WHERE id=1')->execute([(int)$include,$onsite,$previous]);return 'Scoring settings saved. Existing marks preserved.';
        }
        if($action==='duration'){
            if($phase!=='waiting')throw new InputError('Duration is locked once started.');
            $duration=filter_var($_POST['minutes']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1,'max_range'=>1440]]);
            if($duration===false)throw new InputError('Enter a duration from 1 to 1440 minutes.');
            $pdo->prepare('UPDATE competition_settings SET duration_minutes=? WHERE id=1')->execute([$duration]);return 'Duration saved.';
        }
        if($action==='start'){
            if($phase!=='waiting'||!$s['duration_minutes'])throw new InputError('Set duration first; a running contest must be reset first.');
            $pdo->prepare('UPDATE competition_settings SET started_at=?,deadline_at=TIMESTAMPADD(MINUTE,?,?) WHERE id=1')->execute([$now,$s['duration_minutes'],$now]);return 'Competition started for all teams.';
        }
        if($action==='reset-timer'){
            if($phase==='waiting')throw new InputError('The timer is not running; there is nothing to reset.');
            if($s['results_published'])throw new InputError('Unpublish results before resetting the timer.');
            // Clears only the timer. Teams, scores and submission history are left untouched.
            $pdo->exec('UPDATE competition_settings SET started_at=NULL,deadline_at=NULL WHERE id=1');
            return 'Timer reset. Registrations, scores and submission history were kept. Set a duration and start the timer to open a fresh submission window.';
        }
        if($action==='score'){
            if($s['results_published'])throw new InputError('Unpublish results before changing scores.');
            $id=filter_var($_POST['team_id']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);if($id===false)throw new InputError('Invalid team.');
            $r2=score_value($_POST['onsite_marks']??$_POST['round2']??null,scoring_settings($s)['onsite_max']);
            $q=$pdo->prepare('SELECT id FROM teams WHERE id=?');$q->execute([$id]);if(!$q->fetch())throw new InputError('Team not found.');
            $pdo->prepare('INSERT INTO scores(team_id,round2) VALUES(?,?) ON DUPLICATE KEY UPDATE round2=VALUES(round2)')->execute([$id,$r2]);return 'Scores saved.';
        }
        if($action==='publish'){
            if($phase!=='closed')throw new InputError('Publish only after the contest deadline.');
            if(!$pdo->query('SELECT COUNT(*) FROM scores s WHERE '.complete_score_sql($s))->fetchColumn())throw new InputError('Enter scores first.');
            $pdo->exec('UPDATE competition_settings SET results_published=1 WHERE id=1');return 'Results published. Only scored teams are listed.';
        }
        if($action==='unpublish'){$pdo->exec('UPDATE competition_settings SET results_published=0 WHERE id=1');return 'Results hidden.';}
        throw new InputError('Unknown action.');
    });
}
