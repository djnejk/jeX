<?php
declare(strict_types=1);
namespace App\Notifications;
use App\Core\{Database,HttpError};

final class EventNotifications
{
    public function __construct(private Database $db,private array $config){}
    // Domain callers invoke this in the same transaction as the event.
    public function emit(int $recipient,string $type,string $event,string $title,string $body,string $path):void
    {
        $this->db->transaction(fn()=>$this->record($recipient,$type,$event,$title,$body,$path));
    }
    private function record(int $recipient,string $type,string $event,string $title,string $body,string $path):void
    {
        $user=$this->db->one('SELECT id,email,role FROM users WHERE id=? AND active=1',[$recipient]);if(!$user)return;
        $channels=$user['role']==='owner'?(new NotificationPreferences($this->db))->channels($recipient,$type):(new ClientNotificationPreferences($this->db))->channels($recipient,$type);
        $prefix=$this->db->isMysql()?'INSERT IGNORE':'INSERT OR IGNORE';
        if(!$this->db->run("$prefix INTO notification_events(user_id,event_key,event_type,created_at) VALUES(?,?,?,?)",[$recipient,$event,$type,Database::now()])->rowCount())return;
        if($channels['inbox']){
            $prefix=$this->db->isMysql()?'INSERT IGNORE':'INSERT OR IGNORE';
            $this->db->run("$prefix INTO inbox_items(user_id,event_key,title,body,target_path,created_at) VALUES(?,?,?,?,?,?)",[$recipient,$event,$title,mb_substr($body,0,500),$path,Database::now()]);
        }
        $queue=new QueueService($this->db,$this->config);
        foreach(['email','push']as$channel){
            if(!$channels[$channel]||!($channel==='email'?$this->config['smtp']['enabled']:$this->config['wirepusher']['enabled']))continue;
            $queue->enqueue($recipient,$channel,'event_notification',['event_type'=>$type,'event_key'=>$event,'title'=>$title,'message'=>$body,'target_path'=>$path],$event.':'.$recipient.':'.$channel);
        }
    }
    public function delivery(array $payload,int $recipient,string $channel):?array
    {
        $user=$this->db->one('SELECT id,email,role FROM users WHERE id=? AND active=1',[$recipient]);if(!$user)return null;
        if(!($channel==='email'?$this->config['smtp']['enabled']:$this->config['wirepusher']['enabled']))return null;
        if($user['role']==='owner'&&!(new NotificationPreferences($this->db))->channels($recipient,$payload['event_type'])[$channel])return null;
        if($payload['event_type']==='system_alert'&&!(new \App\Core\OperationsService($this->db,$this->config))->relevant($payload['event_key'],$recipient))return null;
        if(in_array($payload['event_type'],['project_upcoming','service_upcoming'],true)&&!(new UpcomingService($this->db,$this->config))->relevant($payload['event_type'],$payload['event_key'],$recipient))return null;
        if(in_array($payload['event_type'],['task_overdue','invoice_overdue'],true)&&!(new OverdueService($this->db,$this->config))->relevant($payload['event_type'],$payload['event_key'],$recipient))return null;
        if($user['role']==='client'){
            if(!(new ClientNotificationPreferences($this->db))->channels($recipient,$payload['event_type'])[$channel])return null;
            if($channel!=='email'||!preg_match('~^/portal/projects/([1-9][0-9]*)$~D',$payload['target_path'],$m))return null;
            try{$project=(new \App\Portal\PortalService($this->db,new QueueService($this->db,$this->config),$this->config))->projectAccess((int)$m[1],$user);}
            catch(HttpError){return null;}
            if(preg_match('/^comment:([0-9]+)$/D',$payload['event_key'],$event)){
                $comment=$this->db->one("SELECT * FROM comments WHERE id=? AND project_id=? AND visibility='client'",[$event[1],$m[1]]);if(!$comment)return null;
                if($comment['task_id']&&(!$project['view_tasks']||!$this->db->one('SELECT id FROM tasks WHERE id=? AND project_id=? AND client_visible=1',[$comment['task_id'],$m[1]])))return null;
                $payload['message']=$comment['body'];
            }elseif(preg_match('/^request-reviewed:([0-9]+):/',$payload['event_key'],$event)){
                if(!$this->db->one('SELECT id FROM client_requests WHERE id=? AND project_id=? AND author_id=?',[$event[1],$m[1],$recipient]))return null;
            }else return null;
        }
        return ['recipient'=>$user['email'],'title'=>$payload['title'],'message'=>mb_substr($payload['message'],0,$channel==='push'?700:10000)."\n".rtrim($this->config['app']['base_url'],'/').$payload['target_path']];
    }
}
