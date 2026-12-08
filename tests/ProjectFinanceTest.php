<?php
declare(strict_types=1);
namespace Tests;
use App\Auth\AuthService;
use App\Billing\{InvoiceLine,InvoiceService,ProjectFinanceService};
use App\Core\{Database,HttpError,Migrator};
use App\Workspace\{WorkspaceRepository,WorkspaceService};
use PHPUnit\Framework\TestCase;
final class ProjectFinanceTest extends TestCase
{
    private Database $db;private array $config;private array $owner;private array $project;private ProjectFinanceService $finance;private InvoiceService $billing;private WorkspaceService $work;private string $directory;
    protected function setUp():void
    {
        $this->config=require dirname(__DIR__).'/config.example.php';$this->config['database']=['driver'=>'sqlite','sqlite_path'=>':memory:'];$this->directory=dirname(__DIR__).'/storage/finance-test-'.bin2hex(random_bytes(6));$this->config['billing']['pdf_directory']=$this->directory;$this->config['app']['key']=str_repeat('c',64);$this->db=new Database($this->config['database']);(new Migrator($this->db,dirname(__DIR__).'/database/migrations'))->migrate();$this->owner=['id'=>(new AuthService($this->db,$this->config))->seed('project-finance-password'),'role'=>'owner'];$this->work=new WorkspaceService(new WorkspaceRepository($this->db));$client=$this->work->save('clients',['title'=>'Finance company','street'=>'Example 1','city'=>'Praha','postal_code'=>'11000'],$this->owner);$this->project=$this->work->save('projects',['title'=>'Finance order','type'=>'order','client_id'=>$client['id']],$this->owner);$this->finance=new ProjectFinanceService($this->db,$this->config,dirname(__DIR__));$this->billing=new InvoiceService($this->db,$this->config,dirname(__DIR__));$this->billing->savePreferences(['supplier'=>['name'=>'Supplier','street'=>'Example 2','city'=>'Praha','postal_code'=>'11000'],'bank_account'=>'123/0100'],$this->owner);
    }
    protected function tearDown():void{foreach(glob($this->directory.'/*.pdf')?:[]as$f)unlink($f);if(is_dir($this->directory))rmdir($this->directory);}
    private function item(array $extra=[]):array{return $this->finance->saveItem($this->project['id'],array_replace(['title'=>'Work','quantity'=>'3','unit_price'=>'0.10','state'=>'ready'],$extra),$this->owner);}
    private function selection(array ...$rows):array{return ['items'=>array_map(fn($r)=>['id'=>$r['id'],'version'=>$r['version']],$rows)];}
    private function error(int $status,callable $fn):void{try{$fn();self::fail('Expected error');}catch(HttpError $e){self::assertSame($status,$e->status);}}
    public function testSourceMoneyIsIntegerAndPlanReadyDraftAreSeparate():void
    {
        $this->item(['state'=>'planned','unit_price'=>'1.01']);$ready=$this->item();self::assertSame(10,$ready['unit_price_minor']);self::assertSame(30,$ready['total_minor']);$s=$this->finance->summary($this->project['id'],$this->owner)[0];self::assertSame(303,$s['planned_minor']);self::assertSame(30,$s['ready_minor']);$i=$this->finance->invoice($this->project['id'],$this->selection($ready),$this->owner);self::assertSame(30,$i['total_minor']);self::assertCount(1,$i['source_items']);$s=$this->finance->summary($this->project['id'],$this->owner)[0];self::assertSame(0,$s['ready_minor']);self::assertSame(30,$s['reserved_minor']);self::assertSame(0,$s['invoiced_minor']);
    }
    public function testMultipleItemsReserveAtomicallyAndDuplicateConversionIsRejected():void
    {
        $a=$this->item();$b=$this->item(['unit_price'=>'0.20']);$invoice=$this->finance->invoice($this->project['id'],$this->selection($b,$a),$this->owner);self::assertSame(90,$invoice['total_minor']);self::assertCount(2,$invoice['items']);$this->error(409,fn()=>$this->finance->invoice($this->project['id'],$this->selection($a),$this->owner));$this->error(409,fn()=>$this->finance->saveItem($this->project['id'],['version'=>2,'title'=>'Changed'],$this->owner,$a['id']));self::assertCount(1,$this->db->all('SELECT * FROM invoices'));self::assertCount(2,$this->db->all('SELECT * FROM billing_item_allocations'));
        $c=$this->item();$this->error(409,fn()=>$this->finance->invoice($this->project['id'],$this->selection($c,$a),$this->owner));self::assertNull($this->db->one('SELECT current_invoice_id FROM billing_items WHERE id=?',[$c['id']])['current_invoice_id']);
    }
    public function testSourceInvoiceHeaderCanChangeButItemsCurrencyAndContextCannot():void
    {
        $a=$this->item();$invoice=$this->finance->invoice($this->project['id'],$this->selection($a),$this->owner);$data=['version'=>1,'items'=>array_map(InvoiceLine::input(...),$invoice['items']),'customer'=>array_replace($invoice['customer'],['name'=>'Updated recipient'])];$updated=$this->billing->save($data,$this->owner,$invoice['id']);self::assertSame('Updated recipient',$updated['customer']['name']);$data['version']=2;$data['items'][0]['unit_price']='999';$this->error(409,fn()=>$this->billing->save($data,$this->owner,$invoice['id']));$data['items']=array_map(InvoiceLine::input(...),$invoice['items']);$data['currency']='EUR';$this->error(409,fn()=>$this->billing->save($data,$this->owner,$invoice['id']));
    }
    public function testIssuePaymentAndVoidReleaseWithoutDoubleCountingAndPreserveSnapshots():void
    {
        $a=$this->item(['quantity'=>'1','unit_price'=>'100.01']);$draft=$this->finance->invoice($this->project['id'],$this->selection($a),$this->owner);$issued=$this->billing->issue($draft['id'],1,$this->owner);$s=$this->finance->summary($this->project['id'],$this->owner)[0];self::assertSame(0,$s['reserved_minor']);self::assertSame(10001,$s['invoiced_minor']);self::assertSame(10001,$s['remaining_minor']);$paid=$this->billing->pay($draft['id'],['amount'=>'0.29','paid_on'=>$issued['issue_date'],'method'=>'cash','idempotency_key'=>'finance-payment-001'],$this->owner);self::assertSame(29,$paid['paid_minor']);self::assertSame(9972,$this->finance->summary($this->project['id'],$this->owner)[0]['remaining_minor']);$this->error(409,fn()=>$this->billing->void($draft['id'],'With payment',$this->owner));$this->billing->reversePayment($draft['id'],$paid['payments'][0]['id'],'Wrong payment',$this->owner);$this->billing->void($draft['id'],'Cancelled work invoice',$this->owner);$r=$this->db->one('SELECT * FROM billing_items WHERE id=?',[$a['id']]);self::assertNull($r['current_invoice_id']);self::assertSame(10001,$this->finance->summary($this->project['id'],$this->owner)[0]['ready_minor']);self::assertSame(0,$this->finance->summary($this->project['id'],$this->owner)[0]['invoiced_minor']);$this->finance->saveItem($this->project['id'],['version'=>$r['version'],'title'=>'Changed later','unit_price'=>'2'],$this->owner,$a['id']);self::assertSame('Work',$this->billing->detail($draft['id'],$this->owner)['source_items'][0]['title']);self::assertSame(10001,$this->billing->detail($draft['id'],$this->owner)['items'][0]['total_minor']);
    }
    public function testCurrencyValidationVersionAndOwnershipRollback():void
    {
        $a=$this->item();$b=$this->item(['currency'=>'EUR']);$this->error(422,fn()=>$this->finance->invoice($this->project['id'],$this->selection($a,$b),$this->owner));self::assertCount(0,$this->db->all('SELECT * FROM invoices'));$this->error(422,fn()=>$this->finance->invoice($this->project['id'],$this->selection($a,$a),$this->owner));$this->error(409,fn()=>$this->finance->saveItem($this->project['id'],['version'=>999,'title'=>'Stale'],$this->owner,$a['id']));$this->error(403,fn()=>$this->finance->list($this->project['id'],['id'=>$this->owner['id'],'role'=>'client']));$this->error(404,fn()=>$this->finance->list($this->project['id'],['id'=>999,'role'=>'owner']));self::assertCount(2,$this->finance->summary($this->project['id'],$this->owner));
    }
    public function testInternalCostsStaySeparateAndLinkedTaskCannotMove():void
    {
        $cost=$this->finance->saveCost($this->project['id'],['title'=>'PRIVATE internal cost','amount'=>'123,45','state'=>'incurred','incurred_on'=>'2026-12-08'],$this->owner);self::assertSame(12345,$cost['amount_minor']);self::assertSame(12345,$this->finance->summary($this->project['id'],$this->owner)[0]['incurred_cost_minor']);self::assertSame(0,$this->finance->summary($this->project['id'],$this->owner)[0]['invoiced_minor']);$this->error(422,fn()=>$this->finance->saveCost($this->project['id'],['title'=>'Invalid date','amount'=>'0.29','state'=>'incurred'],$this->owner));$this->error(409,fn()=>$this->finance->saveCost($this->project['id'],['version'=>999,'title'=>'Stale','amount'=>'1'],$this->owner,$cost['id']));
        $task=$this->work->save('tasks',['title'=>'Billable work','project_id'=>$this->project['id']],$this->owner);$this->item(['task_id'=>$task['id']]);$this->error(409,fn()=>$this->work->save('tasks',['version'=>1,'project_id'=>null],$this->owner,$task['id']));
    }
    public function testPaginationAndCancelledDraftReleaseAllowsNewInvoice():void
    {
        $this->db->transaction(function(){for($n=0;$n<51;$n++)$this->item(['title'=>'Item '.$n]);});$page=$this->finance->list($this->project['id'],$this->owner,['billing_page'=>2]);self::assertCount(1,$page['items']);self::assertSame(51,$page['meta']['items_total']);$a=$page['items'][0];$draft=$this->finance->invoice($this->project['id'],$this->selection($a),$this->owner);$this->billing->void($draft['id'],'Replace draft',$this->owner);$current=$this->db->one('SELECT * FROM billing_items WHERE id=?',[$a['id']]);$next=$this->finance->invoice($this->project['id'],$this->selection($current),$this->owner);self::assertNotSame($draft['id'],$next['id']);self::assertSame(1,(int)$this->db->run('SELECT COUNT(*) FROM billing_item_allocations WHERE released_at IS NULL')->fetchColumn());self::assertSame(1,(int)$this->db->run('SELECT COUNT(*) FROM billing_item_allocations WHERE released_at IS NOT NULL')->fetchColumn());
    }
    public function testPlansAndInternalCostsNeverLeakThroughClientFinanceGrant():void
    {
        $this->item(['title'=>'PRIVATE planned sales','state'=>'planned']);$this->finance->saveCost($this->project['id'],['title'=>'PRIVATE internal cost','amount'=>'123.45'],$this->owner);$portal=new \App\Portal\PortalService($this->db,new \App\Notifications\QueueService($this->db,$this->config),$this->config);$u=$portal->createAccount($this->project['client_id'],['username'=>'finance-client','email'=>'finance-client@example.com','full_name'=>'Finance client','password'=>'finance-client-long-password'],$this->owner)+['role'=>'client'];$portal->grant($this->project['id'],['user_id'=>$u['id'],'view_finance'=>1],$this->owner);$dto=$portal->project($this->project['id'],$u);self::assertSame([],$dto['finance']);self::assertStringNotContainsString('PRIVATE',json_encode($dto));
    }
}
