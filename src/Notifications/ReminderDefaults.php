<?php
declare(strict_types=1);
namespace App\Notifications;

use App\Core\{Database,HttpError,Validator as V};
use App\Workspace\WorkspaceService;

final class ReminderDefaults
{
    private const KEY='task_reminder_defaults';
    public function __construct(private Database $db) {}
    public function get(array $user):array
    {
        $owner=WorkspaceService::requireOwner($user);
        $row=$this->db->one('SELECT value FROM application_settings WHERE user_id=? AND setting_key=?',[$owner,self::KEY]);
        return $row?json_decode($row['value'],true,16,JSON_THROW_ON_ERROR):['enabled'=>0,'offsets'=>[60],'email_enabled'=>0,'push_enabled'=>0,'version'=>0];
    }
    private function flag(mixed $value):int
    {
        if(!in_array($value,[0,1,'0','1',false,true],true))throw new HttpError(422,'Přepínač musí být zapnutý nebo vypnutý.');
        return (int)(bool)$value;
    }
    public function save(array $input,array $user):array
    {
        $owner=WorkspaceService::requireOwner($user);
        $offsets=$input['offsets']??null;
        if(!is_array($offsets)||!array_is_list($offsets)||count($offsets)<1||count($offsets)>5)throw new HttpError(422,'Zadejte jeden až pět předstihů.');
        $offsets=array_map(fn($v)=>V::integer($v,'offsets',0,525600),$offsets);
        if(count(array_unique($offsets))!==count($offsets))throw new HttpError(422,'Předstihy se nesmějí opakovat.');
        sort($offsets,SORT_NUMERIC);
        $data=['enabled'=>$this->flag($input['enabled']??0),'offsets'=>$offsets,'email_enabled'=>$this->flag($input['email_enabled']??0),'push_enabled'=>$this->flag($input['push_enabled']??0)];
        return $this->db->transaction(function()use($user,$owner,$input,$data){
            $this->db->one('SELECT id FROM users WHERE id=?'.($this->db->isMysql()?' FOR UPDATE':''),[$owner]);
            $current=$this->get($user);
            if(V::integer($input['version']??-1,'version',0,PHP_INT_MAX)!==$current['version'])throw new HttpError(409,'Předvolby byly mezitím změněny. Obnovte stránku.');
            $data['version']=$current['version']+1;$json=json_encode($data,JSON_THROW_ON_ERROR);
            if($current['version'])$this->db->run('UPDATE application_settings SET value=? WHERE user_id=? AND setting_key=?',[$json,$owner,self::KEY]);
            else $this->db->run('INSERT INTO application_settings(user_id,setting_key,value) VALUES(?,?,?)',[$owner,self::KEY,$json]);
            (new \App\Core\AuditService($this->db))->record($owner,'settings.reminder_defaults','users',$owner,$current,$data);
            return $data;
        });
    }
    // Called exactly once, inside the new task transaction. Existing tasks are untouched.
    public function apply(array $task,array $user,mixed $apply=1):void
    {
        if(!$this->flag($apply))return;
        $settings=$this->get($user);if(!$settings['enabled'])return;
        $service=new ReminderService($this->db);
        foreach($settings['offsets']as$offset)$service->save((int)$task['id'],['offset_minutes'=>$offset,'email_enabled'=>$settings['email_enabled'],'push_enabled'=>$settings['push_enabled']],$user);
    }
}
