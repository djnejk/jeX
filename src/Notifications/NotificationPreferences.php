<?php
declare(strict_types=1);
namespace App\Notifications;
use App\Core\{Database,HttpError,Validator as V};
use App\Workspace\WorkspaceService;

final class NotificationPreferences
{
    public const EVENTS=[
        'project_upcoming'=>['label'=>'Projekt do 3 dnů před termínem','inbox'=>1,'email'=>0,'push'=>0],
        'service_upcoming'=>['label'=>'Období služby do 7 dnů','inbox'=>1,'email'=>0,'push'=>0],
        'task_reminder'=>['label'=>'Nastavená připomínka úkolu','inbox'=>1,'email'=>1,'push'=>1],
        'system_alert'=>['label'=>'Provozní upozornění','inbox'=>1,'email'=>0,'push'=>0],
        'task_overdue'=>['label'=>'Úkol po termínu','inbox'=>1,'email'=>0,'push'=>0],
        'invoice_overdue'=>['label'=>'Faktura po splatnosti','inbox'=>1,'email'=>0,'push'=>0],
        'client_comment'=>['label'=>'Nový komentář klienta','inbox'=>1,'email'=>1,'push'=>1],
        'client_request'=>['label'=>'Nový požadavek klienta','inbox'=>1,'email'=>1,'push'=>1],
        'recurring_created'=>['label'=>'Vytvoření pravidelné faktury','inbox'=>1,'email'=>0,'push'=>0],
        'recurring_reminder'=>['label'=>'Připomenutí pravidelné služby','inbox'=>1,'email'=>0,'push'=>0],
    ];
    public function __construct(private Database $db){}
    public function channels(int $owner,string $type):array
    {
        $default=self::EVENTS[$type]??throw new \InvalidArgumentException('Unsupported notification event.');
        $row=$this->db->one('SELECT inbox_enabled,email_enabled,push_enabled,version FROM notification_preferences WHERE user_id=? AND event_type=?',[$owner,$type]);
        return ['inbox'=>(bool)($row['inbox_enabled']??$default['inbox']),'email'=>(bool)($row['email_enabled']??$default['email']),'push'=>(bool)($row['push_enabled']??$default['push']),'version'=>(int)($row['version']??0)];
    }
    public function list(array $user):array
    {
        $owner=WorkspaceService::requireOwner($user);$result=[];
        foreach(self::EVENTS as$type=>$meta)$result[]=['event_type'=>$type,'label'=>$meta['label'],'inbox_required'=>in_array($type,['task_reminder','system_alert'],true)]+$this->channels($owner,$type);
        return $result;
    }
    public function save(array $input,array $user):array
    {
        $owner=WorkspaceService::requireOwner($user);$type=V::choice($input['event_type']??'',array_keys(self::EVENTS),'event_type');
        $channels=[];foreach(['inbox','email','push']as$channel){if(!in_array($input[$channel]??null,[0,1,false,true],true))throw new HttpError(422,'Kanál musí být zapnutý nebo vypnutý.');$channels[$channel]=(int)(bool)$input[$channel];}
        if(in_array($type,['task_reminder','system_alert'],true)&&!$channels['inbox'])throw new HttpError(422,'Tato událost vždy zůstává také v inboxu.');
        return $this->db->transaction(function()use($input,$owner,$type,$channels){
            $this->db->one('SELECT id FROM users WHERE id=?'.($this->db->isMysql()?' FOR UPDATE':''),[$owner]);
            $current=$this->channels($owner,$type);$version=V::integer($input['version']??-1,'version',0,PHP_INT_MAX);
            if($version!==$current['version'])throw new HttpError(409,'Nastavení bylo mezitím změněno. Obnovte stránku.');
            if($version)$this->db->run('UPDATE notification_preferences SET inbox_enabled=?,email_enabled=?,push_enabled=?,version=version+1,updated_at=? WHERE user_id=? AND event_type=?',[$channels['inbox'],$channels['email'],$channels['push'],Database::now(),$owner,$type]);
            else $this->db->run('INSERT INTO notification_preferences(user_id,event_type,inbox_enabled,email_enabled,push_enabled,updated_at) VALUES(?,?,?,?,?,?)',[$owner,$type,$channels['inbox'],$channels['email'],$channels['push'],Database::now()]);
            $saved=$this->channels($owner,$type);(new \App\Core\AuditService($this->db))->record($owner,'notification_preferences.updated','notification_preferences',null,$current+['event_type'=>$type],$saved+['event_type'=>$type]);return $saved;
        });
    }
}
