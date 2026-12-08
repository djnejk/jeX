<?php
declare(strict_types=1);
namespace Tests;
use App\Core\{Database,HttpError,Migrator};
use App\Auth\{AuthService,PasswordResetService};
use App\Notifications\{QueueService,Transport,DeliveryError};
use PHPUnit\Framework\TestCase;

final class QueueTest extends TestCase
{
    private Database $db;private array $config;private int $owner;
    protected function setUp():void
    {
        $this->config=require dirname(__DIR__).'/config.example.php';$this->config['app']['key']=str_repeat('a',64);
        $this->config['database']=['driver'=>'sqlite','sqlite_path'=>':memory:'];$this->db=new Database($this->config['database']);
        (new Migrator($this->db,dirname(__DIR__).'/database/migrations'))->migrate();
        $this->owner=(new AuthService($this->db,$this->config))->seed('long-test-password');
    }
    public function testEncryptionDedupeAndDelivery():void
    {
        $transport=new class implements Transport {public array $sent=[];public function send(array $payload):void{$this->sent[]=$payload;}};
        $queue=new QueueService($this->db,$this->config,['email'=>$transport]);
        $id=$queue->enqueue($this->owner,'email','test',['recipient'=>'private@example.com','message'=>'private token'],'same');
        self::assertSame($id,$queue->enqueue($this->owner,'email','test',['message'=>'duplicate'],'same'));
        $raw=$this->db->run('SELECT payload FROM notification_jobs')->fetchColumn();self::assertStringNotContainsString('private token',$raw);
        self::assertStringNotContainsString('recipient',json_encode($queue->list($this->owner)));
        self::assertSame(1,$queue->work());self::assertCount(1,$transport->sent);
        self::assertSame('sent',$this->db->run('SELECT status FROM notification_jobs')->fetchColumn());
        self::assertSame(0,$queue->work());self::assertCount(1,$this->db->all('SELECT * FROM notification_delivery_attempts'));
    }
    public function testRetryBackoffAndPermanentFailure():void
    {
        $transport=new class implements Transport {public bool $permanent=false;public function send(array $payload):void{throw new DeliveryError('MOCK_FAILURE',!$this->permanent);}};
        $queue=new QueueService($this->db,$this->config,['push'=>$transport]);
        $id=$queue->enqueue($this->owner,'push','test',['message'=>'x'],'retry-test');$queue->work();
        $job=$this->db->one('SELECT * FROM notification_jobs WHERE id=?',[$id]);self::assertSame('retry',$job['status']);self::assertGreaterThan(Database::now(),$job['available_at']);self::assertSame(1,(int)$job['attempts']);
        self::assertSame(0,$queue->work());
        $this->db->run('UPDATE notification_jobs SET available_at=? WHERE id=?',['2000-01-01 00:00:00',$id]);$transport->permanent=true;$queue->work();
        self::assertSame('failed',$this->db->run('SELECT status FROM notification_jobs')->fetchColumn());
        $queue->control($id,$this->owner,'retry');self::assertSame('pending',$this->db->run('SELECT status FROM notification_jobs')->fetchColumn());
        $queue->control($id,$this->owner,'cancel');self::assertSame('cancelled',$this->db->run('SELECT status FROM notification_jobs')->fetchColumn());
    }
    public function testExpiredLeaseRecoveryAndExclusiveReservation():void
    {
        $queue=new QueueService($this->db,$this->config);$id=$queue->enqueue($this->owner,'push','test',[],'lease');
        $job=$queue->reserve();self::assertNotNull($job);self::assertNull((new QueueService($this->db,$this->config))->reserve());
        $this->db->run('UPDATE notification_jobs SET locked_until=? WHERE id=?',['2000-01-01 00:00:00',$id]);
        self::assertSame(1,$queue->recover());$next=$queue->reserve();self::assertNotSame($job['lease_token'],$next['lease_token']);self::assertSame(2,$next['attempts']);
    }
    public function testOutboxRollsBackWithDomainTransaction():void
    {
        $queue=new QueueService($this->db,$this->config);
        try{$this->db->transaction(function()use($queue){$queue->enqueue($this->owner,'email','test',[],'rollback');throw new \RuntimeException('rollback');});}catch(\RuntimeException){}
        self::assertSame(0,(int)$this->db->run('SELECT COUNT(*) FROM notification_jobs')->fetchColumn());
    }
    public function testResetTokenIsEncryptedExpiringAndSingleUse():void
    {
        $transport=new class implements Transport {public array $sent=[];public function send(array $payload):void{$this->sent[]=$payload;}};
        $queue=new QueueService($this->db,$this->config,['email'=>$transport]);$service=new PasswordResetService($this->db,$queue,$this->config);
        $service->request('nobody@example.com','127.0.0.1');self::assertSame(0,(int)$this->db->run('SELECT COUNT(*) FROM notification_jobs')->fetchColumn());
        $service->request('owner@example.com','127.0.0.1');$queue->work();
        preg_match('/token=([a-f0-9]{64})/',$transport->sent[0]['message'],$match);$token=$match[1];
        self::assertNotSame($token,$this->db->run('SELECT token_hash FROM password_reset_tokens')->fetchColumn());
        $service->reset($token,'new-reset-password-safe');
        self::assertTrue(password_verify('new-reset-password-safe',$this->db->run('SELECT password_hash FROM users')->fetchColumn()));
        try{$service->reset($token,'another-long-password');self::fail('Token reused');}catch(HttpError $e){self::assertSame(422,$e->status);}
    }
    public function testExpiredMessagesNeverReachTransport():void
    {
        $transport=new class implements Transport {public int $sent=0;public function send(array $payload):void{$this->sent++;}};
        $queue=new QueueService($this->db,$this->config,['email'=>$transport]);$queue->enqueue($this->owner,'email','reset',['expires_at'=>'2000-01-01 00:00:00'],'expired');$queue->work();
        self::assertSame(0,$transport->sent);self::assertSame('failed',$this->db->run('SELECT status FROM notification_jobs')->fetchColumn());self::assertSame('MESSAGE_EXPIRED',$this->db->run('SELECT last_error FROM notification_jobs')->fetchColumn());
    }
}
