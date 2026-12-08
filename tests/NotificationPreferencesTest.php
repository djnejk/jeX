<?php
declare(strict_types=1);
namespace Tests;
use App\Auth\AuthService;
use App\Core\{Database,HttpError,Migrator};
use App\Notifications\{EventNotifications,NotificationPreferences,QueueService,ReminderService,Transport};
use App\Workspace\{WorkspaceRepository,WorkspaceService};
use PHPUnit\Framework\TestCase;
final class NotificationPreferencesTest extends TestCase
{
    private Database $db;private array $config;private array $owner;private NotificationPreferences $prefs;
    protected function setUp():void
    {
        $this->config=require dirname(__DIR__).'/config.example.php';$this->config['database']=['driver'=>'sqlite','sqlite_path'=>':memory:'];$this->config['app']['key']=str_repeat('c',64);$this->config['smtp']['enabled']=true;$this->config['wirepusher']['enabled']=true;
        $this->db=new Database($this->config['database']);(new Migrator($this->db,dirname(__DIR__).'/database/migrations'))->migrate();$this->owner=['id'=>(new AuthService($this->db,$this->config))->seed('preference-owner-password'),'role'=>'owner'];$this->prefs=new NotificationPreferences($this->db);
    }
    private function set(string $type,int $inbox,int $email,int $push,int $version=0):array{return $this->prefs->save(['event_type'=>$type,'inbox'=>$inbox,'email'=>$email,'push'=>$push,'version'=>$version],$this->owner);}
    private function error(int $status,callable $fn):void{try{$fn();self::fail('Expected error');}catch(HttpError $e){self::assertSame($status,$e->status);}}
    public function testDefaultsValidationVersionsAndOwnerScope():void
    {
        self::assertCount(10,$this->prefs->list($this->owner));self::assertFalse($this->prefs->channels($this->owner['id'],'recurring_created')['email']);$p=$this->set('client_comment',1,0,1);self::assertSame(1,$p['version']);self::assertFalse($p['email']);
        $this->error(409,fn()=>$this->set('client_comment',0,0,0));$this->error(422,fn()=>$this->set('task_reminder',0,0,0));$this->error(422,fn()=>$this->set('password_reset',1,0,0));
        $this->error(403,fn()=>$this->prefs->list(['id'=>$this->owner['id'],'role'=>'client']));self::assertTrue($this->prefs->channels(999,'client_comment')['email']);
        $this->error(422,fn()=>$this->prefs->save(['event_type'=>'client_request','inbox'=>'false','email'=>1,'push'=>0,'version'=>0],$this->owner));
    }
    public function testSelectedChannelsAndTransactionalDedupe():void
    {
        $this->set('client_request',0,0,1);$events=new EventNotifications($this->db,$this->config);
        $this->db->transaction(function()use($events){$events->emit($this->owner['id'],'client_request','request:123','Request','Body','/projects/1');$events->emit($this->owner['id'],'client_request','request:123','Request','Body','/projects/1');});
        self::assertCount(0,$this->db->all('SELECT * FROM inbox_items'));self::assertCount(1,$this->db->all('SELECT * FROM notification_jobs'));self::assertSame('push',$this->db->one('SELECT * FROM notification_jobs')['channel']);
        try{$this->db->transaction(function()use($events){$events->emit($this->owner['id'],'client_request','request:124','Request','Body','/projects/1');throw new \RuntimeException('rollback');});}catch(\RuntimeException){}self::assertCount(1,$this->db->all('SELECT * FROM notification_jobs'));
    }
    public function testPreferenceChangeCancelsExistingOutgoingJobsBeforeTransport():void
    {
        $events=new EventNotifications($this->db,$this->config);$events->emit($this->owner['id'],'client_comment','comment:1','Comment','Body','/projects/1');$this->set('client_comment',1,0,0);
        $transport=new class implements Transport{public array $sent=[];public function send(array $payload):void{$this->sent[]=$payload;}};$queue=new QueueService($this->db,$this->config,['email'=>$transport,'push'=>$transport]);self::assertSame(2,$queue->work());self::assertCount(0,$transport->sent);self::assertCount(2,$this->db->all("SELECT * FROM notification_jobs WHERE status='cancelled'"));self::assertCount(1,$this->db->all('SELECT * FROM inbox_items'));
    }
    public function testReminderPreferenceCapsPerTaskSelection():void
    {
        $this->set('task_reminder',1,0,1);$work=new WorkspaceService(new WorkspaceRepository($this->db));$t=$work->save('tasks',['title'=>'Reminder','due_date'=>'2000-01-01'],$this->owner);$service=new ReminderService($this->db,$this->config);$r=$service->save($t['id'],['email_enabled'=>1,'push_enabled'=>1],$this->owner);$service->process();
        self::assertCount(1,$this->db->all('SELECT * FROM notification_jobs'));self::assertSame('push',$this->db->one('SELECT * FROM notification_jobs')['channel']);$this->set('task_reminder',1,0,0,1);self::assertNull($service->delivery(['reminder_id'=>$r['id'],'generation'=>1],$this->owner['id'],'push'));
    }
    public function testLegacyUnscopedClientJobsCannotBypassNewAuthorization():void
    {
        $queue=new QueueService($this->db,$this->config,['email'=>new class implements Transport{public function send(array $payload):void{throw new \LogicException('Unscoped message must not be sent');}}]);
        $queue->enqueue($this->owner['id'],'email','client_communication',['recipient'=>'old@example.com','message'=>'Old unscoped message'],'legacy-1');self::assertSame(1,$queue->work());self::assertSame('cancelled',$this->db->one('SELECT * FROM notification_jobs')['status']);self::assertSame('LEGACY_SCOPE_UNAVAILABLE',$this->db->one('SELECT * FROM notification_jobs')['last_error']);
    }
}
