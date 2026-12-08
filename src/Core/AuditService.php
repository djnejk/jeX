<?php
declare(strict_types=1);
namespace App\Core;
use App\Workspace\WorkspaceService;
final class AuditService
{
    private const FIELDS=['status','priority','due_date','due_at','project_id','subject_id','client_id','period_id','pinned','processed','is_current','enabled','inbox','email','push','event_type','version','theme','vat_payer','currency','due_days','number_format','email_enabled','push_enabled'];
    public function __construct(private Database $db){}
    private function safe(array $row):array
    {
        $out=[];foreach(self::FIELDS as$key)if(array_key_exists($key,$row)&&(is_scalar($row[$key])||$row[$key]===null)){if(in_array($key,['enabled','inbox','email','push'],true)&&!in_array($row[$key],[null,0,1,'0','1',false,true],true))continue;$out[$key]=is_string($row[$key])?mb_substr($row[$key],0,80):$row[$key];}return $out;
    }
    public function record(int $actor,string $action,?string $entity,?int $id,array $before=[],array $after=[]):void
    {
        $context=['before'=>$this->safe($before),'after'=>$this->safe($after)];
        $this->db->run('INSERT INTO audit_logs(user_id,action,entity_type,entity_id,context,request_id,created_at) VALUES(?,?,?,?,?,?,?)',[$actor,$action,$entity,$id,json_encode($context,JSON_THROW_ON_ERROR),bin2hex(random_bytes(8)),Database::now()]);
    }
    public function list(array $filters,array $user):array
    {
        $owner=WorkspaceService::requireOwner($user);$source=Validator::choice($filters['source']??'activity',['activity','audit'],'source');$audit=$source==='audit';$table=$audit?'audit_logs':'activity_logs';$where=[$audit?'r.user_id=?':'r.owner_id=?'];$args=[$owner];
        $q=Validator::text($filters['q']??'','q',150,false);if($q!==''){$term='%'.str_replace(['!','%','_'],['!!','!%','!_'],$q).'%';$where[]=$audit?"r.action LIKE ? ESCAPE '!'":"(r.action LIKE ? ESCAPE '!' OR r.summary LIKE ? ESCAPE '!')";$args[]=$term;if(!$audit)$args[]=$term;}
        if(($filters['entity']??'')!==''){$where[]='r.entity_type=?';$args[]=Validator::text($filters['entity'],'entity',40);}
        if(($filters['entity_id']??'')!==''){$where[]='r.entity_id=?';$args[]=Validator::integer($filters['entity_id'],'entity_id',1,PHP_INT_MAX);}
        $from=Validator::date($filters['from']??null,'from');$to=Validator::date($filters['to']??null,'to');if($from&&$to&&$from>$to)throw new HttpError(422,'Začátek období nesmí být po jeho konci.');
        foreach([['>=',$from],['<',$to]]as[$op,$date])if($date){$local=new \DateTimeImmutable($date,new \DateTimeZone('Europe/Prague'));if($op==='<')$local=$local->modify('+1 day');$where[]="r.created_at $op ?";$args[]=$local->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d H:i:s');}
        $sql=implode(' AND ',$where);$total=(int)$this->db->run("SELECT COUNT(*) FROM $table r WHERE $sql",$args)->fetchColumn();$pages=(int)ceil($total/50);$page=min(Validator::integer($filters['page']??1,'page',1,1000000),max(1,$pages));$offset=($page-1)*50;
        $select=$audit?'r.id,r.action,r.entity_type,r.entity_id,r.context,r.created_at':'r.id,r.action,r.entity_type,r.entity_id,r.summary,r.created_at';$actor=$audit?'r.user_id':'r.actor_id';
        $rows=$this->db->all("SELECT $select,u.full_name AS actor FROM $table r LEFT JOIN users u ON u.id=$actor WHERE $sql ORDER BY r.id DESC LIMIT 50 OFFSET $offset",$args);
        if($audit)foreach($rows as&$row)$row['context']=$row['context']?json_decode($row['context'],true,16,JSON_THROW_ON_ERROR):null;unset($row);
        return ['data'=>$rows,'meta'=>['total'=>$total,'page'=>$page,'pages'=>$pages,'per_page'=>50,'source'=>$source]];
    }
}
