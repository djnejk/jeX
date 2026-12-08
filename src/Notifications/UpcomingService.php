<?php
declare(strict_types=1);
namespace App\Notifications;
use App\Billing\RecurringForecast;
use App\Core\Database;

final class UpcomingService
{
    public function __construct(private Database $db,private array $config){}
    private function day(string $now):\DateTimeImmutable{return (new \DateTimeImmutable($now,new \DateTimeZone('UTC')))->setTimezone(new \DateTimeZone('Europe/Prague'))->setTime(0,0);}
    private function projection(string $kind,array $row,string $now):?array
    {
        $day=$this->day($now);$today=$day->format('Y-m-d');
        if($kind==='projects'){
            if(!in_array($row['status'],['idea','planned','active'],true)||!$row['due_date']||$row['due_date']<$today||$row['due_date']>$day->modify('+3 days')->format('Y-m-d'))return null;
            return ['key'=>'project-upcoming:'.$row['id'].':'.$row['due_date'],'type'=>'project_upcoming','title'=>'Blíží se termín projektu','body'=>$row['title'].' — termín '.$row['due_date'],'path'=>'/projects/'.$row['id']];
        }
        $pauses=$this->db->all('SELECT starts_on,ends_on FROM recurring_pauses WHERE service_id=?',[$row['id']]);
        $dates=RecurringForecast::dates($row,$pauses,$today,$day->modify('+8 days')->format('Y-m-d'),1);if(!$dates)return null;
        $date=$dates[0];
        if($this->db->one('SELECT id FROM recurring_occurrences WHERE service_id=? AND period_start=?',[$row['id'],$date]))return null;
        $hash=hash('sha256',$row['anchor_date'].'|'.$row['interval_unit'].'|'.$row['interval_count'].'|'.$date);
        return ['key'=>'service-upcoming:'.$row['id'].':'.$date.':'.$hash,'type'=>'service_upcoming','title'=>'Blíží se období pravidelné služby','body'=>$row['title'].' — začátek období '.$date,'path'=>'/projects/'.$row['project_id']];
    }
    public function process(string $kind,int $limit=100,?string $now=null):int
    {
        if(!in_array($kind,['projects','services'],true))throw new \InvalidArgumentException('Unsupported upcoming source.');
        $now??=Database::now();$count=0;$last=0;$deadline=microtime(true)+50;$limit=max(1,min(500,$limit));$table=$kind==='projects'?'projects':'recurring_services';
        do{
            $where=$kind==='projects'?"r.status IN ('idea','planned','active') AND r.due_date>=? AND r.due_date<=?":"r.status='active'";
            $args=[$last];if($kind==='projects'){$day=$this->day($now);$args[]=$day->format('Y-m-d');$args[]=$day->modify('+3 days')->format('Y-m-d');}
            $rows=$this->db->all("SELECT r.* FROM $table r JOIN users u ON u.id=r.owner_id AND u.active=1 AND u.role='owner' WHERE r.id>? AND $where ORDER BY r.id LIMIT 100",$args);
            foreach($rows as$row){
                $last=(int)$row['id'];
                $created=$this->db->transaction(function()use($kind,$table,$row,$now){
                    $current=$this->db->one("SELECT * FROM $table WHERE id=?".($this->db->isMysql()?' FOR UPDATE':''),[$row['id']]);
                    $event=$this->projection($kind,$current,$now);if(!$event)return false;
                    if($this->db->one('SELECT event_key FROM notification_events WHERE user_id=? AND event_key=?',[$current['owner_id'],$event['key']]))return false;
                    (new EventNotifications($this->db,$this->config))->emit((int)$current['owner_id'],$event['type'],$event['key'],$event['title'],$event['body'],$event['path']);return true;
                });
                if($created)$count++;
                if($count>=$limit||microtime(true)>$deadline)break 2;
            }
        }while(count($rows)===100&&microtime(true)<$deadline);
        return $count;
    }
    public function relevant(string $type,string $key,int $owner,?string $now=null):bool
    {
        $now??=Database::now();
        if($type==='project_upcoming'&&preg_match('/^project-upcoming:([1-9][0-9]*):\d{4}-\d{2}-\d{2}$/D',$key,$m)){$kind='projects';$table='projects';}
        elseif($type==='service_upcoming'&&preg_match('/^service-upcoming:([1-9][0-9]*):\d{4}-\d{2}-\d{2}:[a-f0-9]{64}$/D',$key,$m)){$kind='services';$table='recurring_services';}
        else return false;
        $row=$this->db->one("SELECT * FROM $table WHERE id=? AND owner_id=?",[$m[1],$owner]);
        return $row&&($this->projection($kind,$row,$now)['key']??null)===$key;
    }
}
