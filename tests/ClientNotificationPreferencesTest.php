<?php
declare(strict_types=1);
namespace Tests;
use App\Auth\AuthService;
use App\Core\{Database,HttpError,Migrator};
use App\Notifications\{ClientNotificationPreferences,QueueService,Transport};
use App\Portal\PortalService;
use App\Workspace\{WorkspaceRepository,WorkspaceService};
use PHPUnit\Framework\TestCase;
final class ClientNotificationPreferencesTest extends TestCase
{
    private Database $db;private array $config;private array $owner;private array $a;private array $b;private array $project;private PortalService $portal;private ClientNotificationPreferences $prefs;
    protected function setUp():void
    {
        $this->config=require dirname(__DIR__).'/config.example.php';$this->config['database']=['driver'=>'sqlite','sqlite_path'=>':memory:'];$this->config['app']['key']=str_repeat('c',64);$this->config['smtp']['enabled']=true;
        $this->db=new Database($this->config['database']);(new Migrator($this->db,dirname(__DIR__).'/database/migrations'))->migrate();$this->owner=['id'=>(new AuthService($this->db,$this->config))->seed('client-prefs-owner-password'),'role'=>'owner'];
        $work=new WorkspaceService(new WorkspaceRepository($this->db));$client=$work->save('clients',['title'=>'Client'],$this->owner);$this->portal=new PortalService($this->db,new QueueService($this->db,$this->config),$this->config);
        $this->a=$this->portal->createAccount($client['id'],['username'=>'prefa','email'=>'prefa@example.com','full_name'=>'Client A','password'=>'client-pref-password'],$this->owner)+['role'=>'client'];
        $this->b=$this->portal->createAccount($client['id'],['username'=>'prefb','email'=>'prefb@example.com','full_name'=>'Client B','password'=>'client-pref-password'],$this->owner)+['role'=>'client'];
        $this->project=$work->save('projects',['title'=>'Order','type'=>'order','client_id'=>$client['id']],$this->owner);
        foreach([$this->a,$this->b]as$u)$this->portal->grant($this->project['id'],['user_id'=>$u['id'],'can_comment'=>1,'request_task'=>1],$this->owner);
        $this->prefs=new ClientNotificationPreferences($this->db);
    }
    private function save(array $i=[],?array $user=null):array{return $this->prefs->save(array_merge(['event_type'=>'client_comment','inbox'=>1,'email'=>0,'version'=>0],$i),$user??$this->a);}
    private function error(int $status,callable $fn):void{try{$fn();self::fail('Expected error');}catch(HttpError $e){self::assertSame($status,$e->status);}}
    public function testDefaultsValidationVersionsAndAccountIsolation():void
    {
        self::assertCount(2,$this->prefs->list($this->a));self::assertTrue($this->prefs->channels($this->a['id'],'client_comment')['email']);self::assertFalse($this->prefs->channels($this->a['id'],'client_comment')['push']);
        $this->error(403,fn()=>$this->prefs->list($this->owner));$this->error(422,fn()=>$this->save(['event_type'=>'task_overdue']));$this->error(422,fn()=>$this->save(['push'=>1]));$this->error(422,fn()=>$this->save(['email'=>'false']));
        self::assertSame(1,$this->save(['user_id'=>$this->b['id']])['version']);self::assertTrue($this->prefs->channels($this->b['id'],'client_comment')['email']);$this->error(409,fn()=>$this->save());
        self::assertFalse($this->prefs->channels($this->a['id'],'client_request')['push']);self::assertTrue($this->prefs->channels($this->a['id'],'client_request')['email']);
    }
    public function testMutedReceiptsDoNotReplayAndRequestPreferenceIsIndependent():void
    {
        $this->save(['inbox'=>0]);$this->portal->comment($this->project['id'],['body'=>'Public reply','visibility'=>'client'],$this->owner);
        self::assertCount(0,$this->db->all('SELECT * FROM inbox_items WHERE user_id=?',[$this->a['id']]));self::assertCount(1,$this->db->all('SELECT * FROM notification_events WHERE user_id=?',[$this->a['id']]));self::assertCount(0,$this->db->all('SELECT * FROM notification_jobs WHERE user_id=?',[$this->a['id']]));
        self::assertCount(1,$this->db->all('SELECT * FROM notification_jobs WHERE user_id=?',[$this->b['id']]));
        $this->save(['version'=>1,'inbox'=>1,'email'=>1]);self::assertCount(0,$this->db->all('SELECT * FROM notification_jobs WHERE user_id=?',[$this->a['id']]));
        $request=$this->portal->request($this->project['id'],['title'=>'Request'],$this->a);$this->portal->review($request['id'],['action'=>'approve','response'=>'Approved'],$this->owner);
        self::assertCount(1,$this->db->all("SELECT * FROM notification_events WHERE user_id=? AND event_type='client_request'",[$this->a['id']]));
    }
    public function testPreferenceChangeAndDeactivationCancelQueuedMail():void
    {
        $this->portal->comment($this->project['id'],['body'=>'Queued reply','visibility'=>'client'],$this->owner);$this->save();
        $this->portal->setAccountActive($this->b['id'],false,$this->owner);
        $transport=new class implements Transport{public array $sent=[];public function send(array $payload):void{$this->sent[]=$payload;}};(new QueueService($this->db,$this->config,['email'=>$transport]))->work();self::assertCount(0,$transport->sent);self::assertCount(2,$this->db->all("SELECT * FROM notification_jobs WHERE status='cancelled'"));
        $this->error(403,fn()=>$this->prefs->list($this->b));self::assertFalse($this->prefs->channels($this->b['id'],'client_comment')['email']);self::assertCount(1,$this->db->all('SELECT * FROM inbox_items WHERE user_id=?',[$this->a['id']]));
    }
}
