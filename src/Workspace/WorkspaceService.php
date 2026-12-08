<?php
declare(strict_types=1);
namespace App\Workspace;

use App\Core\{Database,HttpError,Validator as V};

final class WorkspaceService
{
    public const TASK_STATES=['new','planned','in_progress','waiting','done','cancelled'];
    public const PROJECT_STATES=['idea','planned','active','paused','done','cancelled','archived'];
    public function __construct(private WorkspaceRepository $repo) {}
    public static function requireOwner(array $user): int
    {
        if(($user['role']??'')!=='owner')throw new HttpError(403,'Tato část je dostupná pouze vlastníkovi.');
        return (int)$user['id'];
    }
    public function save(string $table,array $input,array $user,?int $id=null): array
    {
        $owner=self::requireOwner($user);
        $old=$id ? $this->repo->find($table,$id,$owner):[];
        unset($input['id'],$input['owner_id'],$input['created_at'],$input['updated_at'],$input['completed_at'],$input['converted_task_id']);
        $merged=array_replace($old,$input);
        if(in_array($table,['tasks','notes'],true)&&$old&&array_key_exists('project_id',$input)&&$input['project_id']!=$old['project_id'])$merged['client_visible']=0;
        $data=$this->validate($table,$merged,$owner);
        if($table==='tasks' && $old && $old['project_id']!=$data['project_id'])$data['client_visible']=0;
        if($table==='notes' && $old && $old['project_id']!=$data['project_id'])$data['client_visible']=0;
        if($table==='tasks'&&$old&&$old['project_id']!=$data['project_id']&&$this->repo->db->one('SELECT id FROM billing_items WHERE task_id=? LIMIT 1',[$id]))throw new HttpError(409,'Úkol navázaný na cenovou položku nelze přesunout do jiné zakázky.');
        return $this->repo->db->transaction(function()use($table,$input,$owner,$id,$old,$data,$user):array {
            if($table==='study_periods' && !empty($data['is_current'])) {
                // Owner row serializes concurrent current-period changes.
                $this->repo->db->one('SELECT id FROM users WHERE id=?'.($this->repo->db->isMysql()?' FOR UPDATE':''),[$owner]);
                $this->repo->db->run('UPDATE study_periods SET is_current=0,version=version+1 WHERE owner_id=? AND is_current=1'.($id?' AND id<>?':''),$id?[$owner,$id]:[$owner]);
            }
            $data['updated_at']=Database::now();
            if($id) {
                $version=V::integer($input['version']??0,'version',1,PHP_INT_MAX);
                $this->repo->update($table,$id,$owner,$version,$data);
            } else {
                $data['owner_id']=$owner;$data['created_at']=Database::now();
                $id=$this->repo->insert($table,$data);
            }
            if(array_key_exists('tags',$input))(new TaxonomyService($this->repo->db))->attach($table,$id,$owner,$input['tags']);
            $this->repo->activity($owner,$old?'updated':'created',$table,$id,$data['title']?:mb_substr($data['description'],0,80));
            $saved=$this->repo->find($table,$id,$owner);
            (new \App\Core\AuditService($this->repo->db))->record($owner,$old?'entity.updated':'entity.created',$table,$id,$old,$saved);
            if($table==='tasks'){
                if(!$old)(new \App\Notifications\ReminderDefaults($this->repo->db))->apply($saved,$user,$input['apply_default_reminders']??1);
                (new \App\Notifications\ReminderService($this->repo->db))->synchronize($saved);
            }
            return $saved;
        });
    }
    private function validate(string $table,array $i,int $owner): array
    {
        if(!in_array($table,WorkspaceRepository::TABLES,true))throw new HttpError(404,'Neznámý modul.');
        $d=['title'=>V::text($i['title']??'','title',190,$table!=='notes'),'description'=>V::text($i['description']??'','description',50000,false)];
        $states=match($table){'tasks'=>self::TASK_STATES,'projects'=>self::PROJECT_STATES,default=>['active','archived']};
        $d['status']=V::choice($i['status']??($table==='tasks'?'new':($table==='projects'?'idea':'active')),$states,'status');
        if(in_array($table,['tasks','projects'],true)) {
            $d['priority']=V::integer($i['priority']??2,'priority',0,4);
            $d['start_date']=V::date($i['start_date']??null,'start_date');
            $d['due_date']=V::date($i['due_date']??null,'due_date');
            if($d['start_date'] && $d['due_date'] && $d['start_date']>$d['due_date'])throw new HttpError(422,'Termín nesmí být před začátkem.');
            $d['completed_at']=$d['status']==='done'?($i['completed_at']??Database::now()):null;
            $d['subject_id']=$this->reference($i['subject_id']??null,'subjects',$owner);
        }
        if($table==='tasks') {
            $d['client_description']=V::text($i['client_description']??'','client_description',50000,false);
            $d['client_visible']=!empty($i['client_visible'])?1:0;
            $d['project_id']=$this->reference($i['project_id']??null,'projects',$owner);
            $d['due_at']=null;
            if(!empty($i['due_local'])) {
                if($d['due_date']) throw new HttpError(422,'Vyberte buď celodenní datum, nebo přesný čas.');
                $local=V::text($i['due_local'],'due_local',16);
                $d['due_at']=\App\Core\LocalTime::utc($local,V::choice($i['due_occurrence']??'earlier',['earlier','later'],'due_occurrence'));
            } elseif(!empty($i['due_at']) && !$d['due_date']) {
                $date=\DateTimeImmutable::createFromFormat('!Y-m-d H:i:s',(string)$i['due_at'],new \DateTimeZone('UTC'));
                if(!$date || $date->format('Y-m-d H:i:s')!==$i['due_at'])throw new HttpError(422,'Neplatný UTC čas.');
                $d['due_at']=$i['due_at'];
            }
            $d['estimated_minutes']=($i['estimated_minutes']??'')!=='' && $i['estimated_minutes']!==null ? V::integer($i['estimated_minutes'],'estimated_minutes',0,1000000):null;
            if($d['project_id']) {
                $project=$this->repo->find('projects',$d['project_id'],$owner);
                if($d['subject_id'] && $d['subject_id']!=(int)$project['subject_id'])throw new HttpError(422,'Předmět neodpovídá projektu.');
                $d['subject_id']=$project['subject_id'];
                if($d['client_visible'] && $project['type']!=='order')throw new HttpError(422,'Klientovi lze zpřístupnit pouze úkol zakázky.');
            }
            elseif($d['client_visible'])throw new HttpError(422,'Viditelný úkol musí být přiřazen zakázce.');
        }
        if($table==='projects') {
            $d['summary']=V::text($i['summary']??'','summary',500,false);$d['icon']=V::choice($i['icon']??'projects',['projects','orders','school','tasks','notes','calendar','settings'],'icon');
            $d['client_description']=V::text($i['client_description']??'','client_description',50000,false);
            $d['type']=V::choice($i['type']??'personal',['personal','school','order'],'type');
            $d['client_id']=$this->reference($i['client_id']??null,'clients',$owner);
            if($d['type']==='school' && !$d['subject_id'])throw new HttpError(422,'Školní projekt musí mít předmět.');
            if($d['type']==='order' && !$d['client_id'])throw new HttpError(422,'Zakázka musí mít klienta.');
            if($d['type']!=='school' && $d['subject_id'])throw new HttpError(422,'Předmět patří jen ke školnímu projektu.');
            if($d['type']!=='order' && $d['client_id'])throw new HttpError(422,'Klient patří jen k zakázce.');
            // Context may not change while dependent work exists.
            if(isset($i['id'])) {
                $old=$this->repo->find('projects',(int)$i['id'],$owner);
                if($old['type']!==$d['type'] || $old['subject_id']!=$d['subject_id'] || $old['client_id']!=$d['client_id']) {
                    if($this->repo->db->one('SELECT id FROM tasks WHERE project_id=? LIMIT 1',[$i['id']]))throw new HttpError(409,'Projekt s úkoly nemůže změnit typ ani kontext.');
                    foreach(['project_permissions','sharing_tokens','comments','client_requests','invoices','recurring_services','billing_items','project_costs']as$related)if($this->repo->db->one("SELECT project_id FROM $related WHERE project_id=? LIMIT 1",[$i['id']]))throw new HttpError(409,'Zakázka s klientským přístupem, komunikací nebo financemi nemůže změnit typ ani klienta.');
                }
            }
        }
        if(in_array($table,['projects','subjects'],true)) {
            $color=V::text($i['color']??'#7367f0','color',7);
            if(!preg_match('/^#[0-9a-f]{6}$/iD',$color))throw new HttpError(422,'Neplatná barva.');
            $d['color']=$color;
        }
        if($table==='study_periods') {
            $d['start_date']=V::date($i['start_date']??null,'start_date');$d['end_date']=V::date($i['end_date']??null,'end_date');
            if($d['start_date'] && $d['end_date'] && $d['start_date']>$d['end_date'])throw new HttpError(422,'Konec období nesmí být před začátkem.');
            $d['is_current']=!empty($i['is_current'])?1:0;
            if($d['status']==='archived')$d['is_current']=0;
        }
        if($table==='subjects') {
            $d['period_id']=$this->reference($i['period_id']??null,'study_periods',$owner)??throw new HttpError(422,'Vyberte studijní období.');
            $d['abbreviation']=V::text($i['abbreviation']??'','abbreviation',30,false);$d['teacher']=V::text($i['teacher']??'','teacher',190,false);
        }
        if($table==='notes') {
            $d['client_visible']=!empty($i['client_visible'])?1:0;
            if($d['description']==='' && $d['title']==='')throw new HttpError(422,'Napište alespoň obsah poznámky.');
            foreach(['project_id'=>'projects','subject_id'=>'subjects','task_id'=>'tasks','client_id'=>'clients','period_id'=>'study_periods'] as $key=>$target)$d[$key]=$this->reference($i[$key]??null,$target,$owner);
            $d['category_id']=null;
            if(!empty($i['quick'])) {
                $category=$this->repo->db->one('SELECT id FROM note_categories WHERE owner_id=? AND system_key=?',[$owner,'quick']);
                if(!$category)throw new HttpError(422,'Chybí systémová kategorie.');
                $d['category_id']=(int)$category['id'];
            } elseif(!empty($i['category_id'])) {
                $category=$this->repo->db->one('SELECT id FROM note_categories WHERE id=? AND owner_id=?',[$i['category_id'],$owner]);
                if(!$category)throw new HttpError(404,'Kategorie nebyla nalezena.');
                $d['category_id']=(int)$category['id'];
            }
            foreach(['pinned','processed'] as $key)$d[$key]=!empty($i[$key])?1:0;
            if($d['title']==='' && (!$d['category_id'] || !$this->repo->db->one('SELECT id FROM note_categories WHERE id=? AND system_key=?',[$d['category_id'],'quick'])))throw new HttpError(422,'Vyplňte název poznámky, nebo zvolte kategorii Rychlá myšlenka.',['title'=>'Název je povinný mimo rychlé myšlenky.']);
            if($d['task_id']) {
                $task=$this->repo->find('tasks',$d['task_id'],$owner);
                foreach(['project_id','subject_id']as$key) {
                    if($d[$key] && $d[$key]!=$task[$key])throw new HttpError(422,'Kontext poznámky neodpovídá vybranému úkolu.');
                    $d[$key]=$task[$key];
                }
            }
            if($d['project_id']) {
                $project=$this->repo->find('projects',$d['project_id'],$owner);
                foreach(['subject_id','client_id']as$key) {
                    if($d[$key] && $d[$key]!=$project[$key])throw new HttpError(422,'Kontext poznámky neodpovídá vybranému projektu.');
                    $d[$key]=$project[$key];
                }
            }
            if($d['subject_id']) {
                $subject=$this->repo->find('subjects',$d['subject_id'],$owner);
                if($d['period_id'] && $d['period_id']!=$subject['period_id'])throw new HttpError(422,'Předmět nepatří do vybraného období.');
                $d['period_id']=$subject['period_id'];
            }
            if($d['client_visible'] && (!$d['project_id'] || $this->repo->find('projects',(int)$d['project_id'],$owner)['type']!=='order'))throw new HttpError(422,'Klientská poznámka musí patřit k zakázce.');
        }
        if($table==='clients') {
            $d['vat_payer']=V::integer($i['vat_payer']??0,'vat_payer',0,1);
            $d['type']=V::choice($i['type']??'company',['person','entrepreneur','company'],'type');
            foreach(['contact_name'=>190,'email'=>190,'billing_email'=>190,'phone'=>50,'website'=>255,'street'=>190,'city'=>100,'postal_code'=>20,'country'=>2,'company_id'=>30,'vat_id'=>30] as $key=>$max)$d[$key]=V::text($i[$key]??($key==='country'?'CZ':''),$key,$max,false);
            foreach(['email','billing_email'] as $key)if($d[$key]!=='' && !filter_var($d[$key],FILTER_VALIDATE_EMAIL))throw new HttpError(422,'Neplatný e-mail.',[$key=>'Zkontrolujte adresu.']);
            if($d['website']!=='' && (!filter_var($d['website'],FILTER_VALIDATE_URL) || !preg_match('~^https?://~i',$d['website'])))throw new HttpError(422,'Web musí být platná http(s) adresa.');
        }
        return $d;
    }
    private function reference(mixed $id,string $table,int $owner): ?int
    {
        if($id===null || $id==='')return null;
        $id=V::integer($id,$table,1,PHP_INT_MAX);
        $this->repo->find($table,$id,$owner);
        return $id;
    }
    public function checklist(int $taskId,array $input,array $user,?int $itemId=null,bool $delete=false): array
    {
        $owner=self::requireOwner($user);$this->repo->find('tasks',$taskId,$owner);
        return $this->repo->db->transaction(function()use($taskId,$input,$owner,$itemId,$delete) {
            if($itemId) {
                $item=$this->repo->db->one('SELECT * FROM task_checklist_items WHERE id=? AND task_id=?'.($this->repo->db->isMysql()?' FOR UPDATE':''),[$itemId,$taskId])??throw new HttpError(404,'Položka nebyla nalezena.');
                if($delete)$this->repo->db->run('DELETE FROM task_checklist_items WHERE id=? AND task_id=?',[$itemId,$taskId]);
                else $this->repo->db->run('UPDATE task_checklist_items SET title=?,completed=?,position=? WHERE id=? AND task_id=?',[V::text($input['title']??$item['title'],'title'),!empty($input['completed'])?1:0,V::integer($input['position']??$item['position'],'position',0,100000),$itemId,$taskId]);
            } else $this->repo->db->run('INSERT INTO task_checklist_items (task_id,title,position) VALUES (?,?,?)',[$taskId,V::text($input['title']??'','title'),V::integer($input['position']??0,'position',0,100000)]);
            $this->repo->activity($owner,'checklist.updated','tasks',$taskId,'Změna checklistu');
            return $this->repo->db->all('SELECT * FROM task_checklist_items WHERE task_id=? ORDER BY position,id',[$taskId]);
        });
    }
    public function backlog(int $projectId,array $input,array $user,?int $itemId=null): array
    {
        $owner=self::requireOwner($user);$this->repo->find('projects',$projectId,$owner);
        $title=V::text($input['title']??'','title');$desc=V::text($input['description']??'','description',50000,false);
        $status=V::choice($input['status']??'active',['active','done','archived'],'status');$position=V::integer($input['position']??0,'position',0,100000);$priority=V::integer($input['priority']??2,'priority',0,4);
        return $this->repo->db->transaction(function()use($projectId,$input,$owner,$itemId,$title,$desc,$status,$position,$priority) {
            if($itemId) {
                $version=V::integer($input['version']??0,'version',1,PHP_INT_MAX);
                $old=$this->repo->db->one('SELECT * FROM project_backlog_items WHERE id=? AND project_id=?',[$itemId,$projectId])??throw new HttpError(404,'Položka nebyla nalezena.');
                if($old['converted_task_id'])throw new HttpError(409,'Položka již byla převedena.');
                if($this->repo->db->run('UPDATE project_backlog_items SET title=?,description=?,status=?,position=?,priority=?,version=version+1 WHERE id=? AND project_id=? AND version=?',[$title,$desc,$status,$position,$priority,$itemId,$projectId,$version])->rowCount()!==1)throw new HttpError(409,'Položka byla mezitím změněna.');
            } else $this->repo->db->run('INSERT INTO project_backlog_items (project_id,title,description,status,position,priority,created_at) VALUES (?,?,?,?,?,?,?)',[$projectId,$title,$desc,$status,$position,$priority,Database::now()]);
            $this->repo->activity($owner,'backlog.updated','projects',$projectId,$title);
            return $this->repo->db->all('SELECT * FROM project_backlog_items WHERE project_id=? ORDER BY position,id',[$projectId]);
        });
    }
    public function convert(string $source,int $id,array $input,array $user): array
    {
        $owner=self::requireOwner($user);
        unset($input['id'],$input['owner_id'],$input['created_at'],$input['updated_at'],$input['completed_at']);
        if(!in_array($source,['notes','project_backlog_items'],true))throw new HttpError(404,'Zdroj nebyl nalezen.');
        return $this->repo->db->transaction(function()use($source,$id,$input,$user,$owner) {
            $sql=$source==='notes'?'SELECT n.* FROM notes n WHERE n.id=? AND n.owner_id=?':'SELECT n.* FROM project_backlog_items n JOIN projects p ON p.id=n.project_id WHERE n.id=? AND p.owner_id=?';
            $row=$this->repo->db->one($sql.($this->repo->db->isMysql()?' FOR UPDATE':''),[$id,$owner])??throw new HttpError(404,'Zdroj nebyl nalezen.');
            if($row['converted_task_id'])throw new HttpError(409,'Tato položka už má vytvořený úkol.');
            if($row['status']!=='active')throw new HttpError(409,'Převést lze pouze aktivní položku.');
            $data=$this->validate('tasks',array_replace(['title'=>$row['title']?:mb_substr($row['description'],0,100),'description'=>$row['description'],'project_id'=>$row['project_id']??null,'subject_id'=>$row['subject_id']??null,'priority'=>$row['priority']??2],$input),$owner);
            $data['owner_id']=$owner;$data['created_at']=$data['updated_at']=Database::now();
            $task=$this->repo->insert('tasks',$data);
            (new \App\Notifications\ReminderDefaults($this->repo->db))->apply(['id'=>$task]+$data,$user,$input['apply_default_reminders']??1);
            (new TaxonomyService($this->repo->db))->attach('tasks',$task,$owner,$input['tags']??($source==='notes'?(new TaxonomyService($this->repo->db))->names('notes',$id,$owner):''));
            $this->repo->db->run("UPDATE $source SET converted_task_id=?,version=version+1".($source==='notes'?',processed=1':",status='converted'").' WHERE id=? AND converted_task_id IS NULL',[$task,$id]);
            $this->repo->activity($owner,'converted','tasks',$task,$data['title']);
            return $this->repo->find('tasks',$task,$owner);
        });
    }
    public function backlogList(int $project,array $input,array $user):array
    {
        $owner=self::requireOwner($user);$this->repo->find('projects',$project,$owner);$where=['project_id=?'];$args=[$project];
        if(($input['status']??'')!==''){$where[]='status=?';$args[]=V::choice($input['status'],['active','done','archived','converted'],'status');}
        $q=V::text($input['q']??'','q',150,false);if($q!==''){$where[]="(title LIKE ? ESCAPE '!' OR description LIKE ? ESCAPE '!')";$term='%'.str_replace(['!','%','_'],['!!','!%','!_'],$q).'%';$args[]=$term;$args[]=$term;}
        $sql=implode(' AND ',$where);$total=(int)$this->repo->db->run('SELECT COUNT(*) FROM project_backlog_items WHERE '.$sql,$args)->fetchColumn();$size=V::integer($input['per_page']??50,'per_page',1,100);$pages=(int)ceil($total/$size);$page=min(V::integer($input['page']??1,'page',1,1000000),max(1,$pages));$offset=($page-1)*$size;
        return ['data'=>$this->repo->db->all("SELECT * FROM project_backlog_items WHERE $sql ORDER BY position,id LIMIT $size OFFSET $offset",$args),'meta'=>['total'=>$total,'page'=>$page,'pages'=>$pages,'per_page'=>$size]];
    }
    public function backlogItem(int $project,int $item,array $user):array
    {
        $this->repo->find('projects',$project,self::requireOwner($user));return $this->repo->db->one('SELECT * FROM project_backlog_items WHERE id=? AND project_id=?',[$item,$project])??throw new HttpError(404,'Nápad nebyl nalezen.');
    }
    public function detail(string $table,int $id,array $user,array $filters=[]): array
    {
        $owner=self::requireOwner($user);$row=$this->repo->find($table,$id,$owner);$extra=[];
        if(in_array($table,['tasks','notes','projects'],true))$row['tags']=(new TaxonomyService($this->repo->db))->names($table,$id,$owner);
        if($table==='notes')$extra['rendered_content']=(string)(new \League\CommonMark\CommonMarkConverter(['html_input'=>'escape','allow_unsafe_links'=>false,'max_nesting_level'=>20,'max_delimiters_per_line'=>200]))->convert($row['description']);
        if($table==='tasks')$extra['checklist']=$this->repo->db->all('SELECT * FROM task_checklist_items WHERE task_id=? ORDER BY position,id',[$id]);
        if($table==='projects') {
            foreach(['tasks','notes']as$relatedTable){$list=$this->repo->list($relatedTable,$owner,['project_id'=>$id,'per_page'=>100]);$extra[$relatedTable]=$list['data'];$extra[$relatedTable.'_meta']=$list['meta'];}
            $backlog=$this->backlogList($id,['page'=>$filters['backlog_page']??1],$user);$extra['backlog']=$backlog['data'];$extra['backlog_meta']=$backlog['meta'];
            $extra['progress']=$this->progress($id,$owner);
            $today=(new \DateTimeImmutable('today',new \DateTimeZone('Europe/Prague')))->format('Y-m-d');$overdue=(int)$this->repo->db->run("SELECT COUNT(*) FROM tasks WHERE project_id=? AND owner_id=? AND status NOT IN ('done','cancelled') AND ((due_date IS NOT NULL AND due_date<?) OR (due_at IS NOT NULL AND due_at<?))",[$id,$owner,$today,Database::now()])->fetchColumn();$extra['task_counts']=['open'=>$extra['progress']['total']-$extra['progress']['done'],'overdue'=>$overdue];
        }
        return ['data'=>$row,'related'=>$extra];
    }
    public function progress(int $project,int $owner): array
    {
        $this->repo->find('projects',$project,$owner);
        $row=$this->repo->db->one("SELECT COUNT(*) AS total,COALESCE(SUM(CASE WHEN status='done' THEN 1 ELSE 0 END),0) AS done FROM tasks WHERE project_id=? AND owner_id=? AND status<>'cancelled'",[$project,$owner]);
        return ['total'=>(int)$row['total'],'done'=>(int)$row['done'],'percent'=>$row['total']?(int)round(100*(int)$row['done']/(int)$row['total']):0];
    }
}
