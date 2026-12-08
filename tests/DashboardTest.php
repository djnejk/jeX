<?php
declare(strict_types=1);
namespace Tests;
use App\Auth\AuthService;
use App\Billing\{InvoiceService,RecurringService};
use App\Core\{Database,HttpError,Migrator};
use App\Notifications\QueueService;
use App\Portal\PortalService;
use App\Workspace\{DashboardService,WorkspaceRepository,WorkspaceService};
use PHPUnit\Framework\TestCase;
final class DashboardTest extends TestCase
{
    private Database $db;private array $config;private array $owner;private WorkspaceService $work;private DashboardService $dashboard;private string $directory;
    protected function setUp():void
    {
        $this->config=require dirname(__DIR__).'/config.example.php';$this->config['database']=['driver'=>'sqlite','sqlite_path'=>':memory:'];$this->config['app']['key']=str_repeat('d',64);$this->directory=dirname(__DIR__).'/storage/dashboard-test-'.bin2hex(random_bytes(6));$this->config['billing']['pdf_directory']=$this->directory;$this->db=new Database($this->config['database']);(new Migrator($this->db,dirname(__DIR__).'/database/migrations'))->migrate();$this->owner=['id'=>(new AuthService($this->db,$this->config))->seed('dashboard-owner-password'),'role'=>'owner'];$this->work=new WorkspaceService(new WorkspaceRepository($this->db));$this->dashboard=new DashboardService($this->db);
    }
    protected function tearDown():void{foreach(glob($this->directory.'/*.pdf')?:[]as$f)unlink($f);if(is_dir($this->directory))rmdir($this->directory);}
    private function order():array{$c=$this->work->save('clients',['title'=>'Dashboard client','street'=>'Example 1','city'=>'Praha','postal_code'=>'11000'],$this->owner);return $this->work->save('projects',['title'=>'Dashboard order','type'=>'order','client_id'=>$c['id'],'status'=>'active'],$this->owner);}
    public function testTodayUsesPragueBoundariesAndClosedTasksDoNotClutterPanels():void
    {
        $this->work->save('tasks',['title'=>'Prague next day','due_local'=>'2030-07-02T00:30','priority'=>4,'status'=>'in_progress'],$this->owner);$this->work->save('tasks',['title'=>'Late','due_date'=>'2030-07-01'],$this->owner);$this->work->save('tasks',['title'=>'Closed','due_date'=>'2030-07-02','status'=>'done','priority'=>4],$this->owner);$this->work->save('tasks',['title'=>'Future','due_date'=>'2030-07-03'],$this->owner);
        $d=$this->dashboard->snapshot($this->owner,'2030-07-01 22:15:00');self::assertSame('2030-07-02',$d['today']);self::assertSame(['Prague next day'],array_column($d['tasks'],'title'));self::assertSame(['Late'],array_column($d['overdue_tasks'],'title'));self::assertSame(['Future'],array_column($d['upcoming'],'title'));self::assertSame(['Prague next day'],array_column($d['important_tasks'],'title'));self::assertSame(['Prague next day'],array_column($d['in_progress_tasks'],'title'));self::assertSame(3,$d['stats']['open']);
        $high=(new WorkspaceRepository($this->db))->list('tasks',$this->owner['id'],['priority'=>'high']);self::assertSame(['Prague next day'],array_column($high['data'],'title'));
    }
    public function testSchoolTermsAndProjectsStayInActiveAcademicContext():void
    {
        $period=$this->work->save('study_periods',['title'=>'Summer','is_current'=>1],$this->owner);$subject=$this->work->save('subjects',['title'=>'Math','period_id'=>$period['id']],$this->owner);$p=$this->work->save('projects',['title'=>'School deadline','type'=>'school','subject_id'=>$subject['id'],'due_date'=>'2030-07-03','status'=>'active'],$this->owner);$this->work->save('tasks',['title'=>'Exam','project_id'=>$p['id'],'due_local'=>'2030-07-02T14:30'],$this->owner);$this->work->save('projects',['title'=>'Personal','status'=>'active'],$this->owner);$this->order();
        $d=$this->dashboard->snapshot($this->owner,'2030-07-02 10:00:00');self::assertSame(['Exam','School deadline'],array_column($d['school_deadlines'],'title'));self::assertSame('Math',$d['school_deadlines'][0]['subject_title']);self::assertCount(1,$d['project_groups']['personal']);self::assertCount(1,$d['project_groups']['school']);self::assertCount(1,$d['project_groups']['order']);
        $this->work->save('study_periods',['version'=>1,'status'=>'archived'],$this->owner,$period['id']);self::assertSame([],$this->dashboard->snapshot($this->owner,'2030-07-02 10:00:00')['school_deadlines']);
    }
    public function testClientCommentsAndUnreadAreSafeBoundedAndOwnerScoped():void
    {
        $p=$this->order();$portal=new PortalService($this->db,new QueueService($this->db,$this->config),$this->config);$u=$portal->createAccount($p['client_id'],['username'=>'dash-client','full_name'=>'Dash client','email'=>'dash@example.com','password'=>'dashboard-client-password'],$this->owner)+['role'=>'client'];$portal->grant($p['id'],['user_id'=>$u['id'],'can_comment'=>1],$this->owner);$c=$portal->comment($p['id'],['body'=>str_repeat('Č',400)],$u);$portal->comment($p['id'],['body'=>'Owner text','visibility'=>'internal'],$this->owner);
        $d=$this->dashboard->snapshot($this->owner);self::assertCount(1,$d['client_comments']);self::assertSame(280,mb_strlen($d['client_comments'][0]['body']));self::assertSame('/projects/'.$p['id'].'#comment-'.$c['id'],$d['client_comments'][0]['url']);self::assertSame(1,$d['stats']['unread']);$foreign=$this->dashboard->snapshot(['id'=>999,'role'=>'owner']);self::assertSame([],$foreign['client_comments']);self::assertSame(0,$foreign['stats']['open']);try{$this->dashboard->snapshot($u);self::fail('Client accessed private dashboard');}catch(HttpError $e){self::assertSame(403,$e->status);}
    }
    public function testOutstandingInvoicesExcludeDraftPaidAndVoidAndKeepExactCents():void
    {
        $p=$this->order();$billing=new InvoiceService($this->db,$this->config,dirname(__DIR__));$billing->savePreferences(['supplier'=>['name'=>'Supplier','street'=>'Street 1','city'=>'Praha','postal_code'=>'11000'],'bank_account'=>'123/0100'],$this->owner);$input=['project_id'=>$p['id'],'issue_date'=>'2030-07-01','due_date'=>'2030-07-02','items'=>[['title'=>'Work','quantity'=>'1','unit_price'=>'123.45']]];
        $draft=$billing->save($input,$this->owner);$open=$billing->save($input,$this->owner);$billing->issue($open['id'],1,$this->owner);$billing->pay($open['id'],['amount'=>'0.29','paid_on'=>'2030-07-01','method'=>'cash','idempotency_key'=>'dashboard-payment-001'],$this->owner);$paid=$billing->save($input,$this->owner);$billing->issue($paid['id'],1,$this->owner);$billing->pay($paid['id'],['amount'=>'130','paid_on'=>'2030-07-01','method'=>'cash','idempotency_key'=>'dashboard-payment-002'],$this->owner);$void=$billing->save($input,$this->owner);$billing->issue($void['id'],1,$this->owner);$billing->void($void['id'],'Cancelled',$this->owner);
        $d=$this->dashboard->snapshot($this->owner,'2030-07-03 10:00:00');self::assertSame([$open['id']],array_column($d['unpaid_invoices'],'id'));self::assertSame(12316,$d['unpaid_invoices'][0]['remaining_minor']);self::assertCount(1,$d['overdue_invoices']);self::assertArrayNotHasKey('customer_snapshot',$d['unpaid_invoices'][0]);self::assertSame([$open['id']],array_column($billing->list(['balance'=>'unpaid'],$this->owner)['data'],'id'));try{$billing->list(['balance'=>'bad'],$this->owner);self::fail('Invalid balance');}catch(HttpError $e){self::assertSame(422,$e->status);}
    }
    public function testRecurringForecastSkipsPauseAndEndWithoutGeneratingAnything():void
    {
        $p=$this->order();$r=new RecurringService($this->db,$this->config,dirname(__DIR__));$s=$r->save($p['id'],['title'=>'Monthly hosting','amount'=>'10.29','start_date'=>'2030-01-31','interval_unit'=>'month'],$this->owner);$this->db->run('INSERT INTO recurring_pauses(service_id,starts_on,ends_on) VALUES(?,?,?)',[$s['id'],'2030-01-01','2030-03-01']);
        $d=$this->dashboard->snapshot($this->owner,'2030-03-25 10:00:00');self::assertSame('2030-03-31',$d['recurring'][0]['next_bill_on']);self::assertSame(1029,$d['recurring'][0]['amount_minor']);self::assertCount(0,$this->db->all('SELECT * FROM invoices'));self::assertCount(0,$this->db->all('SELECT * FROM recurring_occurrences'));$this->db->run("UPDATE recurring_services SET end_date='2030-03-01' WHERE id=?",[$s['id']]);self::assertSame([],$this->dashboard->snapshot($this->owner,'2030-03-25 10:00:00')['recurring']);
    }
}
