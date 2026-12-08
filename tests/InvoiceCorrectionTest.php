<?php
declare(strict_types=1);
namespace Tests;
use App\Auth\AuthService;
use App\Billing\{InvoiceCorrectionService,InvoiceService};
use App\Core\{Database,HttpError,Migrator};
use PHPUnit\Framework\TestCase;
final class InvoiceCorrectionTest extends TestCase
{
    private Database $db;private array $config;private array $owner;private InvoiceService $billing;private InvoiceCorrectionService $corrections;private string $directory;
    protected function setUp():void
    {
        $this->config=require dirname(__DIR__).'/config.example.php';$this->config['database']=['driver'=>'sqlite','sqlite_path'=>':memory:'];$this->config['app']['key']=str_repeat('c',64);$this->directory=dirname(__DIR__).'/storage/correction-test-'.bin2hex(random_bytes(6));$this->config['billing']['pdf_directory']=$this->directory;
        $this->db=new Database($this->config['database']);(new Migrator($this->db,dirname(__DIR__).'/database/migrations'))->migrate();$this->owner=['id'=>(new AuthService($this->db,$this->config))->seed('correction-test-password'),'role'=>'owner'];$this->billing=new InvoiceService($this->db,$this->config,dirname(__DIR__));$this->corrections=new InvoiceCorrectionService($this->db,$this->config,dirname(__DIR__));
    }
    protected function tearDown():void{foreach(glob($this->directory.'/*.pdf')?:[]as$f)unlink($f);if(is_dir($this->directory))rmdir($this->directory);}
    private function issued(?int $client=null):array
    {
        $d=$this->billing->save(['client_id'=>$client,'supplier'=>['name'=>'Dodavatel','street'=>'Testovací 1','city'=>'Praha','postal_code'=>'11000','country'=>'CZ','vat_id'=>'CZ12345678'],'customer'=>['name'=>'Odběratel','street'=>'Adresa 2','city'=>'Brno','postal_code'=>'60200','country'=>'CZ'],'billing'=>['vat_payer'=>1,'payment_method'=>'cash'],'issue_date'=>'2026-01-01','due_date'=>'2026-01-15','taxable_date'=>'2026-01-01','items'=>[['title'=>'Práce','quantity'=>'1','unit_price'=>'100.10','vat_percent'=>'21']]],$this->owner);return $this->billing->issue($d['id'],$d['version'],$this->owner);
    }
    private function input(array $extra=[]):array{return array_merge(['reason'=>'Plnění bylo zrušeno dohodou','reason_date'=>'2026-02-01','idempotency_key'=>'correction-idempotent-001'],$extra);}
    public function testFullCorrectionIsImmutableExactAndIdempotentWithoutChangingOriginalPdf():void
    {
        $d=$this->issued();$before=$this->billing->pdf($d['id'],$this->owner);$c=$this->corrections->create($d['id'],$this->input(),$this->owner);self::assertSame(-12112,$c['total_minor']);self::assertSame('OD-'.$d['number'],$c['number']);self::assertSame('void',$this->billing->detail($d['id'],$this->owner)['state']);self::assertSame($before['bytes'],$this->billing->pdf($d['id'],$this->owner)['bytes']);
        self::assertSame($c,$this->corrections->create($d['id'],$this->input(),$this->owner));self::assertCount(1,$this->db->all('SELECT * FROM invoice_corrections'));$pdf=$this->corrections->pdf($d['id'],$this->owner['id']);self::assertStringStartsWith('%PDF',$pdf['bytes']);
        $snapshot=json_decode($this->db->one('SELECT snapshot FROM invoice_corrections')['snapshot'],true);self::assertSame(-10010,$snapshot['subtotal_minor']);self::assertSame(-2102,$snapshot['tax_minor']);self::assertSame(-12112,$snapshot['items'][0]['total_minor']);self::assertSame($d['number'],$snapshot['original_number']);
        self::assertSame([],$this->billing->overview($this->owner));
        try{$this->corrections->pdf($d['id'],999);self::fail('Expected owner scope');}catch(HttpError $e){self::assertSame(404,$e->status);}
    }
    public function testClientCorrectionPdfNeedsCurrentInvoicePermission():void
    {
        $work=new \App\Workspace\WorkspaceService(new \App\Workspace\WorkspaceRepository($this->db));$client=$work->save('clients',['title'=>'Correction client'],$this->owner);$portal=new \App\Portal\PortalService($this->db,new \App\Notifications\QueueService($this->db,$this->config),$this->config);
        $a=$portal->createAccount($client['id'],['username'=>'correction-client-a','email'=>'ca@example.com','full_name'=>'A','password'=>'correction-client-password'],$this->owner)+['role'=>'client'];$b=$portal->createAccount($client['id'],['username'=>'correction-client-b','email'=>'cb@example.com','full_name'=>'B','password'=>'correction-client-password'],$this->owner)+['role'=>'client'];$portal->setInvoiceAccess($a['id'],true,$this->owner);
        $d=$this->issued($client['id']);$this->corrections->create($d['id'],$this->input(),$this->owner);self::assertStringStartsWith('%PDF',$portal->correctionPdf($d['id'],$a,dirname(__DIR__))['bytes']);
        try{$portal->correctionPdf($d['id'],$b,dirname(__DIR__));self::fail('Expected permission guard');}catch(HttpError $e){self::assertSame(404,$e->status);}$portal->setInvoiceAccess($a['id'],false,$this->owner);
        try{$portal->correctionPdf($d['id'],$a,dirname(__DIR__));self::fail('Expected revoked permission guard');}catch(HttpError $e){self::assertSame(404,$e->status);}
    }
    public function testPaidInvoiceCreatesRefundLiabilityWithoutAlteringOriginalPayments():void
    {
        $d=$this->issued();$this->billing->pay($d['id'],['amount'=>'1','paid_on'=>'2026-01-02','method'=>'cash','idempotency_key'=>'correction-payment-001'],$this->owner);$this->corrections->create($d['id'],$this->input(),$this->owner);$detail=$this->billing->detail($d['id'],$this->owner);self::assertSame(100,$detail['overpaid_minor']);self::assertSame(100,$detail['paid_minor']);self::assertSame('void',$detail['state']);
        $refunds=new \App\Billing\InvoiceRefundService($this->db,$this->config,dirname(__DIR__));$refunds->create($d['id'],['amount'=>'1','paid_on'=>'2026-02-01','method'=>'cash','idempotency_key'=>'refund-payment-0001'],$this->owner);self::assertSame(0,$this->billing->detail($d['id'],$this->owner)['overpaid_minor']);self::assertSame(1,(int)$this->db->run('SELECT COUNT(*) FROM invoice_payments WHERE reversed_at IS NULL')->fetchColumn());
        try{$this->corrections->create($d['id'],$this->input(['idempotency_key'=>'another-correction-001']),$this->owner);self::fail('Already fully corrected');}catch(HttpError $e){self::assertSame(409,$e->status);}
    }
}
