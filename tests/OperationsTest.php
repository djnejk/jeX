<?php
declare(strict_types=1);
namespace Tests;
use App\Auth\AuthService;
use App\Core\{Database,HttpError,Migrator,OperationsService};
use App\Notifications\{QueueService,Transport};
use PHPUnit\Framework\TestCase;
final class OperationsTest extends TestCase
{
    private Database $db;private array $config;private array $owner;private OperationsService $ops;private string $now='2030-01-01 12:00:00';
    protected function setUp():void
    {
        $this->config=require dirname(__DIR__).'/config.example.php';$this->config['database']=['driver'=>'sqlite','sqlite_path'=>':memory:'];$this->config['app']['key']=str_repeat('e',64);$this->db=new Database($this->config['database']);(new Migrator($this->db,dirname(__DIR__).'/database/migrations'))->migrate();$this->owner=['id'=>(new AuthService($this->db,$this->config))->seed('operations-owner-password'),'role'=>'owner'];$this->ops=new OperationsService($this->db,$this->config);
    }
    private function enable(string $since='2030-01-01 11:00:00'):void{$this->db->run('INSERT INTO application_settings(user_id,setting_key,value) VALUES(?,?,?)',[$this->owner['id'],'operations',json_encode(['enabled'=>true,'enabled_at'=>$since,'version'=>1])]);}
    private function logs():void{foreach(OperationsService::COMMANDS as$c=>$grace)$this->db->run('INSERT INTO cron_execution_logs(command,started_at,finished_at,status) VALUES(?,?,?,?)',[$c,'2030-01-01 11:59:30','2030-01-01 11:59:31','success']);}
    public function testDisabledDefaultStartupGraceAndReadOnlyReport():void
    {
        self::assertFalse($this->ops->report($this->owner,$this->now)['preferences']['enabled']);self::assertSame(0,$this->ops->process($this->now));$this->enable('2030-01-01 12:00:00');self::assertSame(0,$this->ops->process($this->now));self::assertCount(0,$this->db->all('SELECT * FROM operational_alerts'));self::assertSame('waiting',$this->ops->report($this->owner,$this->now)['cron'][0]['state']);
        $this->ops->report($this->owner,'2030-01-02 12:00:00');self::assertCount(0,$this->db->all('SELECT * FROM inbox_items'));
    }
    public function testLateFailedAndStuckGenerateOneIncidentAndRecoverThenRecur():void
    {
        $this->enable();$this->logs();$this->db->run("UPDATE cron_execution_logs SET status='failed',finished_at=NULL WHERE command='queue:work'");self::assertSame(1,$this->ops->process($this->now));self::assertSame(0,$this->ops->process($this->now));self::assertCount(1,$this->db->all('SELECT * FROM inbox_items'));
        $this->db->run("UPDATE cron_execution_logs SET status='success',finished_at='2030-01-01 11:59:31' WHERE command='queue:work'");$this->ops->process($this->now);self::assertSame(0,$this->db->one('SELECT * FROM operational_alerts')['active']);self::assertNotNull($this->db->one('SELECT * FROM operational_alerts')['resolved_at']);
        $this->db->run("UPDATE cron_execution_logs SET status='running',started_at='2030-01-01 11:00:00',finished_at=NULL WHERE command='queue:work'");self::assertSame(1,$this->ops->process($this->now));self::assertSame(2,$this->db->one('SELECT * FROM operational_alerts')['generation']);self::assertCount(2,$this->db->all('SELECT * FROM inbox_items'));
    }
    public function testOldFailureBeforeEnablingDoesNotCreateImmediateFalseAlarm():void
    {
        $this->enable($this->now);$this->db->run('INSERT INTO cron_execution_logs(command,started_at,status) VALUES(?,?,?)',['queue:work','2000-01-01 00:00:00','running']);self::assertSame('waiting',$this->ops->report($this->owner,$this->now)['cron'][0]['state']);self::assertSame(0,$this->ops->process($this->now));
    }
    public function testQueueMetricsBacklogExpiredLeaseAndPayloadNeverLeak():void
    {
        $this->enable();$this->logs();$q=new QueueService($this->db,$this->config);$a=$q->enqueue($this->owner['id'],'email','test',['recipient'=>'secret@example.com','message'=>'PRIVATE PAYLOAD'],'ops-1');$b=$q->enqueue($this->owner['id'],'email','test',[],'ops-2');$c=$q->enqueue($this->owner['id'],'email','test',[],'ops-3');$this->db->run("UPDATE notification_jobs SET status='failed' WHERE id=?",[$a]);$this->db->run("UPDATE notification_jobs SET available_at='2030-01-01 11:00:00' WHERE id=?",[$b]);$this->db->run("UPDATE notification_jobs SET status='processing',locked_until='2030-01-01 11:00:00' WHERE id=?",[$c]);
        $r=$this->ops->report($this->owner,$this->now);self::assertSame(1,$r['queue']['counts']['failed']);self::assertSame(1,$r['queue']['expired_leases']);self::assertSame(3600,$r['queue']['oldest_due_seconds']);self::assertStringNotContainsString('secret@example.com',json_encode($r));self::assertStringNotContainsString('PRIVATE PAYLOAD',json_encode($r));self::assertSame(3,$this->ops->process($this->now));self::assertSame(0,$this->ops->process($this->now));
    }
    public function testDisableAndResolvedGenerationRejectStaleDelivery():void
    {
        $this->enable();$this->logs();$this->db->run("UPDATE cron_execution_logs SET status='failed' WHERE command='queue:work'");$this->ops->process($this->now);$a=$this->db->one('SELECT * FROM operational_alerts');self::assertTrue($this->ops->relevant('operations:'.$a['id'].':1',$this->owner['id']));$p=$this->ops->configure(['enabled'=>0,'version'=>1],$this->owner);self::assertFalse($p['enabled']);self::assertFalse($this->ops->relevant('operations:'.$a['id'].':1',$this->owner['id']));self::assertSame(0,$this->db->one('SELECT * FROM operational_alerts')['active']);
        try{$this->ops->configure(['enabled'=>1,'version'=>1],$this->owner);self::fail('Stale configuration');}catch(HttpError $e){self::assertSame(409,$e->status);}
        try{$this->ops->report(['id'=>$this->owner['id'],'role'=>'client']);self::fail('Client access');}catch(HttpError $e){self::assertSame(403,$e->status);}
    }
    public function testWorkerCancelsSystemAlertAfterMonitoringIsDisabled():void
    {
        $this->config['smtp']['enabled']=true;(new \App\Notifications\NotificationPreferences($this->db))->save(['event_type'=>'system_alert','inbox'=>1,'email'=>1,'push'=>0,'version'=>0],$this->owner);$ops=new OperationsService($this->db,$this->config);$this->enable();$this->logs();$this->db->run("UPDATE cron_execution_logs SET status='failed' WHERE command='queue:work'");self::assertSame(1,$ops->process($this->now));self::assertCount(1,$this->db->all('SELECT * FROM notification_jobs'));$ops->configure(['enabled'=>0,'version'=>1],$this->owner);
        $queue=new QueueService($this->db,$this->config,['email'=>new class implements Transport{public function send(array $payload):void{throw new \LogicException('Disabled monitor must not send');}}]);self::assertSame(1,$queue->work());self::assertSame('cancelled',$this->db->one('SELECT * FROM notification_jobs')['status']);
    }
}
