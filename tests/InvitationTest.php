<?php
declare(strict_types=1);
namespace Tests;
use App\Auth\AuthService;
use App\Core\{Database,HttpError,Migrator};
use App\Notifications\{QueueService,Transport};
use App\Portal\{InvitationService,PortalService};
use App\Workspace\{WorkspaceRepository,WorkspaceService};
use PHPUnit\Framework\TestCase;
final class InvitationTest extends TestCase
{
    private Database $db;private array $config;private array $owner;private array $client;private InvitationService $invites;private PortalService $portal;
    protected function setUp():void
    {
        $this->config=require dirname(__DIR__).'/config.example.php';$this->config['database']=['driver'=>'sqlite','sqlite_path'=>':memory:'];$this->config['app']['key']=str_repeat('a',64);$this->db=new Database($this->config['database']);(new Migrator($this->db,dirname(__DIR__).'/database/migrations'))->migrate();$this->owner=['id'=>(new AuthService($this->db,$this->config))->seed('invitation-owner-password'),'role'=>'owner'];$this->client=(new WorkspaceService(new WorkspaceRepository($this->db)))->save('clients',['title'=>'Invited company'],$this->owner);$this->invites=new InvitationService($this->db,$this->config);$this->portal=new PortalService($this->db,new QueueService($this->db,$this->config),$this->config);
    }
    private function input(array $extra=[]):array{return array_replace(['username'=>'invited','email'=>'invited@example.com','full_name'=>'Invited Person','delivery'=>'link'],$extra);}
    private function token(array $result):string{parse_str(parse_url($result['url'],PHP_URL_QUERY),$q);return $q['token'];}
    private function error(int $status,callable $fn):void{try{$fn();self::fail('Expected error');}catch(HttpError $e){self::assertSame($status,$e->status);}}
    public function testPendingAccountHashOnlyAndOneUseActivationWithoutImplicitGrant():void
    {
        $r=$this->invites->create($this->client['id'],$this->input(),$this->owner);$token=$this->token($r);$u=$this->db->one('SELECT * FROM users WHERE id=?',[$r['user_id']]);self::assertSame(0,$u['active']);self::assertSame('pending',$this->portal->accounts($this->client['id'],$this->owner)[0]['onboarding_status']);self::assertNotSame($token,$this->db->one('SELECT * FROM client_invitations')['token_hash']);self::assertStringNotContainsString($token,json_encode($this->invites->list($this->client['id'],$this->owner)));self::assertSame('invited',$this->invites->preview($token)['username']);
        $this->error(401,fn()=>(new AuthService($this->db,$this->config))->attempt('invited','unknown-password','192.0.2.1'));$this->error(409,fn()=>$this->portal->setAccountActive($r['user_id'],true,$this->owner));
        $this->invites->accept($token,'  secure-client-password  ','192.0.2.1');$u=$this->db->one('SELECT * FROM users WHERE id=?',[$r['user_id']]);self::assertSame(1,$u['active']);self::assertTrue(password_verify('  secure-client-password  ',$u['password_hash']));self::assertNotNull($this->db->one('SELECT * FROM client_invitations')['used_at']);self::assertSame('active',$this->portal->accounts($this->client['id'],$this->owner)[0]['onboarding_status']);self::assertCount(0,$this->db->all('SELECT * FROM project_permissions'));
        self::assertSame($r['user_id'],(new AuthService($this->db,$this->config))->attempt('invited@example.com','  secure-client-password  ','192.0.2.1')['id']);$this->error(422,fn()=>$this->invites->accept($token,'another-client-password','192.0.2.1'));$this->error(422,fn()=>$this->invites->preview($token));
    }
    public function testEmailEnqueueAndMockDeliveryContainNoPasswordAndAreTransactional():void
    {
        $this->config['smtp']['enabled']=true;$service=new InvitationService($this->db,$this->config);$r=$service->create($this->client['id'],$this->input(['delivery'=>'email']),$this->owner);self::assertArrayNotHasKey('url',$r);$job=$this->db->one('SELECT * FROM notification_jobs');self::assertSame('client_invitation',$job['type']);self::assertStringNotContainsString('token',$job['payload']);self::assertSame('pending',$job['status']);
        $transport=new class implements Transport{public array $sent=[];public function send(array $payload):void{$this->sent[]=$payload;}};$queue=new QueueService($this->db,$this->config,['email'=>$transport]);self::assertSame(1,$queue->work());self::assertCount(1,$transport->sent);self::assertStringContainsString('/accept-invitation?token=',$transport->sent[0]['message']);self::assertStringContainsString('Uživatelské jméno: invited',$transport->sent[0]['message']);self::assertStringNotContainsString('password_hash',json_encode($transport->sent));self::assertSame('invited@example.com',$transport->sent[0]['recipient']);self::assertSame(0,$queue->work());
        try{$this->db->transaction(function()use($service){$service->create($this->client['id'],$this->input(['username'=>'rolledback','email'=>'rollback@example.com','delivery'=>'email']),$this->owner);throw new \RuntimeException('rollback');});}catch(\RuntimeException){}self::assertNull($this->db->one('SELECT id FROM users WHERE username=?',['rolledback']));self::assertCount(1,$this->db->all('SELECT * FROM client_invitations'));self::assertCount(1,$this->db->all('SELECT * FROM notification_jobs'));
    }
    public function testDisabledEmailCannotCreatePartialAccount():void
    {
        $this->error(422,fn()=>$this->invites->create($this->client['id'],$this->input(['delivery'=>'email']),$this->owner));self::assertSame(1,(int)$this->db->run('SELECT COUNT(*) FROM users')->fetchColumn());self::assertCount(0,$this->db->all('SELECT * FROM client_invitations'));$this->error(422,fn()=>$this->invites->create($this->client['id'],$this->input(['email'=>'invalid']),$this->owner));
    }
    public function testExpiryRevocationRotationAndCooldown():void
    {
        $r=$this->invites->create($this->client['id'],$this->input(),$this->owner);$token=$this->token($r);$this->error(429,fn()=>$this->invites->control($r['id'],'resend',[],$this->owner));$this->db->run('UPDATE client_invitations SET created_at=?',['2000-01-01 00:00:00']);$next=$this->invites->control($r['id'],'resend',[],$this->owner);$this->error(422,fn()=>$this->invites->preview($token));self::assertSame('invited',$this->invites->preview($this->token($next))['username']);$this->invites->control($next['id'],'revoke',[],$this->owner);$this->invites->control($next['id'],'revoke',[],$this->owner);$this->error(422,fn()=>$this->invites->preview($this->token($next)));
        $other=$this->invites->create($this->client['id'],$this->input(['username'=>'expired','email'=>'expired@example.com']),$this->owner);$this->db->run('UPDATE client_invitations SET expires_at=? WHERE id=?',[Database::now(),$other['id']]);$this->error(422,fn()=>$this->invites->accept($this->token($other),'secure-client-password','192.0.2.1'));
    }
    public function testOwnerAndClientIsolationValidationAndRateLimit():void
    {
        $r=$this->invites->create($this->client['id'],$this->input(),$this->owner);$foreign=['id'=>999,'role'=>'owner'];$this->error(404,fn()=>$this->invites->list($this->client['id'],$foreign));$this->error(404,fn()=>$this->invites->control($r['id'],'revoke',[],$foreign));$this->error(403,fn()=>$this->invites->create($this->client['id'],$this->input(),['id'=>$r['user_id'],'role'=>'client']));$this->error(409,fn()=>$this->invites->create($this->client['id'],$this->input(),$this->owner));$this->error(422,fn()=>$this->invites->accept($this->token($r),'short','192.0.2.1'));
        for($n=0;$n<20;$n++)$this->error(422,fn()=>$this->invites->accept(str_repeat('b',64),'secure-client-password','192.0.2.2'));$this->error(429,fn()=>$this->invites->accept($this->token($r),'secure-client-password','192.0.2.2'));self::assertNull($this->db->one('SELECT * FROM client_invitations')['used_at']);
    }
    public function testRevocationCancelsReservedJobAndForcedRetryRemainsCancelled():void
    {
        $this->config['smtp']['enabled']=true;$service=new InvitationService($this->db,$this->config);$r=$service->create($this->client['id'],$this->input(['delivery'=>'email']),$this->owner);$queue=new QueueService($this->db,$this->config,['email'=>new class implements Transport{public function send(array $payload):void{throw new \LogicException('Must not send revoked invitation');}}]);$job=$queue->reserve();self::assertNotNull($job);$service->control($r['id'],'revoke',[],$this->owner);self::assertSame('cancelled',$this->db->one('SELECT * FROM notification_jobs')['status']);$this->db->run("UPDATE notification_jobs SET status='failed'");$queue->control($job['id'],$r['user_id'],'retry');self::assertSame(1,$queue->work());self::assertSame('cancelled',$this->db->one('SELECT * FROM notification_jobs')['status']);
    }
    public function testAccountDeactivationAndBusinessArchiveInvalidateLink():void
    {
        $r=$this->invites->create($this->client['id'],$this->input(),$this->owner);$this->portal->setAccountActive($r['user_id'],false,$this->owner);$this->error(422,fn()=>$this->invites->preview($this->token($r)));
        $other=$this->invites->create($this->client['id'],$this->input(['username'=>'archived','email'=>'archived@example.com']),$this->owner);$this->db->run("UPDATE clients SET status='archived' WHERE id=?",[$this->client['id']]);$this->error(422,fn()=>$this->invites->preview($this->token($other)));$this->invites->control($other['id'],'revoke',[],$this->owner);self::assertNotNull($this->db->one('SELECT revoked_at FROM client_invitations WHERE id=?',[$other['id']])['revoked_at']);
    }
    public function testActivationClearsOldSessionsAndResetTokensAndPreviewDoesNotConsume():void
    {
        $r=$this->invites->create($this->client['id'],$this->input(),$this->owner);$token=$this->token($r);$this->invites->preview($token);$this->invites->preview($token);self::assertNull($this->db->one('SELECT * FROM client_invitations')['used_at']);
        $this->db->run('INSERT INTO user_sessions(id,user_id,session_version,expires_at,created_at) VALUES(?,?,?,?,?)',['pending-session',$r['user_id'],1,'2030-01-01 00:00:00',Database::now()]);$this->db->run('INSERT INTO password_reset_tokens(user_id,token_hash,expires_at) VALUES(?,?,?)',[$r['user_id'],hash('sha256','old-reset'),'2030-01-01 00:00:00']);
        $this->invites->accept($token,'secure-new-client-password','192.0.2.3');self::assertCount(0,$this->db->all('SELECT * FROM user_sessions'));self::assertCount(0,$this->db->all('SELECT * FROM password_reset_tokens'));self::assertSame(2,$this->db->one('SELECT session_version FROM users WHERE id=?',[$r['user_id']])['session_version']);
    }
    public function testInvitationHistoryPagesBeyondOneHundredWithoutExposingTokens():void
    {
        $created=$this->invites->create($this->client['id'],$this->input(),$this->owner);$template=$this->db->one('SELECT * FROM client_invitations WHERE id=?',[$created['id']]);
        for($n=0;$n<104;$n++)$this->db->run('INSERT INTO client_invitations(owner_id,client_id,user_id,email,token_hash,delivery,expires_at,created_at) VALUES(?,?,?,?,?,?,?,?)',[$this->owner['id'],$this->client['id'],$created['user_id'],$template['email'],hash('sha256','fixture-history-'.$n),'link','2020-01-01 00:00:00',Database::now()]);
        $page=$this->invites->list($this->client['id'],$this->owner,['page'=>3]);self::assertSame(105,$page['meta']['total']);self::assertCount(5,$page['data']);self::assertSame((int)$created['id'],(int)end($page['data'])['id']);self::assertArrayNotHasKey('token_hash',$page['data'][0]);self::assertStringNotContainsString($this->token($created),json_encode($page));
    }

}
