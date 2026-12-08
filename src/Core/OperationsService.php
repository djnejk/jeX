<?php
declare(strict_types=1);
namespace App\Core;
use App\Notifications\EventNotifications;
use App\Workspace\WorkspaceService;
final class OperationsService
{
    public const COMMANDS=['queue:work'=>300,'queue:recover'=>900,'reminders:process'=>300,'projects:check-upcoming'=>10800,'billing:check-upcoming'=>10800,'tasks:check-overdue'=>900,'invoices:check-overdue'=>10800,'billing:process-recurring'=>10800,'maintenance:cleanup'=>172800,'system:monitor'=>600];
    public function __construct(private Database $db,private array $config){}
    public function preferences(int $owner):array
    {
        $r=$this->db->one('SELECT value FROM application_settings WHERE user_id=? AND setting_key=?',[$owner,'operations']);return $r?json_decode($r['value'],true,16,JSON_THROW_ON_ERROR):['enabled'=>false,'enabled_at'=>null,'version'=>0];
    }
    public function configure(array $i,array $user):array
    {
        $owner=WorkspaceService::requireOwner($user);$enabled=(bool)Validator::integer($i['enabled']??-1,'enabled',0,1);$version=Validator::integer($i['version']??-1,'version',0,PHP_INT_MAX);
        return $this->db->transaction(function()use($owner,$enabled,$version){
            $this->db->one('SELECT id FROM users WHERE id=?'.($this->db->isMysql()?' FOR UPDATE':''),[$owner]);$old=$this->preferences($owner);if($old['version']!==$version)throw new HttpError(409,'Nastavení bylo mezitím změněno.');
            $p=['enabled'=>$enabled,'enabled_at'=>$enabled?($old['enabled']?$old['enabled_at']:Database::now()):null,'version'=>$version+1];
            $this->db->run('DELETE FROM application_settings WHERE user_id=? AND setting_key=?',[$owner,'operations']);$this->db->run('INSERT INTO application_settings(user_id,setting_key,value) VALUES(?,?,?)',[$owner,'operations',json_encode($p,JSON_THROW_ON_ERROR)]);
            (new AuditService($this->db))->record($owner,'settings.operations','users',$owner,$old,$p);
            if(!$enabled)$this->db->run('UPDATE operational_alerts SET active=0,resolved_at=? WHERE owner_id=? AND active=1',[Database::now(),$owner]);return $p;
        });
    }
    private function seconds(string $date):int{return (new \DateTimeImmutable($date,new \DateTimeZone('UTC')))->getTimestamp();}
    public function report(array $user,?string $now=null):array
    {
        $owner=WorkspaceService::requireOwner($user);$now??=Database::now();$prefs=$this->preferences($owner);$cron=[];
        foreach(self::COMMANDS as$command=>$grace){
            $last=$this->db->one('SELECT id,status,started_at,finished_at,duration_ms,error_code FROM cron_execution_logs WHERE command=? ORDER BY started_at DESC,id DESC LIMIT 1',[$command]);
            $success=$this->db->one("SELECT finished_at FROM cron_execution_logs WHERE command=? AND status='success' ORDER BY finished_at DESC,id DESC LIMIT 1",[$command]);
            $base=max($this->seconds($prefs['enabled_at']??$now),$success?$this->seconds($success['finished_at']):0);$age=$this->seconds($now)-$base;$state='ok';
            if(!$prefs['enabled'])$state='disabled';
            elseif($last&&$last['status']==='running'&&$last['started_at']>=$prefs['enabled_at'])$state=$this->seconds($now)-$this->seconds($last['started_at'])>$grace?'stuck':'running';
            elseif($last&&$last['status']==='failed'&&$last['started_at']>=$prefs['enabled_at'])$state='failed';
            elseif($age>$grace)$state=$success?'late':'never';
            elseif(!$success)$state='waiting';
            $cron[]=['command'=>$command,'state'=>$state,'last'=>$last,'last_success_at'=>$success['finished_at']??null,'grace_seconds'=>$grace];
        }
        $scope='(j.user_id=? OR j.user_id IN (SELECT cu.user_id FROM client_users cu JOIN clients c ON c.id=cu.client_id WHERE c.owner_id=?))';$args=[$owner,$owner];$counts=array_fill_keys(['pending','retry','processing','sent','failed','cancelled'],0);
        foreach($this->db->all("SELECT j.status,COUNT(*) AS n FROM notification_jobs j WHERE $scope GROUP BY j.status",$args)as$r)$counts[$r['status']]=(int)$r['n'];
        $oldest=$this->db->one("SELECT MIN(j.available_at) AS oldest FROM notification_jobs j WHERE $scope AND j.status IN ('pending','retry') AND j.available_at<=?",[...$args,$now])['oldest'];
        $expired=(int)$this->db->run("SELECT COUNT(*) FROM notification_jobs j WHERE $scope AND j.status='processing' AND j.locked_until<?",[...$args,$now])->fetchColumn();
        $queue=['counts'=>$counts,'oldest_due_at'=>$oldest,'oldest_due_seconds'=>$oldest?max(0,$this->seconds($now)-$this->seconds($oldest)):0,'expired_leases'=>$expired];
        return ['preferences'=>$prefs,'checked_at'=>$now,'cron'=>$cron,'queue'=>$queue,'alerts'=>$this->db->all('SELECT id,alert_key,title,body,active,generation,opened_at,observed_at,resolved_at FROM operational_alerts WHERE owner_id=? ORDER BY active DESC,observed_at DESC,id DESC LIMIT 50',[$owner])];
    }
    public function process(?string $now=null):int
    {
        $now??=Database::now();$opened=0;
        foreach($this->db->all("SELECT id FROM users WHERE role='owner' AND active=1")as$ownerRow){
            $owner=(int)$ownerRow['id'];$opened+=$this->db->transaction(function()use($owner,$now){
                $this->db->one('SELECT id FROM users WHERE id=?'.($this->db->isMysql()?' FOR UPDATE':''),[$owner]);$r=$this->report(['id'=>$owner,'role'=>'owner'],$now);if(!$r['preferences']['enabled'])return 0;$issues=[];
                foreach($r['cron']as$c)if(in_array($c['state'],['late','never','failed','stuck'],true))$issues['cron:'.$c['command']]=['Problém automatické úlohy',$c['command'].' — '.['late'=>'opožděný úspěšný běh','never'=>'chybí první úspěšný běh','failed'=>'poslední běh selhal','stuck'=>'běh překročil toleranci'][$c['state']].'.'];
                if($r['queue']['counts']['failed'])$issues['queue:failed']=['Nedoručené zprávy','Ve frontě je '.$r['queue']['counts']['failed'].' trvale neúspěšných zpráv. Zkontrolujte frontu a historii pozvánek.'];
                if($r['queue']['oldest_due_seconds']>600)$issues['queue:backlog']=['Zpoždění fronty','Splatné zprávy čekají déle než 10 minut.'];
                if($r['queue']['expired_leases'])$issues['queue:leases']=['Expirované rezervace zpráv','Počet expirovaných rezervací: '.$r['queue']['expired_leases'].'. Zkontrolujte queue:recover.'];
                $count=0;
                foreach($issues as$key=>[$title,$body]){
                    $old=$this->db->one('SELECT * FROM operational_alerts WHERE owner_id=? AND alert_key=?',[$owner,$key]);$new=!$old||!$old['active'];
                    if(!$old){$this->db->run('INSERT INTO operational_alerts(owner_id,alert_key,title,body,opened_at,observed_at) VALUES(?,?,?,?,?,?)',[$owner,$key,$title,$body,$now,$now]);$id=(int)$this->db->pdo->lastInsertId();$generation=1;}
                    else{$id=(int)$old['id'];$generation=(int)$old['generation']+($new?1:0);$this->db->run('UPDATE operational_alerts SET title=?,body=?,active=1,generation=?,opened_at=?,observed_at=?,resolved_at=NULL WHERE id=?',[$title,$body,$generation,$new?$now:$old['opened_at'],$now,$id]);}
                    if($new){(new EventNotifications($this->db,$this->config))->emit($owner,'system_alert','operations:'.$id.':'.$generation,$title,$body,'/settings');$count++;}
                }
                foreach($this->db->all('SELECT id,alert_key FROM operational_alerts WHERE owner_id=? AND active=1',[$owner])as$a)if(!isset($issues[$a['alert_key']]))$this->db->run('UPDATE operational_alerts SET active=0,resolved_at=?,observed_at=? WHERE id=?',[$now,$now,$a['id']]);
                return $count;
            });
        }
        return $opened;
    }
    public function relevant(string $event,int $owner):bool
    {
        if(!preg_match('/^operations:([1-9][0-9]*):([1-9][0-9]*)$/D',$event,$m)||!$this->preferences($owner)['enabled'])return false;
        return (bool)$this->db->one('SELECT id FROM operational_alerts WHERE id=? AND owner_id=? AND generation=? AND active=1',[$m[1],$owner,$m[2]]);
    }
}
