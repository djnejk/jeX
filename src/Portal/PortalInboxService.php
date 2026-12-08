<?php
declare(strict_types=1);
namespace App\Portal;
use App\Core\{Database,HttpError,Validator as V};
use App\Notifications\QueueService;
final class PortalInboxService
{
    public function __construct(private Database $db,private array $config){}
    private function visible(array $row,array $user):?array
    {
        if(!preg_match('~\A/portal/projects/([1-9][0-9]*)\z~D',$row['target_path']??'',$path))return null;
        try{$p=(new PortalService($this->db,new QueueService($this->db,$this->config),$this->config))->projectAccess((int)$path[1],$user);}catch(HttpError){return null;}
        if(preg_match('/\Acomment:([1-9][0-9]*)\z/D',$row['event_key'],$m)){
            $c=$this->db->one("SELECT body,task_id FROM comments WHERE id=? AND project_id=? AND visibility='client'",[$m[1],$p['id']]);if(!$c)return null;
            if($c['task_id']&&(!$p['view_tasks']||!$this->db->one('SELECT id FROM tasks WHERE id=? AND project_id=? AND client_visible=1',[$c['task_id'],$p['id']])))return null;
            $row['body']=mb_substr($c['body'],0,500);
        }elseif(preg_match('/\Arequest-reviewed:([1-9][0-9]*):(approved|rejected|converted)\z/D',$row['event_key'],$m)){
            $r=$this->db->one('SELECT title,response,status FROM client_requests WHERE id=? AND project_id=? AND author_id=?',[$m[1],$p['id'],$user['id']]);if(!$r||$r['status']!==$m[2])return null;$row['body']=mb_substr($r['title'].($r['response']?"\n".$r['response']:''),0,500);
        }else return null;
        return array_intersect_key($row,array_flip(['id','title','body','target_path','created_at','is_read']));
    }
    public function list(array $input,array $user):array
    {
        if(!in_array($user['role']??'',['client','owner'],true))throw new HttpError(403,'Přístup není povolen.');
        $cursor=isset($input['cursor'])?V::integer($input['cursor'],'cursor',1,PHP_INT_MAX):PHP_INT_MAX;$out=[];$scanned=0;$more=false;
        do{
            $rows=$this->db->all("SELECT id,event_key,title,body,target_path,created_at,is_read FROM inbox_items WHERE user_id=? AND status='open' AND id<? ORDER BY id DESC LIMIT 100",[$user['id'],$cursor]);$more=count($rows)===100;
            foreach($rows as$row){$cursor=(int)$row['id'];$scanned++;$visible=$this->visible($row,$user);if($visible)$out[]=$visible;if(count($out)===50){$more=true;break 2;}if($scanned>=1000){$more=true;break 2;}}
        }while($more);
        return ['items'=>$out,'next_cursor'=>$more?$cursor:null,'has_more'=>$more];
    }
}
