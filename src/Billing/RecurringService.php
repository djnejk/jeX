<?php
declare(strict_types=1);
namespace App\Billing;
use App\Core\{Database,HttpError,Validator as V};
use App\Notifications\QueueService;
use App\Workspace\{WorkspaceRepository,WorkspaceService};
final class RecurringService
{
    private WorkspaceRepository $repo;
    public function __construct(private Database $db,private array $config,private string $root,private ?string $effectiveToday=null){$this->repo=new WorkspaceRepository($db);}
    private function lock():string{return $this->db->isMysql()?' FOR UPDATE':'';}
    private function today():string{return $this->effectiveToday??(new \DateTimeImmutable('today',new \DateTimeZone('Europe/Prague')))->format('Y-m-d');}
    private function row(int $id,int $owner,bool $lock=false):array{return $this->db->one('SELECT * FROM recurring_services WHERE id=? AND owner_id=?'.($lock?$this->lock():''),[$id,$owner])??throw new HttpError(404,'Služba nebyla nalezena.');}
    public function list(int $project,array $owner,?array $input=null):array
    {
        $uid=WorkspaceService::requireOwner($owner);$this->repo->find('projects',$project,$uid);$result=\App\Core\Pagination::query($this->db,'*','FROM recurring_services WHERE project_id=? AND owner_id=?',[$project,$uid],'id DESC',$input??[]);return $input===null?$result['data']:$result;
    }
    public function detail(int $id,array $owner,array $input=[]):array
    {
        $uid=WorkspaceService::requireOwner($owner);$r=$this->row($id,$uid);$page=\App\Core\Pagination::query($this->db,'id,period_start,period_end,amount_minor,currency,status,invoice_id,created_at','FROM recurring_occurrences WHERE service_id=?',[$id],'period_start DESC,id DESC',['page'=>$input['occurrences_page']??1]);$r['occurrences']=$page['data'];$r['occurrences_meta']=$page['meta'];return $r;
    }
    public function save(int $project,array $input,array $owner,?int $id=null):array
    {
        $uid=WorkspaceService::requireOwner($owner);$p=$this->repo->find('projects',$project,$uid);if($p['type']!=='order')throw new HttpError(422,'Opakovaná služba musí patřit k zakázce.');
        return $this->db->transaction(function()use($project,$input,$owner,$uid,$p,$id):array{
            $old=$id?$this->row($id,$uid,true):null;if($old&&(int)$old['project_id']!==$project)throw new HttpError(404,'Služba nebyla nalezena.');$i=array_replace($old??[],$input);
            if($old&&(int)($input['version']??0)!==(int)$old['version'])throw new HttpError(409,'Služba byla mezitím změněna.');
            $title=V::text($i['title']??'','title');$desc=V::text($i['description']??'','description',10000,false);
            $amount=isset($input['amount'])?Decimal::parse($input['amount']):(int)($old['amount_minor']??0);if(!$amount)throw new HttpError(422,'Cena služby musí být kladná.');
            $currency=V::choice($i['currency']??'CZK',['CZK','EUR','USD'],'currency');$vat=isset($input['vat_percent'])?Decimal::parse($input['vat_percent'],2,2100):(int)($old['vat_bp']??0);if(!in_array($vat,[0,1200,2100],true))throw new HttpError(422,'Neplatná sazba DPH.');
            $start=V::date($i['start_date']??null,'start_date')??throw new HttpError(422,'Vyplňte začátek služby.');$end=V::date($i['end_date']??null,'end_date');if($end&&$end<$start)throw new HttpError(422,'Konec nesmí být před začátkem.');
            $unit=V::choice($i['interval_unit']??'month',['day','week','month','year'],'interval_unit');$count=V::integer($i['interval_count']??1,'interval_count',1,120);$due=V::integer($i['due_days']??14,'due_days',0,365);
            $status=V::choice($i['status']??'active',['active','paused','ended'],'status');$mode=V::choice($i['mode']??'draft',['reminder','draft','issue'],'mode');$allow=(int)!empty($i['allow_auto_issue']);
            if($mode==='issue'&&(!$allow||empty($this->config['billing']['auto_issue_enabled'])))throw new HttpError(422,'Automatické vystavení vyžaduje povolení v privátní konfiguraci i u této služby.');
            $prefs=(new InvoiceService($this->db,$this->config,$this->root))->preferences($owner);if($vat&&!$prefs['vat_payer'])throw new HttpError(422,'Neplátce DPH nemůže účtovat DPH.');
            if($mode==='issue'){foreach(['name','street','city','postal_code','country']as$key)if(empty($prefs['supplier'][$key]))throw new HttpError(422,'Před automatickým vystavením doplňte údaje dodavatele.');$client=$this->repo->find('clients',(int)$p['client_id'],$uid);foreach(['title','street','city','postal_code','country']as$key)if(empty($client[$key]))throw new HttpError(422,'Před automatickým vystavením doplňte fakturační adresu klienta.');if($prefs['vat_payer']&&empty($prefs['supplier']['vat_id']))throw new HttpError(422,'Vyplňte DIČ dodavatele.');if(!$prefs['bank_account']&&!$prefs['iban'])throw new HttpError(422,'Vyplňte bankovní údaje.');}
            $exchange=ExchangeRate::settings($input,$old&&!empty($old['exchange_settings'])?json_decode($old['exchange_settings'],true,16,JSON_THROW_ON_ERROR):[]);if($prefs['vat_payer']&&$currency!=='CZK'&&$mode==='issue'){ExchangeRate::requireValid($exchange,$old['next_bill_on']??$start);if(!$exchange['exchange_rate_valid_until'])throw new HttpError(422,'Pro automatické vystavení vyplňte i konec platnosti pevného kurzu.');}
            $anchor=$old['anchor_date']??$start;$index=(int)($old['next_index']??0);$next=$old['next_bill_on']??$start;
            if($old){
                if($old['status']==='ended'&&$status!=='ended')throw new HttpError(409,'Ukončenou službu nelze obnovit; vytvořte novou.');
                $changed=$old['amount_minor']!=$amount||$old['currency']!==$currency||$old['vat_bp']!=$vat||$old['interval_unit']!==$unit||(int)$old['interval_count']!==$count||$old['start_date']!==$start;
                if($changed&&$old['next_bill_on']<=$this->today())throw new HttpError(409,'Nejdříve zpracujte splatná období se stávající cenou a intervalem.');
                if($old['start_date']!==$start){if($this->db->one('SELECT id FROM recurring_occurrences WHERE service_id=? LIMIT 1',[$id]))throw new HttpError(409,'Po prvním účtování nelze změnit počáteční datum.');$anchor=$start;$index=0;$next=$start;}
                elseif($old['interval_unit']!==$unit||(int)$old['interval_count']!==$count){$anchor=$old['next_bill_on'];$index=0;$next=$anchor;}
            }
            Recurrence::date($anchor,$unit,$count,$index+1);
            $data=[$title,$desc,$amount,$currency,$vat,$start,$anchor,$unit,$count,$index,$next,$end,$status,$mode,$allow,$due,Database::now()];
            if($id)$this->db->run('UPDATE recurring_services SET title=?,description=?,amount_minor=?,currency=?,vat_bp=?,start_date=?,anchor_date=?,interval_unit=?,interval_count=?,next_index=?,next_bill_on=?,end_date=?,status=?,mode=?,allow_auto_issue=?,due_days=?,updated_at=?,version=version+1,last_error=NULL WHERE id=? AND owner_id=?',[...$data,$id,$uid]);
            else{$this->db->run('INSERT INTO recurring_services(title,description,amount_minor,currency,vat_bp,start_date,anchor_date,interval_unit,interval_count,next_index,next_bill_on,end_date,status,mode,allow_auto_issue,due_days,updated_at,owner_id,project_id,client_id,created_at) VALUES(?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)',[...$data,$uid,$project,$p['client_id'],Database::now()]);$id=(int)$this->db->pdo->lastInsertId();}
            $this->db->run('UPDATE recurring_services SET exchange_settings=? WHERE id=? AND owner_id=?',[$exchange?json_encode($exchange,JSON_THROW_ON_ERROR):null,$id,$uid]);
            if($status==='paused'&&(!$old||$old['status']!=='paused'))$this->db->run('INSERT INTO recurring_pauses(service_id,starts_on) VALUES(?,?)',[$id,$this->today()]);
            if($old&&$old['status']==='paused'&&$status!=='paused')$this->db->run('UPDATE recurring_pauses SET ends_on=? WHERE service_id=? AND ends_on IS NULL',[$this->today(),$id]);
            $this->repo->activity($uid,'recurring.updated','projects',$project,$title);return $this->detail($id,$owner);
        });
    }
    public function process(?string $today=null,int $limit=100):array
    {
        $today=V::date($today??$this->today(),'today')??throw new HttpError(422,'Neplatný den zpracování.');$processed=0;$errors=[];$deadline=microtime(true)+50;
        $services=$this->db->all("SELECT id,owner_id FROM recurring_services WHERE status='active' AND next_bill_on<=? ORDER BY updated_at,next_bill_on,id LIMIT 100",[$today]);
        foreach($services as$service){
            while($processed<$limit&&microtime(true)<$deadline){
                try{$done=$this->one((int)$service['id'],(int)$service['owner_id'],$today);if(!$done)break;$processed++;}
                catch(\Throwable){$errors[]=(int)$service['id'];$this->db->run('UPDATE recurring_services SET last_error=?,updated_at=? WHERE id=?',['BILLING_PROCESS_FAILED',Database::now(),$service['id']]);break;}
            }
            if($processed>=$limit||microtime(true)>=$deadline)break;
        }
        return ['processed'=>$processed,'failed_services'=>$errors];
    }
    private function one(int $id,int $owner,string $today):bool
    {
        return $this->db->transaction(function()use($id,$owner,$today):bool{
            $s=$this->row($id,$owner,true);if($s['status']!=='active'||$s['next_bill_on']>$today)return false;
            if($s['end_date']&&$s['next_bill_on']>$s['end_date']){$this->db->run("UPDATE recurring_services SET status='ended',version=version+1 WHERE id=?",[$id]);return false;}
            $start=$s['next_bill_on'];$end=Recurrence::date($s['anchor_date'],$s['interval_unit'],(int)$s['interval_count'],(int)$s['next_index']+1);
            $existing=$this->db->one('SELECT id FROM recurring_occurrences WHERE service_id=? AND period_start=?',[$id,$start]);
            if(!$existing){
                $paused=$this->db->one('SELECT id FROM recurring_pauses WHERE service_id=? AND starts_on<=? AND (ends_on IS NULL OR ends_on>?)',[$id,$start,$start]);
                $status=$paused?'skipped':($s['mode']==='reminder'?'reminded':($s['mode']==='draft'?'drafted':'issued'));$invoice=null;
                $snapshot=json_encode(array_intersect_key($s,array_flip(['title','description','amount_minor','currency','vat_bp','anchor_date','interval_unit','interval_count','version','exchange_settings'])),JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);
                if(!$paused&&$s['mode']!=='reminder'){
                    if($s['mode']==='issue'&&(!$s['allow_auto_issue']||empty($this->config['billing']['auto_issue_enabled'])))throw new HttpError(422,'Automatické vystavení není povolené.');
                    $billing=new InvoiceService($this->db,$this->config,$this->root);$user=['id'=>$owner,'role'=>'owner'];
                    $lastDay=(new \DateTimeImmutable($end))->modify('-1 day')->format('Y-m-d');
                    $exchange=$s['exchange_settings']?json_decode($s['exchange_settings'],true,16,JSON_THROW_ON_ERROR):null;if($s['mode']==='issue'&&$s['currency']!=='CZK'&&$billing->preferences($user)['vat_payer'])ExchangeRate::requireValid($exchange,$start);$invoice=$billing->save(['billing'=>$exchange?ExchangeRate::input($exchange):[],'client_id'=>$s['client_id'],'project_id'=>$s['project_id'],'currency'=>$s['currency'],'issue_date'=>$start,'due_date'=>(new \DateTimeImmutable($start))->modify('+'.$s['due_days'].' days')->format('Y-m-d'),'taxable_date'=>$start,'items'=>[['title'=>$s['title'].' ('.$start.' - '.$lastDay.')','quantity'=>'1','unit'=>'období','unit_price'=>Decimal::text((int)$s['amount_minor']),'vat_percent'=>Decimal::text((int)$s['vat_bp'])]]],$user);
                    if($s['mode']==='issue')$invoice=$billing->issue((int)$invoice['id'],(int)$invoice['version'],$user);
                }
                $this->db->run('INSERT INTO recurring_occurrences(service_id,period_start,period_end,amount_minor,currency,snapshot,status,invoice_id,created_at) VALUES(?,?,?,?,?,?,?,?,?)',[$id,$start,$end,$s['amount_minor'],$s['currency'],$snapshot,$status,$invoice['id']??null,Database::now()]);
                if(!$paused)(new \App\Notifications\EventNotifications($this->db,$this->config))->emit($owner,$invoice?'recurring_created':'recurring_reminder','recurring:'.$id.':'.$start,$invoice?'Pravidelná fakturace vytvořena':'Připomenutí pravidelné služby',$s['title'].' · '.$start,$invoice?'/invoices/'.$invoice['id']:'/projects/'.$s['project_id']);
            }
            $this->db->run('UPDATE recurring_services SET next_index=next_index+1,next_bill_on=?,version=version+1,last_error=NULL,updated_at=? WHERE id=?',[$end,Database::now(),$id]);return true;
        });
    }
}
