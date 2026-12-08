<?php
declare(strict_types=1);
namespace App\Portal;

use App\Core\{Database,HttpError,Validator as V};
use App\Notifications\QueueService;
use App\Workspace\{WorkspaceRepository,WorkspaceService};

final class PortalService
{
    private WorkspaceRepository $repo;
    public function __construct(private Database $db, private QueueService $queue, private array $config)
    {
        $this->repo = new WorkspaceRepository($db);
    }
    private function lock(): string { return $this->db->isMysql() ? ' FOR UPDATE' : ''; }
    private function ownerProject(int $id,array $user): array
    {
        $project = $this->repo->find('projects',$id,WorkspaceService::requireOwner($user));
        if ($project['type'] !== 'order' || !$project['client_id']) throw new HttpError(422,'Sdílet lze pouze zakázku přiřazenou klientovi.');
        return $project;
    }
    public function accounts(int $client,array $owner): array
    {
        $this->repo->find('clients',$client,WorkspaceService::requireOwner($owner));
        return $this->db->all('SELECT u.id,u.username,u.email,u.full_name,u.active,u.last_login_at,cu.invoice_access,cu.onboarding_status FROM users u JOIN client_users cu ON cu.user_id=u.id WHERE cu.client_id=? ORDER BY u.full_name',[$client]);
    }
    public function createAccount(int $client,array $input,array $owner): array
    {
        $ownerId = WorkspaceService::requireOwner($owner);
        $this->repo->find('clients',$client,$ownerId);
        $username = mb_strtolower(V::text($input['username']??'','username',80));
        if (!preg_match('/^[a-z0-9_.-]{3,80}$/D',$username)) throw new HttpError(422,'Uživatelské jméno: 3–80 písmen bez diakritiky, číslic, teček, pomlček či podtržítek.');
        $email = mb_strtolower(V::text($input['email']??'','email',190));
        if (!filter_var($email,FILTER_VALIDATE_EMAIL)) throw new HttpError(422,'Neplatný e-mail.');
        $name = V::text($input['full_name']??'','full_name');
        $password = $input['password']??null;
        if (!is_string($password) || mb_strlen($password)<14 || strlen($password)>72 || str_contains($password,"\0")) throw new HttpError(422,'Heslo musí mít alespoň 14 znaků a nejvýše 72 bajtů.');
        try {
            return $this->db->transaction(function () use ($client,$username,$email,$name,$password,$ownerId): array {
                if ($this->db->one('SELECT id FROM users WHERE username=? OR email=?',[$username,$email])) throw new HttpError(409,'Uživatelské jméno nebo e-mail už existuje.');
                $this->db->run('INSERT INTO users(username,email,full_name,password_hash,role,active,created_at) VALUES(?,?,?,?,?,?,?)',[$username,$email,$name,password_hash($password,PASSWORD_DEFAULT),'client',1,Database::now()]);
                $id = (int)$this->db->pdo->lastInsertId();
                $this->db->run('INSERT INTO client_users(client_id,user_id,created_at) VALUES(?,?,?)',[$client,$id,Database::now()]);
                $this->audit($ownerId,'client.account_created','users',$id);
                return ['id'=>$id,'username'=>$username,'email'=>$email,'full_name'=>$name,'active'=>1];
            });
        } catch (\PDOException $e) { if ($e->getCode()==='23000') throw new HttpError(409,'Uživatelské jméno nebo e-mail už existuje.'); throw $e; }
    }
    public function setAccountActive(int $id,bool $active,array $owner): void
    {
        $ownerId = WorkspaceService::requireOwner($owner);
        $this->db->transaction(function () use ($id,$active,$ownerId): void {
            $row = $this->db->one("SELECT u.id,cu.onboarding_status FROM users u JOIN client_users cu ON cu.user_id=u.id JOIN clients c ON c.id=cu.client_id WHERE u.id=? AND c.owner_id=? AND u.role='client'".$this->lock(),[$id,$ownerId]);
            if (!$row) throw new HttpError(404,'Účet nebyl nalezen.');
            if($active&&$row['onboarding_status']==='pending')throw new HttpError(409,'Pozvaný účet aktivuje klient přijetím pozvánky.');
            if(!$active)(new InvitationService($this->db,$this->config))->revokePending($id);
            $this->db->run('UPDATE users SET active=?,session_version=session_version+1 WHERE id=?',[(int)$active,$id]);
            $this->db->run('DELETE FROM user_sessions WHERE user_id=?',[$id]);
            $this->audit($ownerId,$active?'client.account_activated':'client.account_deactivated','users',$id);
        });
    }
    private function audit(int $actor,string $action,?string $entity=null,?int $id=null): void
    {
        (new \App\Core\AuditService($this->db))->record($actor,$action,$entity,$id);
    }
    private function flag(mixed $value): int
    {
        if (!in_array($value,[0,1,'0','1',false,true],true)) throw new HttpError(422,'Oprávnění musí být ano/ne.');
        return (int)(bool)$value;
    }
    public function access(int $project,array $owner): array
    {
        $p = $this->ownerProject($project,$owner);
        return ['project'=>['id'=>$p['id'],'client_description'=>$p['client_description']], 'accounts'=>$this->accounts((int)$p['client_id'],$owner), 'grants'=>$this->db->all('SELECT user_id,view_tasks,can_comment,request_task,view_finance,view_invoices FROM project_permissions WHERE project_id=?',[$project]), 'shares'=>$this->db->all('SELECT id,expires_at,revoked_at,created_at FROM sharing_tokens WHERE project_id=? ORDER BY id DESC',[$project])];
    }
    public function grant(int $project,array $input,array $owner): void
    {
        $p = $this->ownerProject($project,$owner);
        $user = V::integer($input['user_id']??0,'user_id',1,PHP_INT_MAX);
        $this->db->transaction(function () use ($project,$input,$owner,$p,$user): void {
            if (!$this->db->one("SELECT cu.user_id FROM client_users cu JOIN users u ON u.id=cu.user_id WHERE cu.client_id=? AND cu.user_id=? AND u.role='client'".$this->lock(),[$p['client_id'],$user])) throw new HttpError(404,'Účet nepatří tomuto klientovi.');
            $this->db->run('DELETE FROM project_permissions WHERE project_id=? AND user_id=?',[$project,$user]);
            if ($this->flag($input['enabled']??1)) $this->db->run('INSERT INTO project_permissions(project_id,user_id,view_tasks,can_comment,request_task,view_finance,view_invoices,created_at) VALUES(?,?,?,?,?,?,?,?)',[$project,$user,$this->flag($input['view_tasks']??0),$this->flag($input['can_comment']??0),$this->flag($input['request_task']??0),$this->flag($input['view_finance']??0),$this->flag($input['view_invoices']??0),Database::now()]);
            $this->audit((int)$owner['id'],'client.permissions_changed','projects',$project);
        });
    }
    public function projectAccess(int $id,array $user,?string $ability=null): array
    {
        if (($user['role']??'')==='owner') return $this->ownerProject($id,$user)+['view_tasks'=>1,'can_comment'=>1,'request_task'=>1,'view_finance'=>1,'view_invoices'=>1];
        if (($user['role']??'')!=='client') throw new HttpError(403,'Přístup není povolen.');
        $p = $this->db->one("SELECT p.*,g.view_tasks,g.can_comment,g.request_task,g.view_finance,g.view_invoices FROM projects p JOIN project_permissions g ON g.project_id=p.id AND g.user_id=? JOIN client_users cu ON cu.user_id=g.user_id AND cu.client_id=p.client_id JOIN clients c ON c.id=cu.client_id JOIN users u ON u.id=cu.user_id WHERE p.id=? AND p.type='order' AND u.active=1 AND c.status='active' AND c.owner_id=p.owner_id",[$user['id'],$id]);
        if (!$p || ($ability && empty($p[$ability]))) throw new HttpError(404,'Zakázka nebyla nalezena.');
        return $p;
    }
    private function page(string $select,string $from,array $args,string $order,array $input):array
    {
        return \App\Core\Pagination::query($this->db,$select,$from,$args,$order,$input);
    }
    public function listProjects(array $user,?array $input=null):array
    {
        if(($user['role']??'')==='owner'){$from="FROM projects p WHERE p.owner_id=? AND p.type='order'";$args=[$user['id']];}
        elseif(($user['role']??'')==='client'){$from="FROM projects p JOIN project_permissions g ON g.project_id=p.id AND g.user_id=? JOIN client_users cu ON cu.user_id=g.user_id AND cu.client_id=p.client_id JOIN clients c ON c.id=cu.client_id JOIN users u ON u.id=cu.user_id WHERE p.type='order' AND c.owner_id=p.owner_id AND c.status='active' AND u.active=1";$args=[$user['id']];}
        else throw new HttpError(403,'Přístup není povolen.');
        $q=V::text($input['q']??'','q',150,false);if($q!==''){$from.=" AND p.title LIKE ? ESCAPE '!'";$args[]='%'.str_replace(['!','%','_'],['!!','!%','!_'],$q).'%';}
        $result=$this->page('p.id,p.title,p.status,p.due_date,p.client_description',$from,$args,'p.updated_at DESC,p.id DESC',$input??[]);return $input===null?$result['data']:$result;
    }
    private function dto(array $p,bool $tasks,array $input=[]):array
    {
        $data=['id'=>(int)$p['id'],'title'=>$p['title'],'description'=>$p['client_description'],'status'=>$p['status'],'due_date'=>$p['due_date']];
        $from='FROM tasks WHERE project_id=? AND owner_id=? AND client_visible=1';$args=[$p['id'],$p['owner_id']];
        $result=$tasks?$this->page('id,title,client_description AS description,status,priority,due_date,due_at',$from,$args,'id',['page'=>$input['tasks_page']??1]):['data'=>[],'meta'=>['total'=>0,'page'=>1,'pages'=>1,'per_page'=>50]];
        $data['tasks']=$result['data'];$data['tasks_meta']=$result['meta'];
        $counts=$tasks?$this->db->one("SELECT COUNT(*) AS total,COALESCE(SUM(CASE WHEN status='done' THEN 1 ELSE 0 END),0) AS done $from AND status<>'cancelled'",$args):['total'=>0,'done'=>0];
        $total=(int)$counts['total'];$done=(int)$counts['done'];$data['progress']=['total'=>$total,'done'=>$done,'percent'=>$total?(int)round(100*$done/$total):0];return $data;
    }
    public function taskChoices(int $id,array $user,array $input):array
    {
        $p=$this->projectAccess($id,$user,'view_tasks');$from='FROM tasks WHERE project_id=? AND owner_id=? AND client_visible=1';$args=[$id,$p['owner_id']];
        $q=V::text($input['q']??'','q',150,false);if($q!==''){$from.=" AND title LIKE ? ESCAPE '!'";$args[]='%'.str_replace(['!','%','_'],['!!','!%','!_'],$q).'%';}return $this->page('id,title',$from,$args,'title,id',$input);
    }
    public function project(int $id,array $user,array $input=[]): array
    {
        $p = $this->projectAccess($id,$user);
        $data = $this->dto($p,(bool)$p['view_tasks'],$input);
        $data['permissions'] = ['comment'=>(bool)$p['can_comment'],'request_task'=>(bool)$p['request_task']];
        $noteFrom="FROM notes WHERE project_id=? AND owner_id=? AND client_visible=1 AND status='active' AND (task_id IS NULL";$noteArgs=[$id,$p['owner_id']];
        if($p['view_tasks']){$noteFrom.=' OR EXISTS (SELECT 1 FROM tasks t WHERE t.id=notes.task_id AND t.project_id=? AND t.client_visible=1)';$noteArgs[]=$id;}$noteFrom.=')';
        $notePage=$this->page('id,title,description,updated_at',$noteFrom,$noteArgs,'pinned DESC,id DESC',['page'=>$input['notes_page']??1]);$data['notes']=$notePage['data'];$data['notes_meta']=$notePage['meta'];
        $commentPage=$this->comments($id,$user,['page'=>$input['comments_page']??1]);$data['comments']=$commentPage['data'];$data['comments_meta']=$commentPage['meta'];
        $requestPage=$this->page('id,title,body,status,response,created_at','FROM client_requests WHERE project_id=? AND author_id=?',[$id,$user['id']],'id DESC',['page'=>$input['requests_page']??1]);$data['requests']=$requestPage['data'];$data['requests_meta']=$requestPage['meta'];
        if(!empty($p['view_invoices'])){$result=$this->invoices($user,['project_id'=>$id,'page'=>$input['invoices_page']??1]);$data['invoices']=$result['data'];$data['invoices_meta']=$result['meta'];}else $data['invoices']=[];
        $data['finance']=!empty($p['view_finance'])?$this->finance($id,(int)$p['owner_id']):null;
        if(!empty($p['view_finance'])){$servicePage=$this->page('title,amount_minor,currency,vat_bp,interval_unit,interval_count,next_bill_on,status',"FROM recurring_services WHERE project_id=? AND owner_id=? AND status<>'ended'",[$id,$p['owner_id']],'id',['page'=>$input['services_page']??1]);$data['services']=$servicePage['data'];$data['services_meta']=$servicePage['meta'];}else $data['services']=[];
        return $data;
    }
    public function setInvoiceAccess(int $account,bool $enabled,array $owner):void
    {
        $uid=WorkspaceService::requireOwner($owner);
        $row=$this->db->one('SELECT cu.client_id FROM client_users cu JOIN clients c ON c.id=cu.client_id WHERE cu.user_id=? AND c.owner_id=?',[$account,$uid])??throw new HttpError(404,'Účet nebyl nalezen.');
        $this->db->transaction(function()use($account,$row,$enabled,$uid){$this->db->run('UPDATE client_users SET invoice_access=? WHERE user_id=? AND client_id=?',[(int)$enabled,$account,$row['client_id']]);$this->audit($uid,'client.invoice_access_changed','users',$account);});
    }
    private function invoiceScope(array $user):array
    {
        if(($user['role']??'')==='owner')return ['i.owner_id=?',[$user['id']]];
        if(($user['role']??'')!=='client')throw new HttpError(403,'Přístup není povolen.');
        return ["EXISTS (SELECT 1 FROM client_users cu JOIN users u ON u.id=cu.user_id JOIN clients c ON c.id=cu.client_id WHERE cu.user_id=? AND u.active=1 AND c.status='active' AND c.id=i.client_id AND c.owner_id=i.owner_id AND (cu.invoice_access=1 OR EXISTS (SELECT 1 FROM project_permissions g JOIN projects p ON p.id=g.project_id WHERE g.project_id=i.project_id AND g.user_id=cu.user_id AND g.view_invoices=1 AND p.client_id=cu.client_id AND p.owner_id=i.owner_id)))",[$user['id']]];
    }
    public function invoices(array $user,?array $input=null):array
    {
        [$where,$args]=$this->invoiceScope($user);
        $from="FROM invoices i WHERE i.number IS NOT NULL AND i.state IN ('issued','void') AND $where";
        if(!empty($input['project_id'])){$from.=' AND i.project_id=?';$args[]=V::integer($input['project_id'],'project_id',1,PHP_INT_MAX);}
        $result=$this->page("i.id,i.project_id,i.number,i.state,i.issue_date,i.due_date,i.currency,i.total_minor,i.corrected_minor,(COALESCE((SELECT SUM(p.amount_minor) FROM invoice_payments p WHERE p.invoice_id=i.id AND p.reversed_at IS NULL),0)-COALESCE((SELECT SUM(r.amount_minor) FROM invoice_refunds r WHERE r.invoice_id=i.id AND r.reversed_at IS NULL),0)) AS paid_minor",$from,$args,'i.id DESC',$input??[]);
        foreach($result['data']as&$row)$row['remaining_minor']=$row['state']==='void'?0:max(0,(int)$row['total_minor']-(int)$row['corrected_minor']-(int)$row['paid_minor']);unset($row);return $input===null?$result['data']:$result;
    }
    private function allowedInvoice(int $id,array $user):array
    {
        [$where,$args]=$this->invoiceScope($user);
        return $this->db->one("SELECT i.id,i.owner_id FROM invoices i WHERE i.id=? AND i.number IS NOT NULL AND i.state IN ('issued','void') AND $where",[$id,...$args])??throw new HttpError(404,'Faktura nebyla nalezena.');
    }
    public function invoice(int $id,array $user,string $root,array $input=[]):array
    {
        $allowed=$this->allowedInvoice($id,$user);$full=(new \App\Billing\InvoiceService($this->db,$this->config,$root))->detail($id,['id'=>$allowed['owner_id'],'role'=>'owner'],$input);
        $result=array_intersect_key($full,array_flip(['id','number','state','status','overdue','issue_date','due_date','taxable_date','currency','supplier','customer','billing','subtotal_minor','tax_minor','total_minor','paid_minor','remaining_minor','overpaid_minor','corrected_minor','effective_total_minor','tax_czk_minor']));
        $result['correction']=$full['correction'];$result['corrections']=$full['corrections'];$result['corrections_meta']=$full['corrections_meta'];
        $result['items']=array_map(static fn($i)=>array_intersect_key($i,array_flip(['title','quantity_milli','unit','unit_price_minor','discount_bp','vat_bp','base_minor','tax_minor','total_minor'])),$full['items']);return $result;
    }
    public function correctionPdf(int $id,array $user,string $root,?int $correction=null):array{$allowed=$this->allowedInvoice($id,$user);return (new \App\Billing\InvoiceCorrectionService($this->db,$this->config,$root))->pdf($id,(int)$allowed['owner_id'],$correction);}
    public function invoicePdf(int $id,array $user,string $root):array
    {
        $allowed=$this->allowedInvoice($id,$user);return (new \App\Billing\InvoiceService($this->db,$this->config,$root))->pdf($id,['id'=>$allowed['owner_id'],'role'=>'owner']);
    }
    public function finance(int $project,int $owner):array
    {
        return $this->db->all("SELECT currency,SUM(total_minor) AS invoiced_minor,SUM(paid_minor) AS paid_minor,SUM(CASE WHEN paid_minor>total_minor THEN paid_minor-total_minor ELSE 0 END) AS refund_due_minor,SUM(CASE WHEN total_minor>paid_minor THEN total_minor-paid_minor ELSE 0 END) AS remaining_minor FROM (SELECT i.currency,(CASE WHEN i.state='void' THEN 0 ELSE i.total_minor-i.corrected_minor END) AS total_minor,(COALESCE((SELECT SUM(p.amount_minor) FROM invoice_payments p WHERE p.invoice_id=i.id AND p.reversed_at IS NULL),0)-COALESCE((SELECT SUM(r.amount_minor) FROM invoice_refunds r WHERE r.invoice_id=i.id AND r.reversed_at IS NULL),0)) AS paid_minor FROM invoices i WHERE i.project_id=? AND i.owner_id=? AND (i.state='issued' OR (i.state='void' AND (COALESCE((SELECT SUM(p.amount_minor) FROM invoice_payments p WHERE p.invoice_id=i.id AND p.reversed_at IS NULL),0)-COALESCE((SELECT SUM(r.amount_minor) FROM invoice_refunds r WHERE r.invoice_id=i.id AND r.reversed_at IS NULL),0))>0))) invoice_balances GROUP BY currency",[$project,$owner]);
    }
    public function comments(int $project,array $user,?array $input=null): array
    {
        $p = $this->projectAccess($project,$user);
        $owner = $user['role']==='owner';
        $sql = 'FROM comments c JOIN users u ON u.id=c.author_id WHERE c.project_id=?';
        $args = [$project];
        if (!$owner) {
            $sql .= " AND c.visibility='client' AND (c.task_id IS NULL";
            if ($p['view_tasks']) $sql .= ' OR EXISTS (SELECT 1 FROM tasks t WHERE t.id=c.task_id AND t.project_id=c.project_id AND t.client_visible=1)';
            $sql .= ')';
        }
        if(!empty($input['focus'])){$focus=V::integer($input['focus'],'focus',1,PHP_INT_MAX);if($this->db->one('SELECT c.id '.$sql.' AND c.id=?',[...$args,$focus])){$size=V::integer($input['per_page']??50,'per_page',1,100);$rank=(int)$this->db->run('SELECT COUNT(*) '.$sql.' AND c.id>=?',[...$args,$focus])->fetchColumn();$input['page']=(int)ceil($rank/$size);}}
        $result=$this->page('c.id,c.task_id,c.body,c.visibility,c.created_at,c.updated_at,c.version,c.author_id,u.full_name AS author',$sql,$args,'c.id DESC',$input??[]);
        $result['data']=array_map(static fn($c)=>$c+['can_edit'=>(bool)$p['can_comment']&&($owner||(int)$c['author_id']===(int)$user['id'])],$result['data']);return $input===null?$result['data']:$result;
    }
    public function comment(int $project,array $input,array $user,?int $commentId=null): array
    {
        return $this->db->transaction(function () use ($project,$input,$user,$commentId): array {
            $p = $this->projectAccess($project,$user,'can_comment');
            $body = V::text($input['body']??'','body',10000);
            $visibility = $user['role']==='owner' ? V::choice($input['visibility']??'internal',['internal','client'],'visibility') : 'client';
            $task = empty($input['task_id']) ? null : V::integer($input['task_id'],'task_id',1,PHP_INT_MAX);
            if ($task && !$this->db->one('SELECT id FROM tasks WHERE id=? AND project_id=? AND owner_id=?'.($user['role']==='owner'?'':' AND client_visible=1'),[$task,$project,$p['owner_id']])) throw new HttpError(404,'Úkol nebyl nalezen.');
            if ($task && $user['role']!=='owner' && !$p['view_tasks']) throw new HttpError(404,'Úkol nebyl nalezen.');
            if ($commentId) {
                $old = $this->db->one('SELECT * FROM comments WHERE id=? AND project_id=?'.$this->lock(),[$commentId,$project]);
                if (!$old || ($user['role']!=='owner' && ((int)$old['author_id']!==(int)$user['id'] || $old['visibility']!=='client'))) throw new HttpError(404,'Komentář nebyl nalezen.');
                if ($user['role']!=='owner' && $old['task_id'] && (!$p['view_tasks'] || !$this->db->one('SELECT id FROM tasks WHERE id=? AND project_id=? AND client_visible=1',[$old['task_id'],$project]))) throw new HttpError(404,'Komentář nebyl nalezen.');
                $version = V::integer($input['version']??0,'version',1,PHP_INT_MAX);
                if ($this->db->run('UPDATE comments SET body=?,updated_at=?,version=version+1 WHERE id=? AND version=?',[$body,Database::now(),$commentId,$version])->rowCount()!==1) throw new HttpError(409,'Komentář byl mezitím změněn.');
            } else {
                $this->db->run('INSERT INTO comments(project_id,task_id,author_id,body,visibility,created_at,updated_at) VALUES(?,?,?,?,?,?,?)',[$project,$task,$user['id'],$body,$visibility,Database::now(),Database::now()]);
                $commentId = (int)$this->db->pdo->lastInsertId();$this->repo->activity((int)$p['owner_id'],'comment.created','projects',$project,'Nový komentář k zakázce',(int)$user['id']);
                if ($user['role']==='client') $this->notify((int)$p['owner_id'],'comment:'.$commentId,'Nový komentář klienta',$body,'/projects/'.$project);
                elseif ($visibility==='client') {
                    $args=[$project];
                    $scope='';
                    if($task){$scope=' AND g.view_tasks=1 AND EXISTS (SELECT 1 FROM tasks t WHERE t.id=? AND t.project_id=g.project_id AND t.client_visible=1)';$args[]=$task;}
                    foreach ($this->db->all("SELECT g.user_id FROM project_permissions g JOIN users u ON u.id=g.user_id JOIN projects p ON p.id=g.project_id JOIN client_users cu ON cu.user_id=u.id AND cu.client_id=p.client_id JOIN clients cl ON cl.id=cu.client_id WHERE g.project_id=? AND u.active=1 AND cl.status='active' AND cl.owner_id=p.owner_id".$scope,$args) as $recipient) $this->notify((int)$recipient['user_id'],'comment:'.$commentId,'Nová zpráva k zakázce',$body,'/portal/projects/'.$project);
                }
            }
            return ['id'=>$commentId,'saved'=>true];
        });
    }
    private function notify(int $recipient,string $event,string $title,string $body,string $path): void
    {
        $type=str_starts_with($event,'comment:')?'client_comment':'client_request';
        (new \App\Notifications\EventNotifications($this->db,$this->config))->emit($recipient,$type,$event,$title,$body,$path);
    }
    public function request(int $project,array $input,array $user): array
    {
        if (($user['role']??'')!=='client') throw new HttpError(403,'Požadavek vytváří klient.');
        return $this->db->transaction(function () use ($project,$input,$user): array {
            $p = $this->projectAccess($project,$user,'request_task');
            $title = V::text($input['title']??'','title'); $body = V::text($input['body']??'','body',10000,false);
            $this->db->run('INSERT INTO client_requests(project_id,author_id,title,body,response,created_at) VALUES(?,?,?,?,?,?)',[$project,$user['id'],$title,$body,'',Database::now()]);
            $id = (int)$this->db->pdo->lastInsertId();
            $this->notify((int)$p['owner_id'],'request:'.$id,'Nový požadavek klienta',$title,'/projects/'.$project);
            return ['id'=>$id,'status'=>'pending'];
        });
    }
    public function requests(int $project,array $owner,?array $input=null): array
    {
        $this->ownerProject($project,$owner);
        $result=$this->page('r.*,u.full_name AS author','FROM client_requests r JOIN users u ON u.id=r.author_id WHERE r.project_id=?',[$project],'r.id DESC',$input??[]);return $input===null?$result['data']:$result;
    }
    public function review(int $id,array $input,array $owner): array
    {
        WorkspaceService::requireOwner($owner);
        return $this->db->transaction(function () use ($id,$input,$owner): array {
            $r = $this->db->one('SELECT r.* FROM client_requests r JOIN projects p ON p.id=r.project_id WHERE r.id=? AND p.owner_id=?'.$this->lock(),[$id,$owner['id']]) ?? throw new HttpError(404,'Požadavek nebyl nalezen.');
            if (!in_array($r['status'],['pending','approved'],true)) throw new HttpError(409,'Požadavek už byl uzavřen.');
            $action = V::choice($input['action']??'',['approve','reject','convert'],'action');
            $response = V::text($input['response']??'','response',5000,false); $task = null;
            if ($action==='convert') {
                $task = (new WorkspaceService($this->repo))->save('tasks',array_replace($input,['title'=>$input['title']??$r['title'],'description'=>$input['description']??$r['body'],'project_id'=>$r['project_id'],'subject_id'=>null,'client_visible'=>0]),$owner);
            }
            $status = ['approve'=>'approved','reject'=>'rejected','convert'=>'converted'][$action];
            if ($status==='approved' && $r['status']==='approved') throw new HttpError(409,'Požadavek už je schválený.');
            $this->db->run('UPDATE client_requests SET status=?,response=?,converted_task_id=?,reviewed_at=?,version=version+1 WHERE id=?',[$status,$response,$task['id']??null,Database::now(),$id]);
            $this->repo->activity((int)$owner['id'],'client_request.'.$status,'projects',(int)$r['project_id'],$r['title']);
            $this->notify((int)$r['author_id'],'request-reviewed:'.$id.':'.$status,'Aktualizace vašeho požadavku',$r['title'].($response?"\n".$response:''),'/portal/projects/'.$r['project_id']);
            return ['id'=>$id,'status'=>$status,'task'=>$task];
        });
    }
    public function createShare(int $project,array $input,array $owner): array
    {
        return $this->db->transaction(function()use($project,$input,$owner):array {
        $this->ownerProject($project,$owner);
        $date = V::date($input['expires_on']??null,'expires_on');
        $expires = $date ? (new \DateTimeImmutable($date,new \DateTimeZone('Europe/Prague')))->modify('+1 day')->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d H:i:s') : null;
        if ($expires && $expires<=Database::now()) throw new HttpError(422,'Expirace musí být v budoucnu.');
        $raw = bin2hex(random_bytes(32));
        $this->db->run('INSERT INTO sharing_tokens(project_id,token_hash,expires_at,created_at) VALUES(?,?,?,?)',[$project,hash('sha256',$raw),$expires,Database::now()]);
        $id = (int)$this->db->pdo->lastInsertId();$this->audit((int)$owner['id'],'share.created','projects',$project);
        return ['id'=>$id,'url'=>rtrim($this->config['app']['base_url'],'/').'/share?token='.$raw,'expires_at'=>$expires];
        });
    }
    public function controlShare(int $id,string $action,array $owner): ?array
    {
        WorkspaceService::requireOwner($owner);
        return $this->db->transaction(function () use ($id,$action,$owner): ?array {
            $row = $this->db->one('SELECT s.* FROM sharing_tokens s JOIN projects p ON p.id=s.project_id WHERE s.id=? AND p.owner_id=?'.$this->lock(),[$id,$owner['id']]) ?? throw new HttpError(404,'Odkaz nebyl nalezen.');
            if ($row['revoked_at']) throw new HttpError(409,'Odkaz už byl zneplatněn.');
            V::choice($action,['revoke','rotate'],'action');
            $this->db->run('UPDATE sharing_tokens SET revoked_at=? WHERE id=?',[Database::now(),$id]);
            $this->audit((int)$owner['id'],'share.revoked','projects',(int)$row['project_id']);
            if ($action==='revoke') return null;
            $fresh = $this->createShare((int)$row['project_id'],[],$owner);
            $this->db->run('UPDATE sharing_tokens SET expires_at=? WHERE id=?',[$row['expires_at'],$fresh['id']]); $fresh['expires_at']=$row['expires_at'];
            return $fresh;
        });
    }
    public function shared(string $raw,array $input=[]): array
    {
        if (!preg_match('/^[a-f0-9]{64}$/D',$raw)) throw new HttpError(404,'Odkaz není platný.');
        $p = $this->db->one("SELECT p.* FROM sharing_tokens s JOIN projects p ON p.id=s.project_id JOIN clients c ON c.id=p.client_id WHERE s.token_hash=? AND s.revoked_at IS NULL AND (s.expires_at IS NULL OR s.expires_at>?) AND p.type='order' AND c.status='active' AND c.owner_id=p.owner_id",[hash('sha256',$raw),Database::now()]);
        if (!$p) throw new HttpError(404,'Odkaz vypršel nebo byl zneplatněn.');
        return $this->dto($p,true,$input);
    }
}
