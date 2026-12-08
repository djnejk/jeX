<?php
declare(strict_types=1);
namespace Tests;
use App\Auth\AuthService;
use App\Billing\InvoiceService;
use App\Core\{Database,Migrator};
use App\Notifications\{EventNotifications,NotificationPreferences,OverdueService,QueueService,Transport};
use App\Workspace\{WorkspaceRepository,WorkspaceService};
use PHPUnit\Framework\TestCase;
final class OverdueTest extends TestCase
{
    private Database $db;private array $config;private array $owner;private WorkspaceService $work;private OverdueService $overdue;private string $directory;
    protected function setUp():void
    {
        $this->config=require dirname(__DIR__).'/config.example.php';$this->config['database']=['driver'=>'sqlite','sqlite_path'=>':memory:'];$this->config['app']['key']=str_repeat('c',64);$this->directory=dirname(__DIR__).'/storage/overdue-test-'.bin2hex(random_bytes(6));$this->config['billing']['pdf_directory']=$this->directory;
        $this->db=new Database($this->config['database']);(new Migrator($this->db,dirname(__DIR__).'/database/migrations'))->migrate();$this->owner=['id'=>(new AuthService($this->db,$this->config))->seed('overdue-owner-password'),'role'=>'owner'];$this->work=new WorkspaceService(new WorkspaceRepository($this->db));$this->overdue=new OverdueService($this->db,$this->config);
    }
    protected function tearDown():void{foreach(glob($this->directory.'/*.pdf')?:[]as$f)unlink($f);if(is_dir($this->directory))rmdir($this->directory);}
    public function testAllDayBecomesOverdueAtPragueMidnightAndTimedAtUtc():void
    {
        $this->work->save('tasks',['title'=>'All day','due_date'=>'2030-07-01'],$this->owner);$this->work->save('tasks',['title'=>'Timed','due_local'=>'2030-07-01T10:00'],$this->owner);$this->work->save('tasks',['title'=>'Complete','due_date'=>'2000-01-01','status'=>'done'],$this->owner);
        self::assertSame(0,$this->overdue->process('tasks',100,'2030-07-01 08:00:00'));self::assertSame(1,$this->overdue->process('tasks',100,'2030-07-01 08:00:01'));self::assertSame(0,$this->overdue->process('tasks',100,'2030-07-01 21:59:59'));self::assertSame(1,$this->overdue->process('tasks',100,'2030-07-01 22:00:00'));self::assertSame(0,$this->overdue->process('tasks',100,'2030-07-02 22:00:00'));self::assertCount(2,$this->db->all('SELECT * FROM inbox_items'));
    }
    public function testChangedDueDateHasNewEventButSameDeadlineDoesNotSpam():void
    {
        $t=$this->work->save('tasks',['title'=>'Late','due_date'=>'2000-01-01'],$this->owner);self::assertSame(1,$this->overdue->process('tasks'));$key=OverdueService::taskKey($t);self::assertTrue($this->overdue->relevant('task_overdue',$key,$this->owner['id']));self::assertFalse($this->overdue->relevant('task_overdue',$key,999));
        $t=$this->work->save('tasks',['version'=>$t['version'],'due_date'=>'2000-01-02'],$this->owner,$t['id']);self::assertFalse($this->overdue->relevant('task_overdue',$key,$this->owner['id']));self::assertSame(1,$this->overdue->process('tasks'));
        $this->work->save('tasks',['version'=>$t['version'],'due_date'=>'2000-01-01'],$this->owner,$t['id']);self::assertSame(0,$this->overdue->process('tasks'));self::assertCount(2,$this->db->all('SELECT * FROM notification_events'));
    }
    public function testCompletedTaskIsNotSentAndDisabledEventsAreRemembered():void
    {
        $this->config['smtp']['enabled']=true;(new NotificationPreferences($this->db))->save(['event_type'=>'task_overdue','inbox'=>1,'email'=>1,'push'=>0,'version'=>0],$this->owner);$service=new OverdueService($this->db,$this->config);$t=$this->work->save('tasks',['title'=>'Late','due_date'=>'2000-01-01'],$this->owner);$service->process('tasks');$this->work->save('tasks',['version'=>$t['version'],'status'=>'done'],$this->owner,$t['id']);
        $transport=new class implements Transport{public array $sent=[];public function send(array $payload):void{$this->sent[]=$payload;}};(new QueueService($this->db,$this->config,['email'=>$transport]))->work();self::assertCount(0,$transport->sent);self::assertSame('cancelled',$this->db->one('SELECT * FROM notification_jobs')['status']);
        (new NotificationPreferences($this->db))->save(['event_type'=>'task_overdue','inbox'=>0,'email'=>0,'push'=>0,'version'=>1],$this->owner);$this->work->save('tasks',['title'=>'Muted task','due_date'=>'2000-01-01'],$this->owner);self::assertSame(1,$service->process('tasks'));self::assertSame(0,$service->process('tasks'));self::assertCount(1,$this->db->all('SELECT * FROM inbox_items'));
    }
    public function testBatchContinuesPastAlreadyNotifiedTasks():void
    {
        $this->db->transaction(function(){for($n=0;$n<105;$n++)$this->work->save('tasks',['title'=>'Late '.$n,'due_date'=>'2000-01-01'],$this->owner);});self::assertSame(100,$this->overdue->process('tasks'));self::assertSame(5,$this->overdue->process('tasks'));self::assertSame(0,$this->overdue->process('tasks'));
    }
    public function testInvoicePartialPaidAndReversedPaymentRelevance():void
    {
        $billing=new InvoiceService($this->db,$this->config,dirname(__DIR__));$i=$billing->save(['supplier'=>['name'=>'Supplier','street'=>'Street 1','city'=>'Praha','postal_code'=>'11000','country'=>'CZ'],'customer'=>['name'=>'Client','street'=>'Street 2','city'=>'Brno','postal_code'=>'60200','country'=>'CZ'],'issue_date'=>'2000-01-01','due_date'=>'2000-01-15','billing'=>['payment_method'=>'cash'],'items'=>[['title'=>'Work','quantity'=>'1','unit_price'=>'100']]],$this->owner);
        self::assertSame(0,$this->overdue->process('invoices'));$issued=$billing->issue($i['id'],1,$this->owner);$key=OverdueService::invoiceKey($issued);self::assertSame(1,$this->overdue->process('invoices'));self::assertSame(0,$this->overdue->process('invoices'));self::assertTrue($this->overdue->relevant('invoice_overdue',$key,$this->owner['id']));
        $billing->pay($i['id'],['amount'=>'40','paid_on'=>'2000-01-20','method'=>'cash','idempotency_key'=>'overdue-payment-0001'],$this->owner);self::assertTrue($this->overdue->relevant('invoice_overdue',$key,$this->owner['id']));
        $paid=$billing->pay($i['id'],['amount'=>'70','paid_on'=>'2000-01-21','method'=>'cash','idempotency_key'=>'overdue-payment-0002'],$this->owner);self::assertFalse($this->overdue->relevant('invoice_overdue',$key,$this->owner['id']));
        $billing->reversePayment($i['id'],$paid['payments'][1]['id'],'Wrong payment',$this->owner);self::assertTrue($this->overdue->relevant('invoice_overdue',$key,$this->owner['id']));self::assertSame(0,$this->overdue->process('invoices'));
    }
}
