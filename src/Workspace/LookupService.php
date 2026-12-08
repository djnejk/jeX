<?php
declare(strict_types=1);
namespace App\Workspace;
use App\Core\{Database,HttpError,Validator as V};
final class LookupService
{
    public const TABLES=['tasks','notes','projects','study_periods','subjects','clients','note_categories','tags'];
    public function __construct(private Database $db){}
    public function list(string $table,array $input,array $user):array
    {
        $owner=WorkspaceService::requireOwner($user);if(!in_array($table,self::TABLES,true))throw new HttpError(404,'Neznámý výběr.');
        foreach($input as$v)if(!is_scalar($v))throw new HttpError(422,'Neplatný filtr výběru.');
        $where=['owner_id=?'];$args=[$owner];
        if(isset($input['ids'])&&$input['ids']!==''){
            $ids=explode(',',V::text($input['ids'],'ids',2100));if(count($ids)>100)throw new HttpError(422,'Výběr podporuje nejvýše 100 ID.');
            $ids=array_values(array_unique(array_map(fn($id)=>V::integer($id,'ids',1,PHP_INT_MAX),$ids)));$where[]='id IN ('.implode(',',array_fill(0,count($ids),'?')).')';array_push($args,...$ids);
        }
        $q=V::text($input['q']??'','q',150,false);if($q!==''){$where[]="title LIKE ? ESCAPE '!'";$args[]='%'.str_replace(['!','%','_'],['!!','!%','!_'],$q).'%';}
        foreach(['project_id'=>['tasks','notes'],'client_id'=>['projects'],'subject_id'=>['projects','tasks','notes'],'period_id'=>['subjects']]as$key=>$tables)if(isset($input[$key])&&$input[$key]!==''){
            if(!in_array($table,$tables,true))throw new HttpError(422,'Kontext neodpovídá výběru.');$where[]="$key=?";$args[]=V::integer($input[$key],$key,1,PHP_INT_MAX);
        }
        if(isset($input['type'])&&$input['type']!==''){if($table!=='projects')throw new HttpError(422,'Typ neodpovídá výběru.');$where[]='type=?';$args[]=V::choice($input['type'],['personal','school','order'],'type');}
        $sql=implode(' AND ',$where);$total=(int)$this->db->run("SELECT COUNT(*) FROM $table WHERE $sql",$args)->fetchColumn();
        $size=isset($input['ids'])?100:50;$pages=(int)ceil($total/$size);$page=min(V::integer($input['page']??1,'page',1,1000000),max(1,$pages));$offset=($page-1)*$size;
        return ['data'=>$this->db->all("SELECT id,title FROM $table WHERE $sql ORDER BY title,id LIMIT $size OFFSET $offset",$args),'meta'=>['total'=>$total,'page'=>$page,'pages'=>$pages,'per_page'=>$size]];
    }
}
