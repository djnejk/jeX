<?php
declare(strict_types=1);
namespace App\Billing;
use App\Core\{Database,HttpError,Validator as V};
use App\Workspace\{WorkspaceRepository,WorkspaceService};
final class ProjectFinanceService
{
    public function __construct(private Database $db,private array $config,private string $root){}
    private function lock():string{return $this->db->isMysql()?' FOR UPDATE':'';}
    private function project(int $id,int $owner):array
    {
        $p=(new WorkspaceRepository($this->db))->find('projects',$id,$owner);if($p['type']!=='order')throw new HttpError(422,'Cenové položky patří pouze k zakázce.');return $p;
    }
    public function list(int $project,array $owner,array $filters=[]):array
    {
        $uid=WorkspaceService::requireOwner($owner);$this->project($project,$uid);
        $count=(int)$this->db->run('SELECT COUNT(*) FROM billing_items WHERE project_id=? AND owner_id=?',[$project,$uid])->fetchColumn();$costCount=(int)$this->db->run('SELECT COUNT(*) FROM project_costs WHERE project_id=? AND owner_id=?',[$project,$uid])->fetchColumn();
        $page=min(V::integer($filters['billing_page']??1,'billing_page',1,1000000),max(1,(int)ceil($count/50)));$costPage=min(V::integer($filters['cost_page']??1,'cost_page',1,1000000),max(1,(int)ceil($costCount/50)));$offset=($page-1)*50;$costOffset=($costPage-1)*50;
        return ['items'=>$this->db->all("SELECT b.*,i.state AS invoice_state,i.number AS invoice_number FROM billing_items b LEFT JOIN invoices i ON i.id=b.current_invoice_id WHERE b.project_id=? AND b.owner_id=? ORDER BY b.id DESC LIMIT 50 OFFSET $offset",[$project,$uid]),'costs'=>$this->db->all("SELECT * FROM project_costs WHERE project_id=? AND owner_id=? ORDER BY id DESC LIMIT 50 OFFSET $costOffset",[$project,$uid]),'summary'=>$this->summary($project,$owner),'meta'=>['items_total'=>$count,'costs_total'=>$costCount,'billing_page'=>$page,'cost_page'=>$costPage,'per_page'=>50]];
    }
    public function saveItem(int $project,array $i,array $owner,?int $id=null):array
    {
        $uid=WorkspaceService::requireOwner($owner);$this->project($project,$uid);$prefs=(new InvoiceService($this->db,$this->config,$this->root))->preferences($owner);
        return $this->db->transaction(function()use($project,$i,$owner,$uid,$prefs,$id){
            $old=$id?($this->db->one('SELECT * FROM billing_items WHERE id=? AND project_id=? AND owner_id=?'.$this->lock(),[$id,$project,$uid])??throw new HttpError(404,'Cenová položka nebyla nalezena.')):null;
            if($old&&$old['current_invoice_id'])throw new HttpError(409,'Položka je již rezervovaná ve faktuře. Nejprve případně zrušte koncept.');
            if($old&&V::integer($i['version']??0,'version',1,PHP_INT_MAX)!==(int)$old['version'])throw new HttpError(409,'Položka byla mezitím změněna.');
            $line=InvoiceLine::calculate($i,(bool)$prefs['vat_payer']);$currency=V::choice($i['currency']??$prefs['currency'],['CZK','EUR','USD'],'currency');
            $task=empty($i['task_id'])?null:V::integer($i['task_id'],'task_id',1,PHP_INT_MAX);
            if($task&&!$this->db->one('SELECT id FROM tasks WHERE id=? AND project_id=? AND owner_id=?',[$task,$project,$uid]))throw new HttpError(404,'Úkol této zakázky nebyl nalezen.');
            $description=V::text($i['description']??'','description',10000,false);$state=V::choice($i['state']??'planned',['planned','ready','cancelled'],'state');$now=Database::now();
            if($id){$this->db->run('UPDATE billing_items SET task_id=?,title=?,quantity_milli=?,unit=?,unit_price_minor=?,discount_bp=?,vat_bp=?,base_minor=?,tax_minor=?,total_minor=?,description=?,currency=?,state=?,updated_at=?,version=version+1 WHERE id=?',[$task,...array_values($line),$description,$currency,$state,$now,$id]);}
            else{$this->db->run('INSERT INTO billing_items(task_id,title,quantity_milli,unit,unit_price_minor,discount_bp,vat_bp,base_minor,tax_minor,total_minor,description,currency,state,updated_at,owner_id,project_id,created_at) VALUES(?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)',[$task,...array_values($line),$description,$currency,$state,$now,$uid,$project,$now]);$id=(int)$this->db->pdo->lastInsertId();}
            (new WorkspaceRepository($this->db))->activity($uid,'billing.item_saved','projects',$project,$line['title']);return $this->db->one('SELECT * FROM billing_items WHERE id=?',[$id]);
        });
    }
    public function saveCost(int $project,array $i,array $owner,?int $id=null):array
    {
        $uid=WorkspaceService::requireOwner($owner);$this->project($project,$uid);
        return $this->db->transaction(function()use($project,$i,$uid,$id){
            $title=V::text($i['title']??'','title');$description=V::text($i['description']??'','description',10000,false);$amount=Decimal::parse($i['amount']??'');$currency=V::choice($i['currency']??'CZK',['CZK','EUR','USD'],'currency');$state=V::choice($i['state']??'planned',['planned','incurred','cancelled'],'state');$date=V::date($i['incurred_on']??null,'incurred_on');if($state==='incurred'&&!$date)throw new HttpError(422,'U vzniklého nákladu vyplňte datum.');$now=Database::now();
            if($id){$v=V::integer($i['version']??0,'version',1,PHP_INT_MAX);if(!$this->db->run('UPDATE project_costs SET title=?,description=?,amount_minor=?,currency=?,state=?,incurred_on=?,updated_at=?,version=version+1 WHERE id=? AND project_id=? AND owner_id=? AND version=?',[$title,$description,$amount,$currency,$state,$date,$now,$id,$project,$uid,$v])->rowCount())throw new HttpError(409,'Náklad nebyl nalezen nebo byl mezitím změněn.');}
            else{$this->db->run('INSERT INTO project_costs(title,description,amount_minor,currency,state,incurred_on,updated_at,created_at,project_id,owner_id) VALUES(?,?,?,?,?,?,?,?,?,?)',[$title,$description,$amount,$currency,$state,$date,$now,$now,$project,$uid]);$id=(int)$this->db->pdo->lastInsertId();}
            (new WorkspaceRepository($this->db))->activity($uid,'billing.cost_saved','projects',$project,$title);return $this->db->one('SELECT * FROM project_costs WHERE id=?',[$id]);
        });
    }
    public function invoice(int $project,array $input,array $owner):array
    {
        $uid=WorkspaceService::requireOwner($owner);$p=$this->project($project,$uid);$selection=$input['items']??null;
        if(!is_array($selection)||!array_is_list($selection)||count($selection)<1||count($selection)>200)throw new HttpError(422,'Vyberte 1–200 položek připravených k fakturaci.');
        $ids=[];foreach($selection as$item){if(!is_array($item))throw new HttpError(422,'Neplatný výběr položek.');$id=V::integer($item['id']??0,'id',1,PHP_INT_MAX);if(isset($ids[$id]))throw new HttpError(422,'Položka je ve výběru dvakrát.');$ids[$id]=V::integer($item['version']??0,'version',1,PHP_INT_MAX);}ksort($ids);
        return $this->db->transaction(function()use($project,$owner,$uid,$p,$ids,$input){
            $rows=[];$currency=null;foreach($ids as$id=>$version){
                $r=$this->db->one('SELECT * FROM billing_items WHERE id=? AND project_id=? AND owner_id=?'.$this->lock(),[$id,$project,$uid])??throw new HttpError(404,'Cenová položka nebyla nalezena.');
                if($r['state']!=='ready'||$r['current_invoice_id']||(int)$r['version']!==$version)throw new HttpError(409,'Některá položka již byla změněna nebo je ve faktuře. Obnovte přehled.');
                if($currency!==null&&$currency!==$r['currency'])throw new HttpError(422,'Na jedné faktuře nelze smíchat měny.');$currency=$r['currency'];$rows[]=$r;
            }
            $billing=new InvoiceService($this->db,$this->config,$this->root);$invoice=$billing->save(['project_id'=>$project,'client_id'=>$p['client_id'],'currency'=>$currency,'items'=>array_map(InvoiceLine::input(...),$rows)]+array_intersect_key($input,array_flip(['issue_date','due_date'])),$owner);
            foreach($rows as$position=>$r){
                $snapshot=['position'=>$position]+InvoiceLine::calculate(InvoiceLine::input($r),(bool)$invoice['billing']['vat_payer']);
                foreach(['base_minor','tax_minor','total_minor']as$k)if($snapshot[$k]!==Decimal::minor($r[$k]))throw new HttpError(409,'Výpočet zdrojové položky se změnil. Před fakturací ji znovu uložte a ověřte částku.');
                $this->db->run('UPDATE billing_items SET current_invoice_id=?,version=version+1,updated_at=? WHERE id=?',[$invoice['id'],Database::now(),$r['id']]);
                $this->db->run('INSERT INTO billing_item_allocations(billing_item_id,invoice_id,position,item_snapshot,created_at) VALUES(?,?,?,?,?)',[$r['id'],$invoice['id'],$position,json_encode($snapshot,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE),Database::now()]);
            }
            return $billing->detail((int)$invoice['id'],$owner);
        });
    }
    public function release(int $invoice,int $owner):void
    {
        $this->db->run('UPDATE billing_items SET current_invoice_id=NULL,version=version+1,updated_at=? WHERE current_invoice_id=? AND owner_id=?',[Database::now(),$invoice,$owner]);
        $this->db->run('UPDATE billing_item_allocations SET released_at=? WHERE invoice_id=? AND released_at IS NULL',[Database::now(),$invoice]);
    }
    public function summary(int $project,array $owner):array
    {
        $uid=WorkspaceService::requireOwner($owner);$this->project($project,$uid);$result=[];$empty=static fn($currency)=>array_fill_keys(['planned_minor','ready_minor','reserved_minor','invoiced_minor','paid_minor','remaining_minor','refund_due_minor','planned_cost_minor','incurred_cost_minor'],0)+['currency'=>$currency];
        foreach($this->db->all("SELECT b.currency,SUM(CASE WHEN b.state='planned' AND b.current_invoice_id IS NULL THEN b.total_minor ELSE 0 END) AS planned_minor,SUM(CASE WHEN b.state='ready' AND b.current_invoice_id IS NULL THEN b.total_minor ELSE 0 END) AS ready_minor,SUM(CASE WHEN i.state='draft' THEN b.total_minor ELSE 0 END) AS reserved_minor FROM billing_items b LEFT JOIN invoices i ON i.id=b.current_invoice_id WHERE b.owner_id=? AND b.project_id=? AND b.state<>'cancelled' GROUP BY b.currency",[$uid,$project])as$r){$result[$r['currency']]=$empty($r['currency']);foreach(['planned_minor','ready_minor','reserved_minor']as$k)$result[$r['currency']][$k]=Decimal::minor($r[$k]);}
        foreach((new \App\Portal\PortalService($this->db,new \App\Notifications\QueueService($this->db,$this->config),$this->config))->finance($project,$uid)as$r){$result[$r['currency']]??=$empty($r['currency']);foreach(['invoiced_minor','paid_minor','remaining_minor','refund_due_minor']as$k)$result[$r['currency']][$k]=Decimal::minor($r[$k]);}
        foreach($this->db->all("SELECT currency,SUM(CASE WHEN state='planned' THEN amount_minor ELSE 0 END) AS planned_cost_minor,SUM(CASE WHEN state='incurred' THEN amount_minor ELSE 0 END) AS incurred_cost_minor FROM project_costs WHERE project_id=? AND owner_id=? AND state<>'cancelled' GROUP BY currency",[$project,$uid])as$r){$result[$r['currency']]??=$empty($r['currency']);foreach(['planned_cost_minor','incurred_cost_minor']as$k)$result[$r['currency']][$k]=Decimal::minor($r[$k]);}
        ksort($result);return array_values($result);
    }
}
