<?php
declare(strict_types=1);
namespace App\Billing;

use App\Core\{Database,HttpError,Validator as V};
use App\Notifications\QueueService;
use App\Workspace\{WorkspaceRepository,WorkspaceService};

final class InvoiceService
{
    private WorkspaceRepository $repo;
    private InvoicePdf $pdf;
    public function __construct(private Database $db,private array $config,private string $root)
    {
        $this->repo=new WorkspaceRepository($db);
        $this->pdf=new InvoicePdf($root,$config['billing']['pdf_directory']);
    }
    private function lock():string{return $this->db->isMysql()?' FOR UPDATE':'';}
    private function party(mixed $input):array
    {
        if(!is_array($input))throw new HttpError(422,'Neplatné fakturační údaje.');$result=[];
        foreach(['name'=>190,'street'=>190,'city'=>100,'postal_code'=>20,'country'=>2,'company_id'=>30,'vat_id'=>30,'email'=>190]as$key=>$max)$result[$key]=V::text($input[$key]??($key==='country'?'CZ':''),$key,$max,false);
        if($result['email']&&!filter_var($result['email'],FILTER_VALIDATE_EMAIL))throw new HttpError(422,'Neplatný fakturační e-mail.');
        return $result;
    }
    public function preferences(array $owner):array
    {
        $id=WorkspaceService::requireOwner($owner);$defaults=$this->config['billing'];unset($defaults['pdf_directory']);
        $row=$this->db->one('SELECT value FROM application_settings WHERE user_id=? AND setting_key=?',[$id,'billing']);
        return array_replace_recursive($defaults,$row?json_decode($row['value'],true,32,JSON_THROW_ON_ERROR):[]);
    }
    private function format(string $format):void
    {
        if(strlen($format)>40||substr_count($format,'{year}')!==1||!preg_match('/\{number:0?([1-8])\}/',$format,$m)||substr_count($format,'{number:')!==1||!preg_match('/^[A-Za-z0-9\/-]*$/D',str_replace(['{year}',$m[0]],'',$format)))throw new HttpError(422,'Formát řady musí obsahovat {year} a {number:04}; povolený prefix obsahuje písmena, číslice, / a -.');
    }
    public function savePreferences(array $i,array $owner):array
    {
        $id=WorkspaceService::requireOwner($owner);$p=$this->preferences($owner);$before=$p;
        $p['supplier']=$this->party($i['supplier']??$p['supplier']);
        foreach(['bank_account'=>80,'iban'=>40,'bic'=>20,'note'=>5000,'number_format'=>40]as$key=>$max)$p[$key]=V::text($i[$key]??$p[$key],$key,$max,false);
        $p['currency']=V::choice($i['currency']??$p['currency'],['CZK','EUR','USD'],'currency');$p['due_days']=V::integer($i['due_days']??$p['due_days'],'due_days',0,365);
        $p['vat_payer']=isset($i['vat_payer'])?(bool)V::integer($i['vat_payer'],'vat_payer',0,1):(bool)$p['vat_payer'];$this->format($p['number_format']);
        $this->db->transaction(function()use($id,$p,$before){$this->db->one('SELECT id FROM users WHERE id=?'.$this->lock(),[$id]);$this->db->run('DELETE FROM application_settings WHERE user_id=? AND setting_key=?',[$id,'billing']);$this->db->run('INSERT INTO application_settings(user_id,setting_key,value) VALUES(?,?,?)',[$id,'billing',json_encode($p,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE)]);(new \App\Core\AuditService($this->db))->record($id,'settings.billing','users',$id,$before,$p);$this->repo->activity($id,'billing.settings','users',$id,'Změna fakturačních údajů');});
        return $p;
    }
    private function row(int $id,int $owner,bool $lock=false):array
    {
        return $this->db->one('SELECT * FROM invoices WHERE id=? AND owner_id=?'.($lock?$this->lock():''),[$id,$owner])??throw new HttpError(404,'Faktura nebyla nalezena.');
    }
    private function lineItems(mixed $items,bool $vatPayer):array
    {
        if(!is_array($items)||!array_is_list($items)||count($items)<1||count($items)>200)throw new HttpError(422,'Faktura musí mít 1–200 položek.');$rows=[];
        foreach($items as$position=>$item){
            if(!is_array($item))throw new HttpError(422,'Neplatná položka faktury.');
            $rows[]=['position'=>$position]+InvoiceLine::calculate($item,$vatPayer);
        }
        return $rows;
    }
    public function save(array $input,array $owner,?int $id=null):array
    {
        $uid=WorkspaceService::requireOwner($owner);$prefs=$this->preferences($owner);
        return $this->db->transaction(function()use($input,$owner,$uid,$prefs,$id):array{
            $old=$id?$this->row($id,$uid,true):null;
            if($old&&$old['state']!=='draft')throw new HttpError(409,'Vystavenou nebo zrušenou fakturu nelze přepisovat.');
            if($old&&(int)($input['version']??0)!==(int)$old['version'])throw new HttpError(409,'Faktura byla mezitím změněna.');
            $clientInput=$input['client_id']??$old['client_id']??null;$projectInput=$input['project_id']??$old['project_id']??null;
            $client=empty($clientInput)?null:V::integer($clientInput,'client_id',1,PHP_INT_MAX);$project=empty($projectInput)?null:V::integer($projectInput,'project_id',1,PHP_INT_MAX);
            $clientRow=$client?$this->repo->find('clients',$client,$uid):null;
            if($project){$p=$this->repo->find('projects',$project,$uid);if($p['type']!=='order')throw new HttpError(422,'Faktura může být přiřazena pouze k zakázce.');if($client&&$client!=(int)$p['client_id'])throw new HttpError(422,'Odběratel neodpovídá klientovi zakázky.');$client=(int)$p['client_id'];$clientRow=$this->repo->find('clients',$client,$uid);}
            $customerDefault=$clientRow?['name'=>$clientRow['title'],'street'=>$clientRow['street'],'city'=>$clientRow['city'],'postal_code'=>$clientRow['postal_code'],'country'=>$clientRow['country'],'company_id'=>$clientRow['company_id'],'vat_id'=>$clientRow['vat_id'],'email'=>$clientRow['billing_email']?:$clientRow['email']]:[];
            $supplier=$this->party($input['supplier']??($old?json_decode($old['supplier_snapshot'],true):$prefs['supplier']));
            $customer=$this->party($input['customer']??($old?json_decode($old['customer_snapshot'],true):$customerDefault));
            $billing=$old?json_decode($old['billing_snapshot'],true):array_intersect_key($prefs,array_flip(['bank_account','iban','bic','vat_payer','note']));
            $inputBilling=$input['billing']??[];if(!is_array($inputBilling))throw new HttpError(422,'Neplatné platební údaje.');
            foreach(['bank_account'=>80,'iban'=>40,'bic'=>20,'note'=>5000,'variable_symbol'=>10,'constant_symbol'=>10,'specific_symbol'=>10]as$key=>$max)$billing[$key]=V::text($inputBilling[$key]??$billing[$key]??'',$key,$max,false);
            foreach(['variable_symbol','constant_symbol','specific_symbol']as$key)if($billing[$key]!==''&&!ctype_digit($billing[$key]))throw new HttpError(422,'Platební symboly mohou obsahovat jen číslice.');
            $billing['payment_method']=V::choice($inputBilling['payment_method']??$billing['payment_method']??'bank',['bank','cash','card','other'],'payment_method');
            $billing['vat_payer']=isset($inputBilling['vat_payer'])?(bool)V::integer($inputBilling['vat_payer'],'vat_payer',0,1):(bool)$billing['vat_payer'];
            $currency=V::choice($input['currency']??$old['currency']??$prefs['currency'],['CZK','EUR','USD'],'currency');
            $today=(new \DateTimeImmutable('today',new \DateTimeZone('Europe/Prague')))->format('Y-m-d');
            $issue=V::date($input['issue_date']??$old['issue_date']??$today,'issue_date')??throw new HttpError(422,'Vyplňte datum vystavení.');
            $due=V::date($input['due_date']??$old['due_date']??(new \DateTimeImmutable($issue))->modify('+'.$prefs['due_days'].' days')->format('Y-m-d'),'due_date')??throw new HttpError(422,'Vyplňte splatnost.');
            if($due<$issue)throw new HttpError(422,'Splatnost nemůže být před vystavením.');
            $taxable=V::date($input['taxable_date']??$old['taxable_date']??null,'taxable_date');
            $items=$this->lineItems($input['items']??null,$billing['vat_payer']);$subtotal=array_sum(array_column($items,'base_minor'));$tax=array_sum(array_column($items,'tax_minor'));
            $exchange=$billing['vat_payer']&&$currency!=='CZK'?ExchangeRate::settings($inputBilling,$billing):null;
            foreach(['exchange_rate_micros','exchange_rate_date','exchange_rate_valid_until','exchange_rate_source']as$key)unset($billing[$key]);if($exchange)$billing+=$exchange;
            $taxCzk=$billing['vat_payer']?0:null;foreach($items as&$line){$line['tax_czk_minor']=$billing['vat_payer']?($currency==='CZK'?$line['tax_minor']:($exchange?ExchangeRate::convert($line['tax_minor'],$exchange['exchange_rate_micros']):null)):null;if($line['tax_czk_minor']===null)$taxCzk=null;elseif($taxCzk!==null)$taxCzk+=$line['tax_czk_minor'];}unset($line);
            if($old){
                $sources=$this->db->all('SELECT item_snapshot FROM billing_item_allocations WHERE invoice_id=? AND released_at IS NULL ORDER BY position',[$id]);
                if($sources){
                    $expected=array_map(static fn($r)=>json_decode($r['item_snapshot'],true,32,JSON_THROW_ON_ERROR),$sources);
                    if($client!==(int)$old['client_id']||$project!==(int)$old['project_id']||$currency!==$old['currency']||array_map(static fn($v)=>array_diff_key($v,['tax_czk_minor'=>true]),$items)!==array_map(static fn($v)=>array_diff_key($v,['tax_czk_minor'=>true]),$expected))throw new HttpError(409,'Položky, měna a zakázka tohoto konceptu jsou rezervované ze zdrojových cenových položek. Pro jejich změnu nejprve zrušte koncept a upravte zdroj. Údaje a data dokladu upravit lze.');
                }
            }
            $values=[$client,$project,$issue,$due,$taxable,$currency,json_encode($supplier,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE),json_encode($customer,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE),json_encode($billing,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE),$subtotal,$tax,$subtotal+$tax,$taxCzk,Database::now()];
            if($id){$this->db->run('UPDATE invoices SET client_id=?,project_id=?,issue_date=?,due_date=?,taxable_date=?,currency=?,supplier_snapshot=?,customer_snapshot=?,billing_snapshot=?,subtotal_minor=?,tax_minor=?,total_minor=?,tax_czk_minor=?,updated_at=?,version=version+1 WHERE id=? AND owner_id=?',[...$values,$id,$uid]);$this->db->run('DELETE FROM invoice_items WHERE invoice_id=?',[$id]);}
            else{$this->db->run('INSERT INTO invoices(client_id,project_id,issue_date,due_date,taxable_date,currency,supplier_snapshot,customer_snapshot,billing_snapshot,subtotal_minor,tax_minor,total_minor,tax_czk_minor,updated_at,owner_id,created_at) VALUES(?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)',[...$values,$uid,Database::now()]);$id=(int)$this->db->pdo->lastInsertId();}
            foreach($items as$item)$this->db->run('INSERT INTO invoice_items(invoice_id,position,title,quantity_milli,unit,unit_price_minor,discount_bp,vat_bp,base_minor,tax_minor,total_minor,tax_czk_minor) VALUES(?,?,?,?,?,?,?,?,?,?,?,?)',[$id,...array_values($item)]);
            $this->repo->activity($uid,'invoice.draft','invoices',$id,'Koncept faktury');return $this->detail($id,$owner);
        });
    }
    private function data(array $row):array
    {
        $row['supplier']=json_decode($row['supplier_snapshot'],true,32,JSON_THROW_ON_ERROR);$row['customer']=json_decode($row['customer_snapshot'],true,32,JSON_THROW_ON_ERROR);$row['billing']=json_decode($row['billing_snapshot'],true,32,JSON_THROW_ON_ERROR);
        unset($row['supplier_snapshot'],$row['customer_snapshot'],$row['billing_snapshot'],$row['issued_snapshot'],$row['pdf_key']);
        $row['paid_minor']=Decimal::minor($row['paid_minor']??$this->db->run('SELECT '.InvoiceBalance::paid().' FROM invoices i WHERE i.id=?',[$row['id']])->fetchColumn());$row['effective_total_minor']=$row['state']==='void'?0:(int)$row['total_minor']-(int)$row['corrected_minor'];
        $row['remaining_minor']=max(0,$row['effective_total_minor']-$row['paid_minor']);$row['overpaid_minor']=max(0,$row['paid_minor']-$row['effective_total_minor']);
        $today=(new \DateTimeImmutable('today',new \DateTimeZone('Europe/Prague')))->format('Y-m-d');
        $row['overdue']=$row['state']==='issued'&&$row['remaining_minor']>0&&$row['due_date']<$today;
        $row['status']=$row['state']==='issued'?($row['remaining_minor']===0?'paid':($row['paid_minor']>0?'partially_paid':($row['overdue']?'overdue':'issued'))):$row['state'];
        return $row;
    }
    public function detail(int $id,array $owner,array $filters=[]):array
    {
        $row=$this->data($this->row($id,WorkspaceService::requireOwner($owner)));
        $corrections=new InvoiceCorrectionService($this->db,$this->config,$this->root);$row['correction']=$corrections->metadata($id,(int)$owner['id']);$history=$corrections->list($id,(int)$owner['id'],['page'=>$filters['corrections_page']??1]);$row['corrections']=$history['data'];$row['corrections_meta']=$history['meta'];$row['correction_available']=$corrections->available($id);
        $row['items']=$this->db->all('SELECT * FROM invoice_items WHERE invoice_id=? ORDER BY position,id',[$id]);
        $row['source_items']=array_map(static fn($r)=>['billing_item_id'=>(int)$r['billing_item_id'],'released_at'=>$r['released_at'],'title'=>json_decode($r['item_snapshot'],true,32,JSON_THROW_ON_ERROR)['title']],$this->db->all('SELECT billing_item_id,released_at,item_snapshot FROM billing_item_allocations WHERE invoice_id=? ORDER BY position',[$id]));
        $row['payments']=$this->db->all('SELECT id,amount_minor,paid_on,method,note,reversed_at,reversal_reason,created_at FROM invoice_payments WHERE invoice_id=? ORDER BY id DESC',[$id]);$row['refunds']=$this->db->all('SELECT id,amount_minor,paid_on,method,note,reversed_at,reversal_reason,created_at FROM invoice_refunds WHERE invoice_id=? ORDER BY id DESC',[$id]);return $row;
    }
    public function list(array $filters,array $owner):array
    {
        $uid=WorkspaceService::requireOwner($owner);$where=['i.owner_id=?'];$args=[$uid];
        foreach(['client_id','project_id','state']as$key)if(isset($filters[$key])&&$filters[$key]!==''){$where[]="i.$key=?";$args[]=V::text((string)$filters[$key],$key,30);}
        if(($filters['balance']??'')!==''){
            $balance=V::choice($filters['balance'],['unpaid','overdue'],'balance');$where[]="i.state='issued' AND (i.total_minor-i.corrected_minor)>(COALESCE((SELECT SUM(p.amount_minor) FROM invoice_payments p WHERE p.invoice_id=i.id AND p.reversed_at IS NULL),0)-COALESCE((SELECT SUM(r.amount_minor) FROM invoice_refunds r WHERE r.invoice_id=i.id AND r.reversed_at IS NULL),0))";
            if($balance==='overdue'){$where[]='i.due_date<?';$args[]=(new \DateTimeImmutable('today',new \DateTimeZone('Europe/Prague')))->format('Y-m-d');}
        }
        if(!empty($filters['q'])){$q='%'.str_replace(['!','%','_'],['!!','!%','!_'],V::text($filters['q'],'q',100)).'%';$where[]="(i.number LIKE ? ESCAPE '!' OR i.customer_snapshot LIKE ? ESCAPE '!')";$args[]=$q;$args[]=$q;}
        $clause=implode(' AND ',$where);$page=V::integer($filters['page']??1,'page',1,1000000);$size=min(100,V::integer($filters['per_page']??30,'per_page',1,1000000));$sort=V::choice($filters['sort']??'created',['created','number','issue_date','due_date','total_minor'],'sort');$direction=strtoupper(V::choice($filters['direction']??'desc',['asc','desc'],'direction'));$column=['created'=>'id','number'=>'number','issue_date'=>'issue_date','due_date'=>'due_date','total_minor'=>'total_minor'][$sort];
        $total=(int)$this->db->run('SELECT COUNT(*) FROM invoices i WHERE '.$clause,$args)->fetchColumn();$pages=max(1,(int)ceil($total/$size));$page=min($page,$pages);$offset=($page-1)*$size;
        $rows=$this->db->all('SELECT i.*,(COALESCE((SELECT SUM(p.amount_minor) FROM invoice_payments p WHERE p.invoice_id=i.id AND p.reversed_at IS NULL),0)-COALESCE((SELECT SUM(r.amount_minor) FROM invoice_refunds r WHERE r.invoice_id=i.id AND r.reversed_at IS NULL),0)) AS paid_minor FROM invoices i WHERE '.$clause." ORDER BY i.$column $direction,i.id $direction LIMIT $size OFFSET $offset",$args);
        return ['data'=>array_map(fn($r)=>$this->data($r),$rows),'meta'=>['page'=>$page,'per_page'=>$size,'total'=>$total,'pages'=>$pages,'sort'=>$sort,'direction'=>strtolower($direction)]];
    }
    public function overview(array $owner):array
    {
        $uid=WorkspaceService::requireOwner($owner);$today=(new \DateTimeImmutable('today',new \DateTimeZone('Europe/Prague')))->format('Y-m-d');
        return $this->db->all("SELECT currency,COUNT(*) AS invoice_count,SUM(total_minor) AS invoiced_minor,SUM(paid_minor) AS paid_minor,SUM(CASE WHEN paid_minor>total_minor THEN paid_minor-total_minor ELSE 0 END) AS refund_due_minor,SUM(CASE WHEN total_minor>paid_minor THEN total_minor-paid_minor ELSE 0 END) AS remaining_minor,SUM(CASE WHEN total_minor>paid_minor AND due_date<? THEN 1 ELSE 0 END) AS overdue_count FROM (SELECT i.currency,i.due_date,(CASE WHEN i.state='void' THEN 0 ELSE i.total_minor-i.corrected_minor END) AS total_minor,(COALESCE((SELECT SUM(p.amount_minor) FROM invoice_payments p WHERE p.invoice_id=i.id AND p.reversed_at IS NULL),0)-COALESCE((SELECT SUM(r.amount_minor) FROM invoice_refunds r WHERE r.invoice_id=i.id AND r.reversed_at IS NULL),0)) AS paid_minor FROM invoices i WHERE i.owner_id=? AND (i.state='issued' OR (i.state='void' AND (COALESCE((SELECT SUM(p.amount_minor) FROM invoice_payments p WHERE p.invoice_id=i.id AND p.reversed_at IS NULL),0)-COALESCE((SELECT SUM(r.amount_minor) FROM invoice_refunds r WHERE r.invoice_id=i.id AND r.reversed_at IS NULL),0))>0))) invoice_balances GROUP BY currency",[$today,$uid]);
    }
    public function issue(int $id,int $version,array $owner):array
    {
        $uid=WorkspaceService::requireOwner($owner);$key=null;
        try{return $this->db->transaction(function()use($id,$version,$uid,$owner,&$key):array{
            $row=$this->row($id,$uid,true);if($row['state']!=='draft'||(int)$row['version']!==$version)throw new HttpError(409,'Faktura už byla vystavena nebo změněna.');
            $invoice=$this->detail($id,$owner);
            foreach(['supplier','customer']as$party)foreach(['name','street','city','postal_code','country']as$field)if($invoice[$party][$field]==='')throw new HttpError(422,'Před vystavením vyplňte úplné údaje dodavatele a odběratele.');
            if($invoice['billing']['vat_payer']&&(!$invoice['supplier']['vat_id']||!$invoice['taxable_date']))throw new HttpError(422,'Plátce DPH musí vyplnit DIČ a DUZP.');
            if($invoice['billing']['vat_payer']&&$invoice['currency']!=='CZK')ExchangeRate::requireValid(ExchangeRate::settings([],$invoice['billing']),$invoice['taxable_date']);
            if($invoice['billing']['payment_method']==='bank'&&!$invoice['billing']['bank_account']&&!$invoice['billing']['iban'])throw new HttpError(422,'Vyplňte bankovní účet nebo IBAN.');
            if((int)$invoice['total_minor']<=0)throw new HttpError(422,'Celková částka musí být kladná.');
            $prefs=$this->preferences($owner);$this->format($prefs['number_format']);$year=(int)substr($row['issue_date'],0,4);
            $prefix=$this->db->isMysql()?'INSERT IGNORE':'INSERT OR IGNORE';$this->db->run("$prefix INTO invoice_number_sequences(owner_id,sequence_year,next_number) VALUES(?,?,1)",[$uid,$year]);
            $sequence=$this->db->one('SELECT next_number FROM invoice_number_sequences WHERE owner_id=? AND sequence_year=?'.$this->lock(),[$uid,$year]);$next=(int)$sequence['next_number'];
            $number=str_replace('{year}',(string)$year,$prefs['number_format']);$number=preg_replace_callback('/\{number:0?([1-8])\}/',fn($m)=>str_pad((string)$next,(int)$m[1],'0',STR_PAD_LEFT),$number);
            if($this->db->one('SELECT id FROM invoices WHERE owner_id=? AND number=?',[$uid,$number]))throw new HttpError(409,'Formát řady koliduje s existující fakturou.');
            $invoice['number']=$number;if(!$invoice['billing']['variable_symbol'])$invoice['billing']['variable_symbol']=substr(preg_replace('/\D/','',$number),-10);
            $sealed=array_intersect_key($invoice,array_flip(['number','issue_date','due_date','taxable_date','currency','supplier','customer','billing','items','subtotal_minor','tax_minor','total_minor','tax_czk_minor']));
            $json=json_encode($sealed,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);$bytes=$this->pdf->render($sealed);$candidate=bin2hex(random_bytes(24));$this->pdf->store($candidate,$bytes);$key=$candidate;
            $this->db->run('UPDATE invoice_number_sequences SET next_number=next_number+1 WHERE owner_id=? AND sequence_year=?',[$uid,$year]);
            $this->db->run("UPDATE invoices SET state='issued',number=?,billing_snapshot=?,issued_snapshot=?,snapshot_hash=?,pdf_key=?,pdf_hash=?,issued_at=?,updated_at=?,version=version+1 WHERE id=? AND owner_id=?",[$number,json_encode($invoice['billing'],JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE),$json,hash('sha256',$json),$key,hash('sha256',$bytes),Database::now(),Database::now(),$id,$uid]);
            $this->repo->activity($uid,'invoice.issued','invoices',$id,'Vystavena faktura '.$number);return $this->detail($id,$owner);
        });}catch(\Throwable $e){if($key)$this->pdf->remove($key);throw $e;}
    }
    public function pdf(int $id,array $owner):array
    {
        $r=$this->row($id,WorkspaceService::requireOwner($owner));if(!$r['issued_snapshot']||!$r['pdf_key'])throw new HttpError(409,'Koncept zatím nemá archivní PDF.');
        if(!hash_equals($r['snapshot_hash'],hash('sha256',$r['issued_snapshot'])))throw new \RuntimeException('Invoice snapshot integrity failure.');
        return ['bytes'=>$this->pdf->read($r['pdf_key'],$r['pdf_hash']),'filename'=>'faktura-'.preg_replace('/[^a-zA-Z0-9_-]/','-',$r['number']).'.pdf'];
    }
    public function pay(int $id,array $i,array $owner):array
    {
        $uid=WorkspaceService::requireOwner($owner);$amount=Decimal::parse($i['amount']??'');if(!$amount)throw new HttpError(422,'Platba musí být kladná.');
        $key=V::text($i['idempotency_key']??'','idempotency_key',64);if(!preg_match('/^[a-zA-Z0-9_-]{16,64}$/D',$key))throw new HttpError(422,'Chybí platný identifikátor platby.');
        $date=V::date($i['paid_on']??null,'paid_on')??throw new HttpError(422,'Vyplňte datum platby.');$method=V::choice($i['method']??'bank',['bank','cash','card','other'],'method');$note=V::text($i['note']??'','note',2000,false);
        return $this->db->transaction(function()use($id,$uid,$owner,$amount,$key,$date,$method,$note):array{
            $r=$this->row($id,$uid,true);if($r['state']!=='issued')throw new HttpError(409,'Platbu lze zapsat pouze k vystavené faktuře.');
            $existing=$this->db->one('SELECT invoice_id,amount_minor,paid_on,method,note FROM invoice_payments WHERE owner_id=? AND idempotency_key=?',[$uid,$key]);
            if($existing){if((int)$existing['invoice_id']!==$id||(int)$existing['amount_minor']!==$amount||$existing['paid_on']!==$date||$existing['method']!==$method||$existing['note']!==$note)throw new HttpError(409,'Identifikátor už patří jiné platbě.');return $this->detail($id,$owner);}
            $this->db->run('INSERT INTO invoice_payments(invoice_id,owner_id,amount_minor,paid_on,method,note,idempotency_key,created_at) VALUES(?,?,?,?,?,?,?,?)',[$id,$uid,$amount,$date,$method,$note,$key,Database::now()]);$this->touch($id,$uid);$this->repo->activity($uid,'invoice.payment','invoices',$id,'Platba '.Decimal::money($amount,$r['currency']));return $this->detail($id,$owner);
        });
    }
    public function reversePayment(int $id,int $payment,string $reason,array $owner):array
    {
        $uid=WorkspaceService::requireOwner($owner);$reason=V::text($reason,'reason',2000);
        return $this->db->transaction(function()use($id,$payment,$reason,$uid,$owner):array{$this->row($id,$uid,true);$paymentRow=$this->db->one('SELECT amount_minor FROM invoice_payments WHERE id=? AND invoice_id=? AND owner_id=? AND reversed_at IS NULL',[$payment,$id,$uid]);if($paymentRow&&(int)$paymentRow['amount_minor']>$this->detail($id,$owner)['paid_minor'])throw new HttpError(409,'Nejdříve stornujte navazující vrácení peněz.');if($this->db->run('UPDATE invoice_payments SET reversed_at=?,reversal_reason=? WHERE id=? AND invoice_id=? AND owner_id=? AND reversed_at IS NULL',[Database::now(),$reason,$payment,$id,$uid])->rowCount()!==1)throw new HttpError(409,'Platba neexistuje nebo již byla stornována.');$this->touch($id,$uid);$this->repo->activity($uid,'invoice.payment_reversed','invoices',$id,$reason);return $this->detail($id,$owner);});
    }
    private function touch(int $id,int $owner):void{$this->db->run('UPDATE invoices SET updated_at=?,version=version+1 WHERE id=? AND owner_id=?',[Database::now(),$id,$owner]);}
    public function void(int $id,string $reason,array $owner):array
    {
        $uid=WorkspaceService::requireOwner($owner);$reason=V::text($reason,'reason',2000);
        return $this->db->transaction(function()use($id,$reason,$uid,$owner):array{$r=$this->row($id,$uid,true);if($r['state']==='void')throw new HttpError(409,'Faktura už byla zrušena.');$d=$this->detail($id,$owner);if($d['paid_minor']>0)throw new HttpError(409,'Nejdříve vyřešte evidované platby.');if($r['state']==='issued'&&$d['billing']['vat_payer'])throw new HttpError(422,'Daňový doklad vyžaduje vystavení úplného opravného dokladu.');$this->db->run("UPDATE invoices SET state='void',void_reason=?,updated_at=?,version=version+1 WHERE id=? AND owner_id=?",[$reason,Database::now(),$id,$uid]);(new ProjectFinanceService($this->db,$this->config,$this->root))->release($id,$uid);$this->repo->activity($uid,'invoice.void','invoices',$id,$reason);return $this->detail($id,$owner);});
    }
    public function send(int $id,array $input,array $owner):int
    {
        $uid=WorkspaceService::requireOwner($owner);$d=$this->detail($id,$owner);if($d['state']!=='issued')throw new HttpError(409,'Odeslat lze jen vystavenou fakturu.');if(!$this->config['smtp']['enabled'])throw new HttpError(422,'SMTP je vypnuté v privátní konfiguraci.');
        $recipient=V::text($input['recipient']??$d['customer']['email'],'recipient',190);if(!filter_var($recipient,FILTER_VALIDATE_EMAIL))throw new HttpError(422,'Neplatný příjemce.');
        $subject=V::text($input['subject']??'Faktura '.$d['number'],'subject',190);$message=V::text($input['message']??'V příloze zasíláme fakturu.','message',10000);
        // Validate the immutable archive before enqueue, while the actual email is always asynchronous.
        $this->pdf($id,$owner);$key=V::text($input['idempotency_key']??'','idempotency_key',64);if(!preg_match('/^[a-zA-Z0-9_-]{16,64}$/D',$key))throw new HttpError(422,'Chybí identifikátor odeslání.');
        return (new QueueService($this->db,$this->config))->enqueue($uid,'email','invoice',['recipient'=>$recipient,'title'=>$subject,'message'=>$message,'invoice_id'=>$id,'invoice_owner_id'=>$uid],'invoice-email:'.$uid.':'.$id.':'.$key);
    }
}
