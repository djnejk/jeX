<?php
declare(strict_types=1);
namespace Tests;
use App\Auth\AuthService;
use App\Billing\RecurringService;
use App\Core\{Database,Migrator};
use App\Notifications\{NotificationPreferences,QueueService,Transport,UpcomingService};
use App\Workspace\{WorkspaceRepository,WorkspaceService};
use PHPUnit\Framework\TestCase;
final class UpcomingTest extends TestCase
{
    private Database $db;private array $config;private array $owner;private WorkspaceService $work;private UpcomingService $service;
    protected function setUp():void
    {
        $this->config=require dirname(__DIR__).'/config.example.php';$this->config['database']=['driver'=>'sqlite','sqlite_path'=>':memory:'];$this->config['app']['key']=str_repeat('c',64);
        $this->db=new Database($this->config['database']);(new Migrator($this->db,dirname(__DIR__).'/database/migrations'))->migrate();$this->owner=['id'=>(new AuthService($this->db,$this->config))->seed('upcoming-test-password'),'role'=>'owner'];$this->work=new WorkspaceService(new WorkspaceRepository($this->db));$this->service=new UpcomingService($this->db,$this->config);
    }
    private function project(array $i=[]):array{return $this->work->save('projects',array_merge(['title'=>'Project','due_date'=>'2030-07-04','status'=>'active'],$i),$this->owner);}
    public function testPragueWindowDeadlineChangesStatusesAndOwnerScope():void
    {
        $p=$this->project();$this->project(['status'=>'paused']);$this->project(['status'=>'done']);$this->project(['due_date'=>'2030-06-29']);$this->project(['due_date'=>null]);
        self::assertSame(0,$this->service->process('projects',100,'2030-06-30 21:59:59'));self::assertSame(1,$this->service->process('projects',100,'2030-06-30 22:00:00'));self::assertSame(0,$this->service->process('projects',100,'2030-07-01 10:00:00'));
        $key=$this->db->one('SELECT event_key FROM notification_events')['event_key'];self::assertTrue($this->service->relevant('project_upcoming',$key,$this->owner['id'],'2030-07-01'));self::assertFalse($this->service->relevant('project_upcoming',$key,999,'2030-07-01'));self::assertFalse($this->service->relevant('project_upcoming',$key,$this->owner['id'],'2030-07-05'));
        $p=$this->work->save('projects',['due_date'=>'2030-07-03','version'=>$p['version']],$this->owner,$p['id']);self::assertFalse($this->service->relevant('project_upcoming',$key,$this->owner['id'],'2030-07-01'));self::assertSame(1,$this->service->process('projects',100,'2030-07-01'));
        $this->work->save('projects',['due_date'=>'2030-07-04','version'=>$p['version']],$this->owner,$p['id']);self::assertSame(0,$this->service->process('projects',100,'2030-07-01'));self::assertCount(2,$this->db->all('SELECT * FROM inbox_items'));
    }
    public function testServiceProjectionRespectsPauseEndCursorAndNeverBills():void
    {
        $client=$this->work->save('clients',['title'=>'Client'],$this->owner);$p=$this->project(['type'=>'order','client_id'=>$client['id'],'due_date'=>null]);$recurring=new RecurringService($this->db,$this->config,dirname(__DIR__));
        $s=$recurring->save($p['id'],['title'=>'Hosting','amount'=>'100.10','start_date'=>'2030-07-08','interval_unit'=>'month'],$this->owner);
        self::assertSame(0,$this->service->process('services',100,'2030-06-30'));self::assertSame(1,$this->service->process('services',100,'2030-07-01'));self::assertSame(0,$this->service->process('services',100,'2030-07-02'));
        $key=$this->db->one('SELECT event_key FROM notification_events')['event_key'];self::assertTrue($this->service->relevant('service_upcoming',$key,$this->owner['id'],'2030-07-01'));
        $this->db->run('INSERT INTO recurring_pauses(service_id,starts_on,ends_on) VALUES(?,?,?)',[$s['id'],'2030-07-01','2030-08-01']);self::assertFalse($this->service->relevant('service_upcoming',$key,$this->owner['id'],'2030-07-01'));self::assertSame(0,$this->service->process('services',100,'2030-07-01'));
        self::assertCount(0,$this->db->all('SELECT * FROM invoices'));self::assertCount(0,$this->db->all('SELECT * FROM recurring_occurrences'));self::assertSame(0,$recurring->detail($s['id'],$this->owner)['next_index']);
        $this->db->run('UPDATE recurring_services SET end_date=? WHERE id=?',['2030-08-01',$s['id']]);self::assertSame(0,$this->service->process('services',100,'2030-08-01'));
    }
    public function testBatchSkipsReceiptsAndMutedEventsAreRemembered():void
    {
        $this->db->transaction(function(){for($n=0;$n<104;$n++)$this->project();});self::assertSame(100,$this->service->process('projects',100,'2030-07-01'));self::assertSame(4,$this->service->process('projects',100,'2030-07-01'));
        (new NotificationPreferences($this->db))->save(['event_type'=>'project_upcoming','inbox'=>0,'email'=>0,'push'=>0,'version'=>0],$this->owner);$this->project();self::assertSame(1,$this->service->process('projects',100,'2030-07-01'));self::assertSame(0,$this->service->process('projects',100,'2030-07-01'));self::assertCount(104,$this->db->all('SELECT * FROM inbox_items'));
    }
    public function testQueuedProjectIsCancelledAfterCompletion():void
    {
        $this->config['smtp']['enabled']=true;(new NotificationPreferences($this->db))->save(['event_type'=>'project_upcoming','inbox'=>1,'email'=>1,'push'=>0,'version'=>0],$this->owner);
        $today=(new \DateTimeImmutable('today',new \DateTimeZone('Europe/Prague')))->format('Y-m-d');$p=$this->project(['due_date'=>$today]);(new UpcomingService($this->db,$this->config))->process('projects');
        self::assertCount(1,$this->db->all('SELECT * FROM notification_jobs'));$this->work->save('projects',['status'=>'done','version'=>$p['version']],$this->owner,$p['id']);
        $transport=new class implements Transport{public array $sent=[];public function send(array $payload):void{$this->sent[]=$payload;}};(new QueueService($this->db,$this->config,['email'=>$transport]))->work();self::assertCount(0,$transport->sent);self::assertSame('cancelled',$this->db->one('SELECT status FROM notification_jobs')['status']);
    }
}
