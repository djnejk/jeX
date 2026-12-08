<?php
declare(strict_types=1);
namespace App\Notifications;
use App\Core\{Database,HttpError,Validator as V};
use App\Workspace\WorkspaceService;

final class ReminderService
{
    public function __construct(private Database $db,private array $config=[]){}
    private function task(int $id,int $owner,bool $lock=false):array
    {
        return $this->db->one('SELECT * FROM tasks WHERE id=? AND owner_id=?'.($lock&&$this->db->isMysql()?' FOR UPDATE':''),[$id,$owner])??throw new HttpError(404,'Úkol nebyl nalezen.');
    }
    public function list(int $task,array $user):array
    {
        $owner=WorkspaceService::requireOwner($user);$this->task($task,$owner);
        return $this->db->all('SELECT * FROM task_reminders WHERE task_id=? AND owner_id=? ORDER BY enabled DESC,scheduled_at,id',[$task,$owner]);
    }
    private function schedule(array $r,array $task):?string
    {
        if($r['kind']==='absolute')return $r['absolute_at'];
        if($task['due_at'])$anchor=new \DateTimeImmutable($task['due_at'],new \DateTimeZone('UTC'));
        elseif($task['due_date'])$anchor=new \DateTimeImmutable($task['due_date'].' 09:00:00',new \DateTimeZone('Europe/Prague'));
        else return null;
        return $anchor->setTimezone(new \DateTimeZone('UTC'))->modify('-'.(int)$r['offset_minutes'].' minutes')->format('Y-m-d H:i:s');
    }
    private function state(array $r,array $task,?string $at):string
    {
        if(!$r['enabled']||in_array($task['status'],['done','cancelled'],true))return 'cancelled';
        return $at===null?'waiting':'scheduled';
    }
    private function local(mixed $value,string $occurrence='earlier'):string{return \App\Core\LocalTime::utc(V::text($value,'absolute_local',16),$occurrence);}
    private function flag(mixed $value):int
    {
        if(!in_array($value,[0,1,'0','1',false,true],true))throw new HttpError(422,'Přepínač musí být zapnutý nebo vypnutý.');
        return (int)(bool)$value;
    }
    public function save(int $taskId,array $input,array $user,?int $id=null):array
    {
        $owner=WorkspaceService::requireOwner($user);
        return $this->db->transaction(function()use($taskId,$input,$owner,$id){
            $task=$this->task($taskId,$owner,true);
            $old=$id?($this->db->one('SELECT * FROM task_reminders WHERE id=? AND task_id=? AND owner_id=?',[$id,$taskId,$owner])??throw new HttpError(404,'Připomínka nebyla nalezena.')):null;
            if($old&&V::integer($input['version']??0,'version',1,PHP_INT_MAX)!==(int)$old['version'])throw new HttpError(409,'Připomínka byla mezitím změněna.');
            if(!$old&&(int)$this->db->run('SELECT COUNT(*) FROM task_reminders WHERE task_id=?',[$taskId])->fetchColumn()>=50)throw new HttpError(422,'Úkol může mít nejvýše 50 připomínek.');
            $kind=V::choice($input['kind']??'relative',['relative','absolute'],'kind');
            $r=['kind'=>$kind,'offset_minutes'=>$kind==='relative'?V::integer($input['offset_minutes']??0,'offset_minutes',0,525600):null,'absolute_at'=>$kind==='absolute'?$this->local($input['absolute_local']??'',V::choice($input['absolute_occurrence']??'earlier',['earlier','later'],'absolute_occurrence')):null,'email_enabled'=>$this->flag($input['email_enabled']??0),'push_enabled'=>$this->flag($input['push_enabled']??0),'enabled'=>$this->flag($input['enabled']??1)];
            $at=$this->schedule($r,$task);$status=$this->state($r,$task,$at);$now=Database::now();
            if($id){
                $this->cancelJobs($id);
                $this->db->run('UPDATE task_reminders SET kind=?,offset_minutes=?,absolute_at=?,scheduled_at=?,email_enabled=?,push_enabled=?,enabled=?,status=?,generation=generation+1,version=version+1,dispatched_at=NULL,updated_at=? WHERE id=?',[$kind,$r['offset_minutes'],$r['absolute_at'],$at,$r['email_enabled'],$r['push_enabled'],$r['enabled'],$status,$now,$id]);
            }else{
                $this->db->run('INSERT INTO task_reminders(task_id,owner_id,kind,offset_minutes,absolute_at,scheduled_at,email_enabled,push_enabled,enabled,status,created_at,updated_at) VALUES(?,?,?,?,?,?,?,?,?,?,?,?)',[$taskId,$owner,$kind,$r['offset_minutes'],$r['absolute_at'],$at,$r['email_enabled'],$r['push_enabled'],$r['enabled'],$status,$now,$now]);$id=(int)$this->db->pdo->lastInsertId();
            }
            return $this->db->one('SELECT * FROM task_reminders WHERE id=?',[$id]);
        });
    }
    public function cancel(int $taskId,int $id,int $version,array $user):void
    {
        $owner=WorkspaceService::requireOwner($user);
        $this->db->transaction(function()use($taskId,$id,$version,$owner){
            $this->task($taskId,$owner,true);
            if(!$this->db->run("UPDATE task_reminders SET enabled=0,status='cancelled',generation=generation+1,version=version+1,updated_at=? WHERE id=? AND task_id=? AND owner_id=? AND version=?",[Database::now(),$id,$taskId,$owner,$version])->rowCount())throw new HttpError(409,'Připomínka nebyla nalezena nebo byla mezitím změněna.');
            $this->cancelJobs($id);
        });
    }
    private function cancelJobs(int $id):void
    {
        $this->db->run("UPDATE notification_jobs SET status='cancelled',finished_at=?,lease_token=NULL,locked_until=NULL WHERE id IN (SELECT job_id FROM task_reminder_jobs WHERE reminder_id=?) AND status IN ('pending','retry','processing')",[Database::now(),$id]);
    }
    // Called in the task write transaction, after locking/updating the task row.
    public function synchronize(array $task):void
    {
        foreach($this->db->all('SELECT * FROM task_reminders WHERE task_id=? AND owner_id=?',[$task['id'],$task['owner_id']])as$r){
            $at=$this->schedule($r,$task);$status=$this->state($r,$task,$at);
            if($at===$r['scheduled_at']&&($r['status']===$status||($r['status']==='dispatched'&&$status==='scheduled')))continue;
            $this->cancelJobs((int)$r['id']);
            $this->db->run('UPDATE task_reminders SET scheduled_at=?,status=?,generation=generation+1,version=version+1,dispatched_at=NULL,updated_at=? WHERE id=?',[$at,$status,Database::now(),$r['id']]);
        }
    }
    public function process(int $limit=100,?string $now=null):int
    {
        $now??=Database::now();$count=0;$deadline=microtime(true)+50;$limit=max(1,min(500,$limit));
        $candidates=$this->db->all("SELECT id,task_id,owner_id FROM task_reminders WHERE status='scheduled' AND scheduled_at<=? ORDER BY scheduled_at,id LIMIT $limit",[$now]);
        foreach($candidates as$c){
            if(microtime(true)>$deadline)break;
            $count+=$this->db->transaction(function()use($c,$now){
                $task=$this->task((int)$c['task_id'],(int)$c['owner_id'],true);
                $this->synchronize($task);
                $r=$this->db->one('SELECT * FROM task_reminders WHERE id=?',[$c['id']]);
                if(!$r||$r['status']!=='scheduled'||$r['scheduled_at']>$now)return 0;
                $user=$this->db->one("SELECT email FROM users WHERE id=? AND role='owner' AND active=1",[$c['owner_id']]);if(!$user)return 0;
                $event='task-reminder:'.$r['id'].':'.$r['generation'];$title='Připomínka úkolu';$body=$task['title'];
                $prefix=$this->db->isMysql()?'INSERT IGNORE':'INSERT OR IGNORE';
                $this->db->run("$prefix INTO inbox_items(user_id,event_key,title,body,target_path,created_at) VALUES(?,?,?,?,?,?)",[$c['owner_id'],$event,$title,$body,'/tasks/'.$task['id'],$now]);
                $queue=new QueueService($this->db,$this->config);
                $channels=(new NotificationPreferences($this->db))->channels((int)$c['owner_id'],'task_reminder');
                foreach(['email','push']as$channel){
                    $enabled=$channel==='email'?($this->config['smtp']['enabled']??false):($this->config['wirepusher']['enabled']??false);
                    if(!$enabled||!$r[$channel.'_enabled']||!$channels[$channel])continue;
                    $job=$queue->enqueue((int)$c['owner_id'],$channel,'task_reminder',['reminder_id'=>(int)$r['id'],'generation'=>(int)$r['generation']],$event.':'.$channel);
                    $this->db->run('INSERT INTO task_reminder_jobs(job_id,reminder_id,generation) VALUES(?,?,?)',[$job,$r['id'],$r['generation']]);
                }
                $this->db->run("UPDATE task_reminders SET status='dispatched',dispatched_at=?,updated_at=? WHERE id=?",[$now,$now,$r['id']]);return 1;
            });
        }
        return $count;
    }
    // Revalidate immediately before transport; stale generations cannot be retried manually.
    public function delivery(array $payload,int $owner,string $channel):?array
    {
        $r=$this->db->one('SELECT * FROM task_reminders WHERE id=? AND owner_id=?',[$payload['reminder_id']??0,$owner]);
        if(!$r||$r['status']!=='dispatched'||!$r['enabled']||(int)$r['generation']!==($payload['generation']??null)||!$r[$channel.'_enabled'])return null;
        $task=$this->task((int)$r['task_id'],$owner);
        if(in_array($task['status'],['done','cancelled'],true)||$this->schedule($r,$task)!==$r['scheduled_at'])return null;
        $user=$this->db->one("SELECT email FROM users WHERE id=? AND active=1 AND role='owner'",[$owner]);
        if(!$user)return null;
        if(!(new NotificationPreferences($this->db))->channels($owner,'task_reminder')[$channel])return null;
        if(!($channel==='email'?($this->config['smtp']['enabled']??false):($this->config['wirepusher']['enabled']??false)))return null;
        return ['recipient'=>$user['email'],'title'=>'Připomínka úkolu','message'=>mb_substr($task['title'],0,300).' — '.rtrim($this->config['app']['base_url'],'/').'/tasks/'.$task['id']];
    }
}
