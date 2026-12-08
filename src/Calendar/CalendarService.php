<?php
declare(strict_types=1);
namespace App\Calendar;
use App\Core\{Database,HttpError,Validator as V};
use App\Workspace\{WorkspaceRepository,WorkspaceService};
use Sabre\VObject\Component\VCalendar;

final class CalendarService
{
    public const SOURCES=['tasks','projects','school','orders','billing','events'];
    public function __construct(private Database $db,private array $config){}
    private function source(?string $type,mixed $subject):string{return $subject||$type==='school'?'school':($type==='order'?'orders':($type==='personal'?'projects':'tasks'));}
    private function local(string $value,string $occurrence='earlier'):string{return \App\Core\LocalTime::utc($value,$occurrence);}
    public function save(array $input,array $owner,?int $id=null):array
    {
        $uid=WorkspaceService::requireOwner($owner);$repo=new WorkspaceRepository($this->db);
        return $this->db->transaction(function()use($input,$owner,$id,$uid,$repo):array{
            $old=$id?$this->event($id,$owner):[];$i=array_replace($old,$input);$title=V::text($i['title']??'','title');$desc=V::text($i['description']??'','description',10000,false);
            $status=V::choice($i['status']??'active',['active','cancelled'],'status');$all=(int)!empty($i['all_day']??1);
            $project=empty($i['project_id'])?null:V::integer($i['project_id'],'project_id',1,PHP_INT_MAX);$subject=empty($i['subject_id'])?null:V::integer($i['subject_id'],'subject_id',1,PHP_INT_MAX);
            if($project){$p=$repo->find('projects',$project,$uid);if($subject&&$subject!=$p['subject_id'])throw new HttpError(422,'Předmět neodpovídá projektu.');$subject=$p['subject_id'];}if($subject)$repo->find('subjects',(int)$subject,$uid);
            $startOn=$endOn=$startAt=$endAt=null;
            if($all){$startOn=V::date($i['starts_on']??null,'starts_on')??throw new HttpError(422,'Vyplňte datum začátku.');$oldLast=!empty($old['ends_on'])?(new \DateTimeImmutable($old['ends_on']))->modify('-1 day')->format('Y-m-d'):$startOn;$last=V::date($input['last_day']??$oldLast,'last_day')??$startOn;if($last<$startOn)throw new HttpError(422,'Konec je před začátkem.');$endOn=(new \DateTimeImmutable($last))->modify('+1 day')->format('Y-m-d');}
            else{$startAt=isset($input['starts_local'])?$this->local(V::text($input['starts_local'],'starts_local',16),V::choice($input['starts_occurrence']??'earlier',['earlier','later'],'starts_occurrence')):($old['starts_at']??null);$endAt=isset($input['ends_local'])?$this->local(V::text($input['ends_local'],'ends_local',16),V::choice($input['ends_occurrence']??'earlier',['earlier','later'],'ends_occurrence')):($old['ends_at']??null);if(!$startAt||!$endAt||$endAt<=$startAt)throw new HttpError(422,'Vyplňte platný začátek a pozdější konec události.');}
            $data=[$title,$desc,$project,$subject,$all,$startOn,$endOn,$startAt,$endAt,$status,Database::now()];
            if($id){$version=V::integer($input['version']??0,'version',1,PHP_INT_MAX);if($this->db->run('UPDATE calendar_events SET title=?,description=?,project_id=?,subject_id=?,all_day=?,starts_on=?,ends_on=?,starts_at=?,ends_at=?,status=?,updated_at=?,version=version+1 WHERE id=? AND owner_id=? AND version=?',[...$data,$id,$uid,$version])->rowCount()!==1)throw new HttpError(409,'Událost byla mezitím změněna.');}
            else{$this->db->run('INSERT INTO calendar_events(title,description,project_id,subject_id,all_day,starts_on,ends_on,starts_at,ends_at,status,updated_at,owner_id,created_at) VALUES(?,?,?,?,?,?,?,?,?,?,?,?,?)',[...$data,$uid,Database::now()]);$id=(int)$this->db->pdo->lastInsertId();}
            $repo->activity($uid,'calendar.updated','calendar_events',$id,$title);return $this->event($id,$owner);
        });
    }
    public function event(int $id,array $owner):array
    {
        return $this->db->one('SELECT * FROM calendar_events WHERE id=? AND owner_id=?',[$id,WorkspaceService::requireOwner($owner)])??throw new HttpError(404,'Událost nebyla nalezena.');
    }
    public function aggregate(string $from,string $to,array $sources,array $owner,bool $cancellations=false):array
    {
        $uid=WorkspaceService::requireOwner($owner);V::date($from,'from');V::date($to,'to');if($to<=$from||(new \DateTimeImmutable($from))->diff(new \DateTimeImmutable($to))->days>732)throw new HttpError(422,'Rozsah kalendáře musí být 1–732 dnů.');$this->sources($sources);
        $utc=static fn($date)=>(new \DateTimeImmutable($date,new \DateTimeZone('Europe/Prague')))->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d H:i:s');$start=$utc($from);$end=$utc($to);$out=[];
        $add=function(string $type,array $r,string $source,string $date,?string $finish,bool $all,string $url,bool $cancelled=false)use(&$out,$sources,$cancellations,$uid):void {
            if(!in_array($source,$sources,true)||($cancelled&&!$cancellations))return;
            $out[]=['id'=>$type.':'.$r['id'],'entity_id'=>(int)$r['id'],'type'=>$type,'source'=>$source,'title'=>$r['title'],'start'=>$date,'end'=>$finish,'all_day'=>$all,'url'=>$url,'cancelled'=>$cancelled,'version'=>(int)($r['version']??1),'updated_at'=>$r['updated_at']??Database::now(),'uid'=>hash_hmac('sha256',$uid.':'.$type.':'.$r['id'],$this->config['app']['key']).'@calendar.jex'];
            if(count($out)>5000)throw new HttpError(422,'Zvolte kratší rozsah nebo méně zdrojů.');
        };
        foreach($this->db->all('SELECT t.*,p.type AS project_type FROM tasks t LEFT JOIN projects p ON p.id=t.project_id WHERE t.owner_id=? AND ((t.due_date>=? AND t.due_date<?) OR (t.due_at>=? AND t.due_at<?))',[$uid,$from,$to,$start,$end])as$r){$all=(bool)$r['due_date'];if($r['status']==='done')$r['title']='✓ '.$r['title'];$add('task',$r,$this->source($r['project_type'],$r['subject_id']),$r['due_date']?:$r['due_at'],$all?(new \DateTimeImmutable($r['due_date']))->modify('+1 day')->format('Y-m-d'):null,$all,'/tasks/'.$r['id'],$r['status']==='cancelled');}
        foreach($this->db->all('SELECT * FROM projects WHERE owner_id=? AND due_date>=? AND due_date<?',[$uid,$from,$to])as$r)$add('project',$r,$this->source($r['type'],$r['subject_id']),$r['due_date'],(new \DateTimeImmutable($r['due_date']))->modify('+1 day')->format('Y-m-d'),true,'/projects/'.$r['id'],$r['status']==='cancelled');
        foreach($this->db->all("SELECT i.*,(COALESCE((SELECT SUM(p.amount_minor) FROM invoice_payments p WHERE p.invoice_id=i.id AND p.reversed_at IS NULL),0)-COALESCE((SELECT SUM(r.amount_minor) FROM invoice_refunds r WHERE r.invoice_id=i.id AND r.reversed_at IS NULL),0)) AS paid_minor FROM invoices i WHERE i.owner_id=? AND i.number IS NOT NULL AND i.due_date>=? AND i.due_date<?",[$uid,$from,$to])as$r){$r['title']='Splatnost faktury '.$r['number'];$add('invoice',$r,'billing',$r['due_date'],(new \DateTimeImmutable($r['due_date']))->modify('+1 day')->format('Y-m-d'),true,'/invoices/'.$r['id'],$r['state']==='void'||(int)$r['paid_minor']>=((int)$r['total_minor']-(int)$r['corrected_minor']));}
        foreach($this->db->all('SELECT e.*,p.type AS project_type FROM calendar_events e LEFT JOIN projects p ON p.id=e.project_id WHERE e.owner_id=? AND ((e.starts_on<? AND e.ends_on>?) OR (e.starts_at<? AND e.ends_at>?))',[$uid,$to,$from,$end,$start])as$r)$add('event',$r,$r['project_id']||$r['subject_id']?$this->source($r['project_type'],$r['subject_id']):'events',$r['all_day']?$r['starts_on']:$r['starts_at'],$r['all_day']?$r['ends_on']:$r['ends_at'],(bool)$r['all_day'],'/calendar?event='.$r['id'],$r['status']==='cancelled');
        if(in_array('billing',$sources,true)){
            $pauses=[];foreach($this->db->all('SELECT rp.* FROM recurring_pauses rp JOIN recurring_services s ON s.id=rp.service_id WHERE s.owner_id=?',[$uid])as$p)$pauses[$p['service_id']][]=$p;
            foreach($this->db->all("SELECT * FROM recurring_services WHERE owner_id=? AND status='active'",[$uid])as$s)foreach(\App\Billing\RecurringForecast::dates($s,$pauses[$s['id']]??[],$from,$to)as$date){$r=$s;$r['id']=$s['id'].'-'.$date;$r['title']='Pravidelná služba: '.$s['title'];$add('service',$r,'billing',$date,(new \DateTimeImmutable($date))->modify('+1 day')->format('Y-m-d'),true,'/projects/'.$s['project_id']);}
        }
        usort($out,static fn($a,$b)=>strcmp($a['start'],$b['start']));return $out;
    }
    private function sources(array $sources):void
    {
        if(!$sources||!array_is_list($sources))throw new HttpError(422,'Vyberte platné zdroje kalendáře.');foreach($sources as$source)V::choice($source,self::SOURCES,'sources');
    }
    public function feeds(array $owner):array{return $this->db->all('SELECT id,title,sources,revoked_at,created_at FROM calendar_feeds WHERE owner_id=? ORDER BY id DESC',[WorkspaceService::requireOwner($owner)]);}
    public function createFeed(array $input,array $owner):array
    {
        $uid=WorkspaceService::requireOwner($owner);$title=V::text($input['title']??'Všechny termíny','title');$sources=$input['sources']??self::SOURCES;if(!is_array($sources))throw new HttpError(422,'Neplatné zdroje.');$this->sources($sources);$token=bin2hex(random_bytes(32));
        $this->db->run('INSERT INTO calendar_feeds(owner_id,title,sources,token_hash,created_at) VALUES(?,?,?,?,?)',[$uid,$title,json_encode($sources,JSON_THROW_ON_ERROR),hash('sha256',$token),Database::now()]);return ['id'=>(int)$this->db->pdo->lastInsertId(),'url'=>rtrim($this->config['app']['base_url'],'/').'/calendar/feed/'.$token.'.ics'];
    }
    public function controlFeed(int $id,string $action,array $owner):?array
    {
        $uid=WorkspaceService::requireOwner($owner);V::choice($action,['revoke','rotate'],'action');return $this->db->transaction(function()use($id,$action,$owner,$uid):?array{$row=$this->db->one('SELECT * FROM calendar_feeds WHERE id=? AND owner_id=?'.($this->db->isMysql()?' FOR UPDATE':''),[$id,$uid])??throw new HttpError(404,'Kalendářový odkaz nebyl nalezen.');if($row['revoked_at'])throw new HttpError(409,'Odkaz už byl zneplatněn.');$this->db->run('UPDATE calendar_feeds SET revoked_at=? WHERE id=?',[Database::now(),$id]);return $action==='rotate'?$this->createFeed(['title'=>$row['title'],'sources'=>json_decode($row['sources'],true)],$owner):null;});
    }
    public function feed(string $token):string
    {
        if(!preg_match('/^[a-f0-9]{64}$/D',$token))throw new HttpError(404,'Kalendářový odkaz není platný.');
        $f=$this->db->one("SELECT f.* FROM calendar_feeds f JOIN users u ON u.id=f.owner_id WHERE f.token_hash=? AND f.revoked_at IS NULL AND u.active=1 AND u.role='owner'",[hash('sha256',$token)])??throw new HttpError(404,'Kalendářový odkaz byl zneplatněn.');
        $today=new \DateTimeImmutable('today',new \DateTimeZone('Europe/Prague'));$events=$this->aggregate($today->modify('-1 year')->format('Y-m-d'),$today->modify('+1 year')->format('Y-m-d'),json_decode($f['sources'],true),['id'=>$f['owner_id'],'role'=>'owner'],true);
        $calendar=new VCalendar();$calendar->PRODID='-//DjDevs.eu//jeX//CS';$calendar->add('X-WR-CALNAME',$f['title']);$calendar->CALSCALE='GREGORIAN';
        foreach($events as$r){$event=$calendar->add('VEVENT');$event->UID=$r['uid'];$stamp=(new \DateTimeImmutable($r['updated_at'],new \DateTimeZone('UTC')))->format('Ymd\THis\Z');$event->DTSTAMP=$stamp;$event->add('LAST-MODIFIED',$stamp);$event->add('SEQUENCE',$r['version']);$event->add('SUMMARY',$r['title']);$event->add('STATUS',$r['cancelled']?'CANCELLED':'CONFIRMED');$event->add('URL',rtrim($this->config['app']['base_url'],'/').$r['url']);if($r['all_day']){$event->add('DTSTART',str_replace('-','',$r['start']),['VALUE'=>'DATE']);$event->add('DTEND',str_replace('-','',$r['end']),['VALUE'=>'DATE']);}else{foreach(['DTSTART'=>'start','DTEND'=>'end']as$key=>$value)if($r[$value])$event->add($key,(new \DateTimeImmutable($r[$value],new \DateTimeZone('UTC')))->format('Ymd\THis\Z'));}}
        return $calendar->serialize();
    }
}
