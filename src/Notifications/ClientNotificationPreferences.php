<?php
declare(strict_types=1);
namespace App\Notifications;
use App\Core\{Database,HttpError,Validator as V};

final class ClientNotificationPreferences
{
    public const EVENTS=['client_comment'=>'Nová zpráva k zakázce','client_request'=>'Odpověď na váš požadavek'];
    public function __construct(private Database $db){}
    private function account(int $id):bool
    {
        return (bool)$this->db->one("SELECT u.id FROM users u JOIN client_users cu ON cu.user_id=u.id JOIN clients c ON c.id=cu.client_id JOIN users o ON o.id=c.owner_id WHERE u.id=? AND u.role='client' AND u.active=1 AND c.status='active' AND o.active=1 AND o.role='owner'",[$id]);
    }
    private function client(array $user):int
    {
        if(($user['role']??'')!=='client'||!$this->account((int)$user['id']))throw new HttpError(403,'Nastavení je dostupné pouze aktivnímu klientskému účtu.');
        return (int)$user['id'];
    }
    public function channels(int $id,string $type):array
    {
        if(!isset(self::EVENTS[$type])||!$this->account($id))return ['inbox'=>false,'email'=>false,'push'=>false,'version'=>0];
        $row=$this->db->one('SELECT inbox_enabled,email_enabled,version FROM notification_preferences WHERE user_id=? AND event_type=?',[$id,$type]);
        return ['inbox'=>(bool)($row['inbox_enabled']??true),'email'=>(bool)($row['email_enabled']??true),'push'=>false,'version'=>(int)($row['version']??0)];
    }
    public function list(array $user):array
    {
        $id=$this->client($user);$result=[];
        foreach(self::EVENTS as$type=>$label)$result[]=['event_type'=>$type,'label'=>$label]+$this->channels($id,$type);
        return $result;
    }
    public function save(array $input,array $user):array
    {
        $id=$this->client($user);$type=V::choice($input['event_type']??'',array_keys(self::EVENTS),'event_type');
        foreach(['inbox','email']as$channel)if(!in_array($input[$channel]??null,[0,1,false,true],true))throw new HttpError(422,'Kanál musí být zapnutý nebo vypnutý.');
        if(isset($input['push'])&&!in_array($input['push'],[0,false],true))throw new HttpError(422,'WirePusher není pro klientský účet podporován.');
        return $this->db->transaction(function()use($id,$type,$input,$user){
            $this->db->one('SELECT id FROM users WHERE id=?'.($this->db->isMysql()?' FOR UPDATE':''),[$id]);$this->client($user);
            $current=$this->channels($id,$type);if(V::integer($input['version']??-1,'version',0,PHP_INT_MAX)!==$current['version'])throw new HttpError(409,'Nastavení bylo mezitím změněno. Obnovte stránku.');
            if($current['version'])$this->db->run('UPDATE notification_preferences SET inbox_enabled=?,email_enabled=?,push_enabled=0,version=version+1,updated_at=? WHERE user_id=? AND event_type=?',[(int)$input['inbox'],(int)$input['email'],Database::now(),$id,$type]);
            else $this->db->run('INSERT INTO notification_preferences(user_id,event_type,inbox_enabled,email_enabled,push_enabled,updated_at) VALUES(?,?,?,?,?,?)',[$id,$type,(int)$input['inbox'],(int)$input['email'],0,Database::now()]);
            $saved=$this->channels($id,$type);(new \App\Core\AuditService($this->db))->record($id,'client_preferences.updated','notification_preferences',null,$current+['event_type'=>$type],$saved+['event_type'=>$type]);return $saved;
        });
    }
}
