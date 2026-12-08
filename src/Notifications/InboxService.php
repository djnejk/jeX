<?php
declare(strict_types=1);
namespace App\Notifications;
use App\Core\{Database,HttpError,Validator as V};
use App\Workspace\WorkspaceService;
final class InboxService
{
    public function __construct(private Database $db){}
    public function list(array $filters,array $user):array
    {
        $owner=WorkspaceService::requireOwner($user);$where=['user_id=?'];$args=[$owner];
        if(($filters['type']??'')!==''){
            $type=V::choice($filters['type'],[...array_keys(NotificationPreferences::EVENTS),'delivery_failed'],'type');
            if($type==='task_reminder'){$where[]="event_key LIKE 'task-reminder:%'";}
            elseif($type==='delivery_failed'){$where[]="event_key LIKE 'queue-failed:%'";}
            else{$where[]='EXISTS (SELECT 1 FROM notification_events n WHERE n.user_id=inbox_items.user_id AND n.event_key=inbox_items.event_key AND n.event_type=?)';$args[]=$type;}
        }
        if(($filters['source']??'')!==''){$source=V::choice($filters['source'],['tasks','projects','invoices','system'],'source');if($source==='system'){$where[]="target_path='/settings'";}else{$where[]='target_path LIKE ?';$args[]='/'.$source.'/%';}}
        if(($filters['status']??'')!==''){$where[]='status=?';$args[]=V::choice($filters['status'],['open','resolved','archived'],'status');}
        if(($filters['read']??'')!==''){$where[]='is_read=?';$args[]=V::integer($filters['read'],'read',0,1);}
        $q=V::text($filters['q']??'','q',150,false);if($q!==''){$where[]='(title LIKE ? OR body LIKE ?)';$args[]='%'.$q.'%';$args[]='%'.$q.'%';}
        $page=V::integer($filters['page']??1,'page',1,1000000);$size=V::integer($filters['per_page']??25,'per_page',1,100);$sql=implode(' AND ',$where);
        $total=(int)$this->db->run('SELECT COUNT(*) FROM inbox_items WHERE '.$sql,$args)->fetchColumn();$page=min($page,max(1,(int)ceil($total/$size)));$offset=($page-1)*$size;
        $data=$this->db->all("SELECT id,event_key,title,body,target_path,is_read,status,created_at FROM inbox_items WHERE $sql ORDER BY id DESC LIMIT $size OFFSET $offset",$args);
        $types=[];if($data){$keys=array_column($data,'event_key');$marks=implode(',',array_fill(0,count($keys),'?'));foreach($this->db->all("SELECT event_key,event_type FROM notification_events WHERE user_id=? AND event_key IN ($marks)",[$owner,...$keys])as$r)$types[$r['event_key']]=$r['event_type'];}
        foreach($data as&$row){$key=$row['event_key']??'';$row['event_type']=$types[$key]??(str_starts_with($key,'task-reminder:')?'task_reminder':(str_starts_with($key,'queue-failed:')?'delivery_failed':'other'));$row['event_label']=NotificationPreferences::EVENTS[$row['event_type']]['label']??($row['event_type']==='delivery_failed'?'Chyba doručení':'Další událost');$row['source']='system';$row['entity_type']=null;$row['entity_id']=null;if(preg_match('~\A/(tasks|projects|invoices)/([1-9][0-9]*)\z~D',$row['target_path']??'',$m)){$row['source']=$m[1];$row['entity_type']=$m[1];$row['entity_id']=(int)$m[2];}unset($row['event_key']);}unset($row);
        return ['data'=>$data,'meta'=>['total'=>$total,'page'=>$page,'per_page'=>$size,'unread'=>(int)$this->db->run("SELECT COUNT(*) FROM inbox_items WHERE user_id=? AND is_read=0 AND status='open'",[$owner])->fetchColumn()]];
    }
    public function bulk(array $input,array $user):int
    {
        $owner=WorkspaceService::requireOwner($user);$ids=$input['ids']??null;
        if(!is_array($ids)||!array_is_list($ids)||!count($ids)||count($ids)>100)throw new HttpError(422,'Vyberte 1 až 100 zpráv.');
        $ids=array_values(array_unique(array_map(fn($id)=>V::integer($id,'ids',1,PHP_INT_MAX),$ids)));
        $action=V::choice($input['action']??'',['read','unread','resolve','reopen','archive'],'action');$marks=implode(',',array_fill(0,count($ids),'?'));
        return $this->db->transaction(function()use($ids,$owner,$action,$marks){
            $rows=$this->db->all("SELECT id FROM inbox_items WHERE user_id=? AND id IN ($marks)".($this->db->isMysql()?' FOR UPDATE':''),[$owner,...$ids]);
            if(count($rows)!==count($ids))throw new HttpError(404,'Některá zpráva nebyla nalezena.');
            $set=match($action){'read'=>'is_read=1','unread'=>'is_read=0','resolve'=>"status='resolved'",'reopen'=>"status='open'",'archive'=>"status='archived'"};
            $this->db->run("UPDATE inbox_items SET $set WHERE user_id=? AND id IN ($marks)",[$owner,...$ids]);return count($ids);
        });
    }
}
