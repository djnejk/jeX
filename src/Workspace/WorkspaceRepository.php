<?php
declare(strict_types=1);
namespace App\Workspace;

use App\Core\{Database,HttpError,Validator as V};

final class WorkspaceRepository
{
    public const TABLES=['tasks','notes','projects','study_periods','subjects','clients'];
    public function __construct(public readonly Database $db) {}
    public function find(string $table, int $id, int $owner): array
    {
        $this->table($table);
        return $this->db->one("SELECT * FROM $table WHERE id=? AND owner_id=?",[$id,$owner]) ?? throw new HttpError(404,'Záznam nebyl nalezen.');
    }
    public function insert(string $table, array $data): int
    {
        $this->table($table);
        $cols=implode(',',array_keys($data));
        $marks=implode(',',array_fill(0,count($data),'?'));
        $this->db->run("INSERT INTO $table ($cols) VALUES ($marks)",array_values($data));
        return (int)$this->db->pdo->lastInsertId();
    }
    public function update(string $table,int $id,int $owner,int $version,array $data): void
    {
        $this->table($table);
        $sets=implode(',',array_map(fn($k)=>"$k=?",array_keys($data)));
        $statement=$this->db->run("UPDATE $table SET $sets,version=version+1 WHERE id=? AND owner_id=? AND version=?",[...array_values($data),$id,$owner,$version]);
        if($statement->rowCount()!==1) throw new HttpError(409,'Záznam mezitím změnil jiný požadavek. Obnovte stránku.');
    }
    public function list(string $table,int $owner,array $filters=[]): array
    {
        $this->table($table);
        foreach($filters as $key=>$value)if(!is_scalar($value))throw new HttpError(422,'Neplatný filtr.');
        $where=['owner_id=?'];$args=[$owner];
        if($table==='notes')foreach(['pinned','processed']as$flag)if(isset($filters[$flag])&&$filters[$flag]!==''){$where[]="$flag=?";$args[]=V::integer($filters[$flag],$flag,0,1);}
        if(in_array($table,['tasks','projects'],true)){
            $from=V::date($filters['due_from']??null,'due_from');$to=V::date($filters['due_to']??null,'due_to');
            if($from&&$to&&$from>$to)throw new HttpError(422,'Začátek období nesmí být po jeho konci.');
            foreach([['>=',$from],['<=',$to]]as[$op,$date])if($date){
                if($table==='projects'){$where[]="due_date $op ?";$args[]=$date;}
                else{
                    $local=new \DateTimeImmutable($date,new \DateTimeZone('Europe/Prague'));
                    $timedOp=$op==='>='?'>=':'<';if($op==='<=')$local=$local->modify('+1 day');
                    $where[]="(due_date $op ? OR due_at $timedOp ?)";$args[]=$date;$args[]=$local->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d H:i:s');
                }
            }
        }
        if(!empty($filters['q'])) { $where[]='(title LIKE ? OR description LIKE ?)'; $q='%'.str_replace(['!','%','_'],['!!','!%','!_'],mb_substr((string)$filters['q'],0,150)).'%'; $where[array_key_last($where)]="(title LIKE ? ESCAPE '!' OR description LIKE ? ESCAPE '!')"; $args[]=$q;$args[]=$q; }
        foreach(['status','project_id','subject_id','period_id','priority','category_id','type','client_id','task_id'] as $key) {
            $allowed=match($table){'tasks'=>['status','project_id','subject_id','priority'],'projects'=>['status','type','subject_id','client_id','priority'],'notes'=>['status','project_id','subject_id','category_id','task_id','client_id','period_id'],'subjects'=>['status','period_id'],default=>['status']};
            if(in_array($key,$allowed,true) && isset($filters[$key]) && $filters[$key]!==''){
                if($key==='priority'&&$filters[$key]==='high')$where[]="priority>=3 AND status NOT IN ('done','cancelled')";
                else{$where[]="$key=?";$args[]=$filters[$key];}
            }
        }
        if(!empty($filters['tag_id'])&&in_array($table,['tasks','notes','projects'],true)) {
            $type=['tasks'=>'task','notes'=>'note','projects'=>'project'][$table];
            $where[]="EXISTS (SELECT 1 FROM {$type}_tags r JOIN tags t ON t.id=r.tag_id WHERE r.{$type}_id=$table.id AND t.owner_id=? AND t.id=?)";
            $args[]=$owner;$args[]=$filters['tag_id'];
        }
        if($table==='tasks') {
            $local=new \DateTimeImmutable('today',new \DateTimeZone('Europe/Prague'));
            $today=$local->format('Y-m-d');
            $utc=static fn(\DateTimeImmutable $d)=>$d->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d H:i:s');
            switch($filters['when']??'') {
                case 'today':case 'tomorrow':case 'week':
                    $start=($filters['when']==='tomorrow')?$local->modify('+1 day'):$local;
                    $end=($filters['when']==='week')?$local->modify('monday next week'):$start->modify('+1 day');
                    $where[]='((due_date>=? AND due_date<?) OR (due_at>=? AND due_at<?))';
                    array_push($args,$start->format('Y-m-d'),$end->format('Y-m-d'),$utc($start),$utc($end));break;
                case 'overdue':$where[]="((due_date < ?) OR (due_at < ?)) AND status NOT IN ('done','cancelled')";$args[]=$today;$args[]=Database::now();break;
                case 'upcoming':$where[]="(due_date>=? OR due_at>=?) AND status NOT IN ('done','cancelled')";$args[]=$today;$args[]=$utc($local);break;
                case 'none':$where[]='due_date IS NULL AND due_at IS NULL';break;
            }
        }
        $clause=implode(' AND ',$where);
        $total=(int)$this->db->run("SELECT COUNT(*) FROM $table WHERE $clause",$args)->fetchColumn();
        $size=min(100,V::integer($filters['per_page']??30,'per_page',1,PHP_INT_MAX));$pages=(int)ceil($total/$size);
        $page=min(V::integer($filters['page']??1,'page',1,1000000),max(1,$pages));$offset=($page-1)*$size;
        $order=$table==='notes'?'pinned DESC,updated_at DESC,id DESC':'updated_at DESC,id DESC';
        if($table==='tasks')$order="CASE WHEN status IN ('done','cancelled') THEN 1 ELSE 0 END,priority DESC,COALESCE(due_date,due_at,'9999') ASC,id DESC";
        $sort=V::choice($filters['sort']??'default',['default','title','created_at','updated_at',...(in_array($table,['tasks','projects'],true)?['due','priority']:[])],'sort');
        $direction=strtoupper(V::choice($filters['direction']??'asc',['asc','desc'],'direction'));
        if($sort!=='default'){
            $column=$sort==='due'?($table==='tasks'?'COALESCE(due_date,due_at)':'due_date'):$sort;
            $order=($sort==='due'?"CASE WHEN $column IS NULL THEN 1 ELSE 0 END,":'')."$column $direction,id $direction";
        }
        $items=$this->db->all("SELECT * FROM $table WHERE $clause ORDER BY $order LIMIT $size OFFSET $offset",$args);
        if($table==='projects'&&$items){
            $ids=array_column($items,'id');$marks=implode(',',array_fill(0,count($ids),'?'));
            $progress=[];foreach($this->db->all("SELECT project_id,COUNT(*) AS total,SUM(CASE WHEN status='done' THEN 1 ELSE 0 END) AS done FROM tasks WHERE owner_id=? AND project_id IN ($marks) AND status<>'cancelled' GROUP BY project_id",[$owner,...$ids])as$r)$progress[$r['project_id']]=['total'=>(int)$r['total'],'done'=>(int)$r['done'],'percent'=>(int)round(100*(int)$r['done']/(int)$r['total'])];
            foreach($items as&$item)$item['progress']=$progress[$item['id']]??['total'=>0,'done'=>0,'percent'=>0];unset($item);
        }
        return ['data'=>$items,'meta'=>['page'=>$page,'per_page'=>$size,'total'=>$total,'pages'=>$pages,'sort'=>$sort,'direction'=>strtolower($direction)]];
    }
    public function activity(int $owner,string $action,string $entity,int $id,string $summary,?int $actor=null): void
    {
        $this->db->run('INSERT INTO activity_logs (owner_id,actor_id,action,entity_type,entity_id,summary,created_at) VALUES (?,?,?,?,?,?,?)',[$owner,$actor??$owner,$action,$entity,$id,mb_substr($summary,0,255),Database::now()]);
    }
    private function table(string $table): void { if(!in_array($table,self::TABLES,true))throw new \LogicException('Invalid repository table.'); }
}
