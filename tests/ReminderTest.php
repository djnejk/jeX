<?php
declare(strict_types=1);
namespace Tests;
use App\Auth\AuthService;
use App\Core\{Database,HttpError,Migrator};
use App\Notifications\{QueueService,ReminderService,Transport};
use App\Workspace\{WorkspaceRepository,WorkspaceService};
use PHPUnit\Framework\TestCase;

final class ReminderTest extends TestCase
{
    private Database $db;private array $config;private array $owner;private WorkspaceService $work;private ReminderService $reminders;
    protected function setUp():void
    {
        $this->config=require dirname(__DIR__).'/config.example.php';$this->config['database']=['driver'=>'sqlite','sqlite_path'=>':memory:'];$this->config['app']['key']=str_repeat('a',64);
        $this->db=new Database($this->config['database']);(new Migrator($this->db,dirname(__DIR__).'/database/migrations'))->migrate();
        $this->owner=['id'=>(new AuthService($this->db,$this->config))->seed('reminder-owner-password'),'role'=>'owner'];
        $this->work=new WorkspaceService(new WorkspaceRepository($this->db));$this->reminders=new ReminderService($this->db,$this->config);
    }
    private function task(array $input=[]):array{return $this->work->save('tasks',array_replace(['title'=>'Reminder task','due_date'=>'2030-07-01'],$input),$this->owner);}
    private function error(int $status,callable $fn):void{try{$fn();self::fail('Expected error');}catch(HttpError $e){self::assertSame($status,$e->status);}}
    public function testRelativeAndAbsoluteTimeZonesAndMissingDueDate():void
    {
        $task=$this->task();$r=$this->reminders->save($task['id'],['offset_minutes'=>60],$this->owner);self::assertSame('2030-07-01 06:00:00',$r['scheduled_at']);
        $winter=$this->task(['due_date'=>'2030-01-01']);$r=$this->reminders->save($winter['id'],['offset_minutes'=>0],$this->owner);self::assertSame('2030-01-01 08:00:00',$r['scheduled_at']);
        $timed=$this->task(['due_date'=>null,'due_local'=>'2030-07-01T10:30']);$r=$this->reminders->save($timed['id'],['offset_minutes'=>1440],$this->owner);self::assertSame('2030-06-30 08:30:00',$r['scheduled_at']);
        $none=$this->task(['due_date'=>null]);$r=$this->reminders->save($none['id'],[],$this->owner);self::assertNull($r['scheduled_at']);self::assertSame('waiting',$r['status']);
        $absolute=$this->reminders->save($none['id'],['kind'=>'absolute','absolute_local'=>'2030-07-01T10:15'],$this->owner);self::assertSame('2030-07-01 08:15:00',$absolute['scheduled_at']);
        $this->error(422,fn()=>$this->reminders->save($none['id'],['kind'=>'absolute','absolute_local'=>'2026-03-29T02:30'],$this->owner));
        $this->error(422,fn()=>$this->reminders->save($none['id'],['offset_minutes'=>-1],$this->owner));
        $this->error(422,fn()=>$this->reminders->save($none['id'],['email_enabled'=>'false'],$this->owner));
    }
    public function testTaskChangesRebaseRelativeButKeepAbsoluteAndWaitWhenCleared():void
    {
        $t=$this->task();$this->reminders->save($t['id'],['offset_minutes'=>60],$this->owner);$absolute=$this->reminders->save($t['id'],['kind'=>'absolute','absolute_local'=>'2030-06-01T09:00'],$this->owner);
        $t=$this->work->save('tasks',['version'=>$t['version'],'due_date'=>'2030-08-01'],$this->owner,$t['id']);$rows=$this->reminders->list($t['id'],$this->owner);$relative=array_values(array_filter($rows,fn($r)=>$r['kind']==='relative'))[0];self::assertSame('2030-08-01 06:00:00',$relative['scheduled_at']);self::assertSame(2,$relative['generation']);
        self::assertSame($absolute['scheduled_at'],$rows[0]['scheduled_at']);
        $this->work->save('tasks',['version'=>$t['version'],'due_date'=>null],$this->owner,$t['id']);$relative=$this->db->one('SELECT * FROM task_reminders WHERE id=?',[$relative['id']]);self::assertSame('waiting',$relative['status']);self::assertNull($relative['scheduled_at']);
    }
    public function testCatchUpDedupeAndDisabledTransportsStillCreateInboxOnly():void
    {
        $t=$this->task(['due_date'=>'2000-01-01']);$r=$this->reminders->save($t['id'],['email_enabled'=>1,'push_enabled'=>1],$this->owner);
        self::assertSame(1,$this->reminders->process());self::assertSame(0,$this->reminders->process());self::assertCount(1,$this->db->all('SELECT * FROM inbox_items'));self::assertCount(0,$this->db->all('SELECT * FROM notification_jobs'));self::assertSame('dispatched',$this->reminders->list($t['id'],$this->owner)[0]['status']);
        self::assertSame('/tasks/'.$t['id'],$this->db->one('SELECT * FROM inbox_items')['target_path']);
    }
    public function testCompletionCancelsQueuedAndReservedDeliveryAndReopenRearms():void
    {
        $this->config['smtp']['enabled']=true;$service=new ReminderService($this->db,$this->config);
        $t=$this->task(['due_date'=>'2000-01-01']);$r=$service->save($t['id'],['email_enabled'=>1],$this->owner);$service->process();
        $transport=new class implements Transport{public array $sent=[];public function send(array $payload):void{$this->sent[]=$payload;}};$queue=new QueueService($this->db,$this->config,['email'=>$transport]);$job=$queue->reserve();self::assertNotNull($job);
        $t=$this->work->save('tasks',['version'=>$t['version'],'status'=>'done'],$this->owner,$t['id']);self::assertSame('cancelled',$this->db->one('SELECT * FROM notification_jobs')['status']);self::assertSame('cancelled',$service->list($t['id'],$this->owner)[0]['status']);
        self::assertNull($service->delivery(['reminder_id'=>$r['id'],'generation'=>1],$this->owner['id'],'email'));
        $this->work->save('tasks',['version'=>$t['version'],'status'=>'in_progress'],$this->owner,$t['id']);self::assertSame(1,$service->process());self::assertSame(1,$queue->work());self::assertCount(1,$transport->sent);self::assertStringContainsString('Reminder task',$transport->sent[0]['message']);self::assertCount(2,$this->db->all('SELECT * FROM inbox_items'));
    }
    public function testRebaseCancelsStaleJobsAndWorkerGuardRejectsForcedRetry():void
    {
        $this->config['smtp']['enabled']=true;$service=new ReminderService($this->db,$this->config);$t=$this->task(['due_date'=>'2000-01-01']);$service->save($t['id'],['email_enabled'=>1],$this->owner);$service->process();
        $this->work->save('tasks',['version'=>$t['version'],'due_date'=>'2030-01-01'],$this->owner,$t['id']);self::assertSame('cancelled',$this->db->one('SELECT * FROM notification_jobs')['status']);
        $this->db->run("UPDATE notification_jobs SET status='failed'");$queue=new QueueService($this->db,$this->config,['email'=>new class implements Transport{public function send(array $payload):void{throw new \LogicException('Must not send stale reminder');}}]);$queue->control(1,$this->owner['id'],'retry');self::assertSame(1,$queue->work());self::assertSame('cancelled',$this->db->one('SELECT * FROM notification_jobs')['status']);self::assertCount(0,$this->db->all('SELECT * FROM notification_delivery_attempts'));
    }
    public function testOwnerIsolationVersionAndExplicitCancellation():void
    {
        $t=$this->task();$r=$this->reminders->save($t['id'],[],$this->owner);$foreign=['id'=>999,'role'=>'owner'];
        $this->error(404,fn()=>$this->reminders->list($t['id'],$foreign));$this->error(404,fn()=>$this->reminders->save($t['id'],[],$foreign));$this->error(403,fn()=>$this->reminders->list($t['id'],['id'=>$this->owner['id'],'role'=>'client']));
        $this->error(409,fn()=>$this->reminders->save($t['id'],['version'=>2],$this->owner,$r['id']));$this->reminders->cancel($t['id'],$r['id'],1,$this->owner);
        $this->work->save('tasks',['version'=>$t['version'],'due_date'=>'2000-01-01'],$this->owner,$t['id']);self::assertSame(0,$this->reminders->process());self::assertSame(0,$this->reminders->list($t['id'],$this->owner)[0]['enabled']);
        $this->error(409,fn()=>$this->reminders->cancel($t['id'],$r['id'],1,$this->owner));
    }
    public function testReminderInboxAndQueueRollbackWithDomainTransaction():void
    {
        $this->config['smtp']['enabled']=true;$service=new ReminderService($this->db,$this->config);$t=$this->task(['due_date'=>'2000-01-01']);$service->save($t['id'],['email_enabled'=>1],$this->owner);
        try{$this->db->transaction(function()use($service){$service->process();throw new \RuntimeException('rollback');});}catch(\RuntimeException){}
        self::assertCount(0,$this->db->all('SELECT * FROM inbox_items'));self::assertCount(0,$this->db->all('SELECT * FROM notification_jobs'));self::assertCount(0,$this->db->all('SELECT * FROM task_reminder_jobs'));self::assertSame(1,$service->process());
    }
    public function testWorkerUsesCurrentTitleAndChannelSwitch():void
    {
        $this->config['wirepusher']['enabled']=true;$service=new ReminderService($this->db,$this->config);$t=$this->task(['due_date'=>'2000-01-01']);$r=$service->save($t['id'],['push_enabled'=>1],$this->owner);$service->process();
        $this->work->save('tasks',['version'=>$t['version'],'title'=>'Fresh title'],$this->owner,$t['id']);$payload=$service->delivery(['reminder_id'=>$r['id'],'generation'=>1],$this->owner['id'],'push');self::assertStringContainsString('Fresh title',$payload['message']);
        $this->config['wirepusher']['enabled']=false;$service=new ReminderService($this->db,$this->config);self::assertNull($service->delivery(['reminder_id'=>$r['id'],'generation'=>1],$this->owner['id'],'push'));
    }
}
