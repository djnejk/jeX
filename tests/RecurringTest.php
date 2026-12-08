<?php
declare(strict_types=1);
namespace Tests;
use App\Auth\AuthService;
use App\Billing\{InvoiceService,Recurrence,RecurringService};
use App\Core\{Database,HttpError,Migrator};
use App\Workspace\{WorkspaceRepository,WorkspaceService};
use PHPUnit\Framework\TestCase;
final class RecurringTest extends TestCase
{
    private Database $db;private array $config;private array $owner;private array $project;private RecurringService $service;private string $directory;
    protected function setUp():void
    {
        $root=dirname(__DIR__);$this->config=require $root.'/config.example.php';$this->config['database']=['driver'=>'sqlite','sqlite_path'=>':memory:'];$this->config['app']['key']=str_repeat('e',64);$this->directory=$root.'/storage/recurring-test-'.bin2hex(random_bytes(5));$this->config['billing']['pdf_directory']=$this->directory;
        $this->db=new Database($this->config['database']);(new Migrator($this->db,$root.'/database/migrations'))->migrate();$this->owner=['id'=>(new AuthService($this->db,$this->config))->seed('recurring-owner-password'),'role'=>'owner'];
        $work=new WorkspaceService(new WorkspaceRepository($this->db));$c=$work->save('clients',['title'=>'Client','street'=>'Říční 1','city'=>'Brno','postal_code'=>'60200'],$this->owner);$this->project=$work->save('projects',['title'=>'Hosting','type'=>'order','client_id'=>$c['id']],$this->owner);
        $this->service=new RecurringService($this->db,$this->config,$root,'2024-01-01');
    }
    protected function tearDown():void{foreach(glob($this->directory.'/*.pdf')?:[]as$f)unlink($f);if(is_dir($this->directory))rmdir($this->directory);}
    public function testAnchoredDatesDoNotDriftAndLeapDayReturns():void
    {
        self::assertSame('2024-02-29',Recurrence::date('2024-01-31','month',1,1));self::assertSame('2024-03-31',Recurrence::date('2024-01-31','month',1,2));self::assertSame('2025-02-28',Recurrence::date('2024-02-29','year',1,1));self::assertSame('2028-02-29',Recurrence::date('2024-02-29','year',1,4));self::assertSame('2024-04-30',Recurrence::date('2024-01-31','month',3,1));self::assertSame('2024-02-14',Recurrence::date('2024-01-31','week',2,1));
    }
    public function testCatchUpIsIdempotentAndHistoricalPriceIsImmutable():void
    {
        $s=$this->service->save((int)$this->project['id'],['title'=>'Hosting','amount'=>'100','start_date'=>'2024-01-31','interval_unit'=>'month'],$this->owner);
        self::assertSame(['processed'=>3,'failed_services'=>[]],$this->service->process('2024-03-31'));self::assertSame(0,$this->service->process('2024-03-31')['processed']);self::assertSame(3,(int)$this->db->run('SELECT COUNT(*) FROM invoices')->fetchColumn());
        $s=$this->service->detail((int)$s['id'],$this->owner);self::assertSame('2024-04-30',$s['next_bill_on']);$this->service->save((int)$this->project['id'],['amount'=>'200','version'=>$s['version']],$this->owner,(int)$s['id']);$this->service->process('2024-04-30');
        self::assertSame([10000,10000,10000,20000],array_map('intval',array_column($this->db->all('SELECT amount_minor FROM recurring_occurrences ORDER BY period_start'),'amount_minor')));
    }
    public function testPauseSkipsPeriodsWithoutBackBillingAndEndStopsSchedule():void
    {
        $s=$this->service->save((int)$this->project['id'],['title'=>'Maintenance','amount'=>'100','start_date'=>'2024-01-01','end_date'=>'2024-03-01'],$this->owner);
        $this->db->run('INSERT INTO recurring_pauses(service_id,starts_on,ends_on) VALUES(?,?,?)',[$s['id'],'2024-02-01','2024-03-01']);$result=$this->service->process('2024-05-01');self::assertSame(3,$result['processed']);
        self::assertSame(['drafted','skipped','drafted'],array_column($this->db->all('SELECT status FROM recurring_occurrences ORDER BY period_start'),'status'));self::assertSame(2,(int)$this->db->run('SELECT COUNT(*) FROM invoices')->fetchColumn());self::assertSame('ended',$this->service->detail((int)$s['id'],$this->owner)['status']);
    }
    public function testReminderModeDoesNotCreateInvoice():void
    {
        $this->service->save((int)$this->project['id'],['title'=>'Renew domain','amount'=>'300','start_date'=>'2024-01-01','interval_unit'=>'year','mode'=>'reminder'],$this->owner);$this->service->process('2024-01-01');self::assertSame(0,(int)$this->db->run('SELECT COUNT(*) FROM invoices')->fetchColumn());self::assertSame(1,(int)$this->db->run('SELECT COUNT(*) FROM inbox_items')->fetchColumn());self::assertSame('reminded',$this->db->run('SELECT status FROM recurring_occurrences')->fetchColumn());
    }
    public function testAutomaticIssueRequiresExplicitPermissionAndFailureRollsBack():void
    {
        try{$this->service->save((int)$this->project['id'],['title'=>'Unsafe auto issue','amount'=>'100','start_date'=>'2024-01-01','mode'=>'issue','allow_auto_issue'=>1],$this->owner);self::fail('Auto issue unexpectedly permitted');}catch(HttpError $e){self::assertSame(422,$e->status);}
        $this->config['billing']['auto_issue_enabled']=true;$billing=new InvoiceService($this->db,$this->config,dirname(__DIR__));$billing->savePreferences(['supplier'=>['name'=>'Owner','street'=>'Příkladná 1','city'=>'Praha','postal_code'=>'11000','country'=>'CZ'],'bank_account'=>'123/0100'],$this->owner);$service=new RecurringService($this->db,$this->config,dirname(__DIR__),'2024-01-01');
        $s=$service->save((int)$this->project['id'],['title'=>'Explicit auto issue','amount'=>'100','start_date'=>'2024-01-01','mode'=>'issue','allow_auto_issue'=>1],$this->owner);
        $billing->savePreferences(['bank_account'=>'','iban'=>''],$this->owner);self::assertSame([(int)$s['id']],$service->process('2024-01-01')['failed_services']);self::assertSame(0,(int)$this->db->run('SELECT COUNT(*) FROM invoices')->fetchColumn());self::assertSame(0,(int)$this->db->run('SELECT COUNT(*) FROM recurring_occurrences')->fetchColumn());self::assertSame('2024-01-01',$service->detail((int)$s['id'],$this->owner)['next_bill_on']);
        $billing->savePreferences(['bank_account'=>'123/0100'],$this->owner);self::assertSame(1,$service->process('2024-01-01')['processed']);self::assertSame('issued',$this->db->run('SELECT state FROM invoices')->fetchColumn());
    }
    public function testFailingBatchCannotPermanentlyStarveLaterDueServices():void
    {
        $ids=[];for($n=0;$n<101;$n++)$ids[]=$this->service->save($this->project['id'],['title'=>'Fair batch '.$n,'amount'=>'10.00','start_date'=>'2030-01-01','interval_unit'=>'year','mode'=>'reminder'],$this->owner)['id'];
        // Simulate older, explicitly configured issue services whose global permission
        // was subsequently disabled. The last reminder service is still valid.
        $this->db->run("UPDATE recurring_services SET mode='issue',allow_auto_issue=1,updated_at='2000-01-01 00:00:00' WHERE id<>?",[end($ids)]);$this->db->run("UPDATE recurring_services SET updated_at='2000-01-01 00:00:00' WHERE id=?",[end($ids)]);
        $first=$this->service->process('2030-01-01');self::assertSame(0,$first['processed']);self::assertCount(100,$first['failed_services']);
        $second=$this->service->process('2030-01-01');self::assertSame(1,$second['processed']);self::assertSame(1,(int)$this->db->run('SELECT COUNT(*) FROM recurring_occurrences WHERE service_id=?',[end($ids)])->fetchColumn());self::assertSame('2031-01-01',$this->db->run('SELECT next_bill_on FROM recurring_services WHERE id=?',[end($ids)])->fetchColumn());
    }

}
