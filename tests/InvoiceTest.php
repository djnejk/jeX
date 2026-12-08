<?php
declare(strict_types=1);
namespace Tests;

use App\Auth\AuthService;
use App\Billing\{Decimal,InvoiceService};
use App\Core\{Database,HttpError,Migrator};
use App\Notifications\{QueueService,Transport};
use App\Workspace\{WorkspaceRepository,WorkspaceService};
use PHPUnit\Framework\TestCase;

final class InvoiceTest extends TestCase
{
    private Database $db;private array $config;private array $owner;private InvoiceService $billing;private string $directory;
    protected function setUp():void
    {
        $root=dirname(__DIR__);$this->config=require $root.'/config.example.php';$this->config['database']=['driver'=>'sqlite','sqlite_path'=>':memory:'];$this->config['app']['key']=str_repeat('c',64);
        $this->directory=$root.'/storage/test-invoices-'.bin2hex(random_bytes(6));$this->config['billing']['pdf_directory']=$this->directory;
        $this->db=new Database($this->config['database']);(new Migrator($this->db,$root.'/database/migrations'))->migrate();
        $this->owner=['id'=>(new AuthService($this->db,$this->config))->seed('long-owner-password'),'role'=>'owner'];$this->billing=new InvoiceService($this->db,$this->config,$root);
    }
    protected function tearDown():void
    {
        foreach(glob($this->directory.'/*.pdf')?:[]as$file)unlink($file);if(is_dir($this->directory))rmdir($this->directory);
    }
    private function error(int $status,callable $fn):void
    {
        try{$fn();self::fail('Expected '.$status);}catch(HttpError $e){self::assertSame($status,$e->status);}
    }
    private function input(array $extra=[]):array
    {
        return array_replace_recursive(['supplier'=>['name'=>'Správce aplikace','street'=>'Příkladná 1','city'=>'Praha','postal_code'=>'11000','country'=>'CZ','company_id'=>'12345678'],'customer'=>['name'=>'Žluťoučký kůň s.r.o.','street'=>'Říční 2','city'=>'Brno','postal_code'=>'60200','country'=>'CZ','email'=>'client@example.com'],'issue_date'=>'2026-12-08','due_date'=>'2026-12-22','currency'=>'CZK','billing'=>['bank_account'=>'123456789/0100','vat_payer'=>0],'items'=>[['title'=>'Vývoj aplikace — česká diakritika','quantity'=>'2.5','unit'=>'hod','unit_price'=>'1200.10','discount_percent'=>'10','vat_percent'=>'0']]],$extra);
    }
    public function testExactArithmeticAndInputBounds():void
    {
        self::assertSame(10,Decimal::parse('0.10'));self::assertSame('1 234,56 Kč',Decimal::money(123456));self::assertSame(1,Decimal::roundRatio(5,10));
        $i=$this->billing->save($this->input(),$this->owner);self::assertSame(270023,(int)$i['total_minor']);self::assertSame(0,(int)$i['tax_minor']);
        $this->error(422,fn()=>Decimal::parse(0.1));$this->error(422,fn()=>Decimal::parse('1.001'));$this->error(422,fn()=>Decimal::parse('9999999999999'));
        $this->error(422,fn()=>$this->billing->save($this->input(['items'=>[['vat_percent'=>'21']]]),$this->owner));
    }
    public function testVatCalculationAndImmutableHistoricalSnapshot():void
    {
        $i=$this->billing->save($this->input(['supplier'=>['vat_id'=>'CZ12345678'],'taxable_date'=>'2026-12-08','billing'=>['vat_payer'=>1],'items'=>[['quantity'=>'1','unit_price'=>'100.00','discount_percent'=>'0','vat_percent'=>'21']]]),$this->owner);
        self::assertSame(10000,(int)$i['subtotal_minor']);self::assertSame(2100,(int)$i['tax_minor']);self::assertSame(12100,(int)$i['total_minor']);
        $issued=$this->billing->issue((int)$i['id'],1,$this->owner);self::assertSame('20260001',$issued['number']);
        $pdf=$this->billing->pdf((int)$i['id'],$this->owner);self::assertStringStartsWith('%PDF-',$pdf['bytes']);
        $this->billing->savePreferences(['supplier'=>['name'=>'Changed supplier'],'bank_account'=>'999/0100'],$this->owner);
        self::assertSame('Správce aplikace',$this->billing->detail((int)$i['id'],$this->owner)['supplier']['name']);self::assertSame($pdf['bytes'],$this->billing->pdf((int)$i['id'],$this->owner)['bytes']);
        $this->error(409,fn()=>$this->billing->save($this->input(['version'=>2]),$this->owner,(int)$i['id']));$this->error(409,fn()=>$this->billing->issue((int)$i['id'],1,$this->owner));
        $this->error(422,fn()=>$this->billing->void((int)$i['id'],'Cannot silently cancel VAT document',$this->owner));
    }
    public function testSequentialNumbersAndInvalidIssueDoesNotConsumeSequence():void
    {
        $bad=$this->billing->save($this->input(['supplier'=>['name'=>'']]),$this->owner);$this->error(422,fn()=>$this->billing->issue((int)$bad['id'],1,$this->owner));
        self::assertSame(0,(int)$this->db->run('SELECT COUNT(*) FROM invoice_number_sequences')->fetchColumn());
        foreach(['20260001','20260002']as$number){$i=$this->billing->save($this->input(),$this->owner);self::assertSame($number,$this->billing->issue((int)$i['id'],1,$this->owner)['number']);}
    }
    public function testPartialPaymentsOverpaymentIdempotencyAndReversal():void
    {
        $i=$this->billing->save($this->input(['items'=>[['quantity'=>'1','unit_price'=>'100.00','discount_percent'=>'0']]]),$this->owner);$this->billing->issue((int)$i['id'],1,$this->owner);
        $payment=['amount'=>'40.00','paid_on'=>'2026-12-08','method'=>'bank','idempotency_key'=>'payment-unique-key-001'];
        $partial=$this->billing->pay((int)$i['id'],$payment,$this->owner);self::assertSame('partially_paid',$partial['status']);self::assertSame(6000,$partial['remaining_minor']);
        $this->billing->pay((int)$i['id'],$payment,$this->owner);self::assertSame(1,(int)$this->db->run('SELECT COUNT(*) FROM invoice_payments')->fetchColumn());
        $this->error(409,fn()=>$this->billing->pay((int)$i['id'],array_replace($payment,['amount'=>'41']),$this->owner));
        $paid=$this->billing->pay((int)$i['id'],array_replace($payment,['amount'=>'70.00','idempotency_key'=>'payment-unique-key-002']),$this->owner);self::assertSame('paid',$paid['status']);self::assertSame(1000,$paid['overpaid_minor']);
        $reversed=$this->billing->reversePayment((int)$i['id'],(int)$paid['payments'][0]['id'],'Chybně zapsaná platba',$this->owner);self::assertSame('partially_paid',$reversed['status']);self::assertSame(4000,$reversed['paid_minor']);
        $this->error(409,fn()=>$this->billing->void((int)$i['id'],'Has payments',$this->owner));
    }
    public function testOwnerAndClientIsolation():void
    {
        $i=$this->billing->save($this->input(),$this->owner);
        $this->error(403,fn()=>$this->billing->detail((int)$i['id'],['id'=>$this->owner['id'],'role'=>'client']));$this->error(404,fn()=>$this->billing->detail((int)$i['id'],['id'=>999,'role'=>'owner']));
        $this->error(409,fn()=>$this->billing->pdf((int)$i['id'],$this->owner));$this->error(409,fn()=>$this->billing->pay((int)$i['id'],['amount'=>'1','paid_on'=>'2026-12-08','idempotency_key'=>'long-enough-payment-key'],$this->owner));
    }
    public function testInvoiceAttachmentIsResolvedOnlyByWorkerAndSendsThroughMock():void
    {
        $i=$this->billing->save($this->input(),$this->owner);$this->billing->issue((int)$i['id'],1,$this->owner);
        $this->config['smtp']['enabled']=true;$billing=new InvoiceService($this->db,$this->config,dirname(__DIR__));
        $job=$billing->send((int)$i['id'],['idempotency_key'=>'email-invoice-test-001'],$this->owner);self::assertSame('pending',$this->db->run('SELECT status FROM notification_jobs WHERE id=?',[$job])->fetchColumn());
        $mock=new class implements Transport {public array $sent=[];public function send(array $payload):void{$this->sent[]=$payload;}};
        (new QueueService($this->db,$this->config,['email'=>$mock]))->work();self::assertCount(1,$mock->sent);self::assertStringStartsWith('%PDF-',$mock->sent[0]['attachment_bytes']);self::assertSame('faktura-20260001.pdf',$mock->sent[0]['attachment_name']);
    }
    public function testClientInvoiceAccessIsExplicitAndProjectionExcludesPaymentNotes():void
    {
        $work=new WorkspaceService(new WorkspaceRepository($this->db));$client=$work->save('clients',['title'=>'Invoice client'],$this->owner);$other=$work->save('clients',['title'=>'Other client'],$this->owner);
        $portal=new \App\Portal\PortalService($this->db,new QueueService($this->db,$this->config),$this->config);
        $a=$portal->createAccount((int)$client['id'],['username'=>'billingclient','email'=>'billingclient@example.com','full_name'=>'Billing Client','password'=>'billing-client-password'],$this->owner)+['role'=>'client'];
        $b=$portal->createAccount((int)$other['id'],['username'=>'otherbilling','email'=>'otherbilling@example.com','full_name'=>'Other Client','password'=>'other-client-password'],$this->owner)+['role'=>'client'];
        $p=$work->save('projects',['title'=>'Order','type'=>'order','client_id'=>$client['id']],$this->owner);
        $i=$this->billing->save($this->input(['project_id'=>$p['id']]),$this->owner);$this->billing->issue((int)$i['id'],1,$this->owner);
        self::assertSame([],$portal->invoices($a));$this->error(404,fn()=>$portal->invoice((int)$i['id'],$a,dirname(__DIR__)));
        $portal->grant((int)$p['id'],['user_id'=>$a['id'],'view_invoices'=>1],$this->owner);
        $this->billing->pay((int)$i['id'],['amount'=>'1','paid_on'=>'2026-12-08','note'=>'SECRET INTERNAL PAYMENT NOTE','idempotency_key'=>'client-test-payment-001'],$this->owner);
        $dto=$portal->invoice((int)$i['id'],$a,dirname(__DIR__));self::assertStringNotContainsString('SECRET',json_encode($dto));self::assertArrayNotHasKey('owner_id',$dto);self::assertArrayNotHasKey('payments',$dto);
        self::assertStringStartsWith('%PDF-',$portal->invoicePdf((int)$i['id'],$a,dirname(__DIR__))['bytes']);
        $this->error(404,fn()=>$portal->invoicePdf((int)$i['id'],$b,dirname(__DIR__)));
        $portal->grant((int)$p['id'],['user_id'=>$a['id'],'enabled'=>0],$this->owner);$this->error(404,fn()=>$portal->invoice((int)$i['id'],$a,dirname(__DIR__)));
        $portal->setInvoiceAccess($a['id'],true,$this->owner);self::assertCount(1,$portal->invoices($a));
        $portal->setInvoiceAccess($a['id'],false,$this->owner);self::assertSame([],$portal->invoices($a));
    }
    public function testOverpaymentOfOneInvoiceDoesNotHideDebtOnAnother():void
    {
        $work=new WorkspaceService(new WorkspaceRepository($this->db));$client=$work->save('clients',['title'=>'Balances'],$this->owner);$project=$work->save('projects',['title'=>'Balances project','type'=>'order','client_id'=>$client['id']],$this->owner);
        $first=null;for($n=0;$n<2;$n++){$i=$this->billing->save($this->input(['project_id'=>$project['id'],'items'=>[['quantity'=>'1','unit_price'=>'100','discount_percent'=>'0']]]),$this->owner);$this->billing->issue((int)$i['id'],1,$this->owner);$first??=$i;}
        $this->billing->pay((int)$first['id'],['amount'=>'150','paid_on'=>'2026-12-08','idempotency_key'=>'overpayment-balance-001'],$this->owner);
        $portal=new \App\Portal\PortalService($this->db,new QueueService($this->db,$this->config),$this->config);$f=$portal->finance((int)$project['id'],$this->owner['id']);
        self::assertSame(20000,(int)$f[0]['invoiced_minor']);self::assertSame(15000,(int)$f[0]['paid_minor']);self::assertSame(10000,(int)$f[0]['remaining_minor']);
        self::assertSame(10000,(int)$this->billing->overview($this->owner)[0]['remaining_minor']);
    }
}
