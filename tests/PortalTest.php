<?php
declare(strict_types=1);
namespace Tests;

use App\Auth\AuthService;
use App\Core\{Database,HttpError,Migrator};
use App\Notifications\QueueService;
use App\Portal\PortalService;
use App\Workspace\{WorkspaceRepository,WorkspaceService};
use PHPUnit\Framework\TestCase;

final class PortalTest extends TestCase
{
    private Database $db; private array $config; private array $owner; private array $a; private array $b; private array $order; private array $otherOrder; private WorkspaceService $work; private PortalService $portal;
    protected function setUp(): void
    {
        $this->config=require dirname(__DIR__).'/config.example.php';$this->config['database']=['driver'=>'sqlite','sqlite_path'=>':memory:'];$this->config['app']['key']=str_repeat('b',64);
        $this->db=new Database($this->config['database']);(new Migrator($this->db,dirname(__DIR__).'/database/migrations'))->migrate();
        $this->owner=['id'=>(new AuthService($this->db,$this->config))->seed('long-owner-password'),'role'=>'owner'];
        $this->work=new WorkspaceService(new WorkspaceRepository($this->db));$this->portal=new PortalService($this->db,new QueueService($this->db,$this->config),$this->config);
        $ca=$this->work->save('clients',['title'=>'A'],$this->owner);$cb=$this->work->save('clients',['title'=>'B'],$this->owner);
        $this->a=$this->portal->createAccount((int)$ca['id'],['username'=>'clienta','email'=>'a@example.com','full_name'=>'Client A','password'=>'client-a-password'],$this->owner)+['role'=>'client'];
        $this->b=$this->portal->createAccount((int)$cb['id'],['username'=>'clientb','email'=>'b@example.com','full_name'=>'Client B','password'=>'client-b-password'],$this->owner)+['role'=>'client'];
        $this->order=$this->work->save('projects',['title'=>'Order A','description'=>'SECRET PROJECT','client_description'=>'Public brief','type'=>'order','client_id'=>$ca['id']],$this->owner);
        $this->otherOrder=$this->work->save('projects',['title'=>'Order B','type'=>'order','client_id'=>$cb['id']],$this->owner);
        $this->portal->grant((int)$this->order['id'],['user_id'=>$this->a['id'],'view_tasks'=>1,'can_comment'=>1,'request_task'=>1],$this->owner);
    }
    private function error(int $status,callable $fn):void
    {
        try{$fn();self::fail('Expected '.$status);}catch(HttpError $e){self::assertSame($status,$e->status);}
    }
    public function testExplicitGrantsAndClientIsolation():void
    {
        self::assertCount(1,$this->portal->listProjects($this->a));self::assertSame([],$this->portal->listProjects($this->b));
        $this->error(404,fn()=>$this->portal->project((int)$this->order['id'],$this->b));
        $this->error(404,fn()=>$this->portal->grant((int)$this->order['id'],['user_id'=>$this->b['id']],$this->owner));
        $this->error(403,fn()=>$this->portal->accounts((int)$this->order['client_id'],$this->a));
        $this->portal->grant((int)$this->order['id'],['user_id'=>$this->a['id'],'enabled'=>0],$this->owner);
        $this->error(404,fn()=>$this->portal->project((int)$this->order['id'],$this->a));
    }
    public function testProjectionNeverLeaksInternalTextsOrHiddenTaskProgress():void
    {
        $visible=$this->work->save('tasks',['title'=>'Visible','description'=>'SECRET TASK','client_description'=>'Client task text','project_id'=>$this->order['id'],'client_visible'=>1],$this->owner);
        $this->work->save('tasks',['title'=>'SECRET HIDDEN','project_id'=>$this->order['id'],'status'=>'done'],$this->owner);
        $this->work->save('notes',['title'=>'Internal','description'=>'SECRET NOTE','project_id'=>$this->order['id']],$this->owner);
        $this->work->save('notes',['title'=>'Public note','description'=>'Shared facts','project_id'=>$this->order['id'],'client_visible'=>1],$this->owner);
        $this->portal->comment((int)$this->order['id'],['body'=>'SECRET COMMENT'],$this->owner);
        $dto=$this->portal->project((int)$this->order['id'],$this->a);$json=json_encode($dto);
        self::assertStringNotContainsString('SECRET',$json);self::assertSame('Public brief',$dto['description']);self::assertCount(1,$dto['tasks']);self::assertCount(1,$dto['notes']);self::assertSame(1,$dto['progress']['total']);
        self::assertArrayNotHasKey('owner_id',$dto);self::assertSame('Client task text',$dto['tasks'][0]['description']);
        $this->portal->grant((int)$this->order['id'],['user_id'=>$this->a['id'],'view_tasks'=>0],$this->owner);
        self::assertSame([],$this->portal->project((int)$this->order['id'],$this->a)['tasks']);
    }
    public function testCommentsAreTransactionalAndTaskScopesAreChecked():void
    {
        $hidden=$this->work->save('tasks',['title'=>'Hidden','project_id'=>$this->order['id']],$this->owner);
        $this->error(404,fn()=>$this->portal->comment((int)$this->order['id'],['body'=>'Guess','task_id'=>$hidden['id']],$this->a));
        self::assertSame(0,(int)$this->db->run('SELECT COUNT(*) FROM comments')->fetchColumn());
        $comment=$this->portal->comment((int)$this->order['id'],['body'=>'Client question','visibility'=>'internal'],$this->a);
        self::assertSame('client',$this->db->run('SELECT visibility FROM comments')->fetchColumn());
        self::assertSame(1,(int)$this->db->run('SELECT COUNT(*) FROM inbox_items WHERE user_id=?',[$this->owner['id']])->fetchColumn());
        $this->error(404,fn()=>$this->portal->comment((int)$this->order['id'],['body'=>'Wrong client','version'=>1],$this->b,$comment['id']));
        $this->portal->comment((int)$this->order['id'],['body'=>'Edited','version'=>1],$this->a,$comment['id']);
        $this->error(409,fn()=>$this->portal->comment((int)$this->order['id'],['body'=>'Stale','version'=>1],$this->a,$comment['id']));
        // Even explicitly client-visible comments on a hidden task must not be notified to clients.
        $this->portal->comment((int)$this->order['id'],['body'=>'SECRET HIDDEN REPLY','task_id'=>$hidden['id'],'visibility'=>'client'],$this->owner);
        self::assertSame(0,(int)$this->db->run('SELECT COUNT(*) FROM inbox_items WHERE user_id=?',[$this->a['id']])->fetchColumn());
        self::assertStringNotContainsString('SECRET',json_encode($this->portal->comments((int)$this->order['id'],$this->a)));
    }
    public function testRequestDoesNotCreateTaskUntilReviewedAndInvalidConversionRollsBack():void
    {
        $r=$this->portal->request((int)$this->order['id'],['title'=>'New feature','body'=>'Please add it'],$this->a);
        self::assertSame(0,(int)$this->db->run('SELECT COUNT(*) FROM tasks')->fetchColumn());
        $this->error(422,fn()=>$this->portal->review($r['id'],['action'=>'convert','due_date'=>'2026-02-30'],$this->owner));
        self::assertSame('pending',$this->db->run('SELECT status FROM client_requests')->fetchColumn());
        self::assertSame(0,(int)$this->db->run('SELECT COUNT(*) FROM tasks')->fetchColumn());
        $converted=$this->portal->review($r['id'],['action'=>'convert','due_date'=>'2027-01-10'],$this->owner);
        self::assertSame('converted',$converted['status']);self::assertSame((int)$this->order['id'],(int)$converted['task']['project_id']);self::assertSame(0,(int)$converted['task']['client_visible']);
        $this->error(409,fn()=>$this->portal->review($r['id'],['action'=>'convert'],$this->owner));
        self::assertSame(1,(int)$this->db->run('SELECT COUNT(*) FROM tasks')->fetchColumn());
    }
    public function testCommentEditingMetadataOwnershipAndRevokedCapability():void
    {
        $second=$this->portal->createAccount($this->order['client_id'],['username'=>'same-client','email'=>'same-client@example.com','full_name'=>'Same business, different user','password'=>'same-client-long-password'],$this->owner)+['role'=>'client'];$this->portal->grant($this->order['id'],['user_id'=>$second['id'],'can_comment'=>1,'view_tasks'=>1],$this->owner);
        $c=$this->portal->comment($this->order['id'],['body'=>'Original own comment'],$this->a);$this->portal->comment($this->order['id'],['body'=>'Owner reply','visibility'=>'client'],$this->owner);
        $mine=$this->portal->comments($this->order['id'],$this->a);self::assertFalse($mine[0]['can_edit']);self::assertTrue($mine[1]['can_edit']);self::assertFalse($this->portal->comments($this->order['id'],$second)[1]['can_edit']);$this->error(404,fn()=>$this->portal->comment($this->order['id'],['body'=>'Cross-account edit','version'=>1],$second,$c['id']));
        $inbox=(int)$this->db->run('SELECT COUNT(*) FROM inbox_items')->fetchColumn();$this->portal->comment($this->order['id'],['body'=>'Edited own comment','version'=>1],$this->a,$c['id']);self::assertSame($inbox,(int)$this->db->run('SELECT COUNT(*) FROM inbox_items')->fetchColumn());self::assertSame(2,$this->db->one('SELECT version FROM comments WHERE id=?',[$c['id']])['version']);
        $this->portal->grant($this->order['id'],['user_id'=>$this->a['id'],'view_tasks'=>1,'can_comment'=>0],$this->owner);self::assertFalse($this->portal->comments($this->order['id'],$this->a)[1]['can_edit']);$this->error(404,fn()=>$this->portal->comment($this->order['id'],['body'=>'Cannot edit after revoke','version'=>2],$this->a,$c['id']));
    }
    public function testShareTokenIsHashedScopedRevocableAndRotatable():void
    {
        $this->work->save('tasks',['title'=>'SECRET task','project_id'=>$this->order['id']],$this->owner);
        $share=$this->portal->createShare((int)$this->order['id'],[],$this->owner);parse_str(parse_url($share['url'],PHP_URL_QUERY),$args);$raw=$args['token'];
        self::assertNotSame($raw,$this->db->run('SELECT token_hash FROM sharing_tokens')->fetchColumn());
        self::assertStringNotContainsString('SECRET',json_encode($this->portal->shared($raw)));self::assertArrayNotHasKey('comments',$this->portal->shared($raw));
        $rotated=$this->portal->controlShare($share['id'],'rotate',$this->owner);$this->error(404,fn()=>$this->portal->shared($raw));
        parse_str(parse_url($rotated['url'],PHP_URL_QUERY),$next);self::assertSame('Order A',$this->portal->shared($next['token'])['title']);
        $this->portal->controlShare($rotated['id'],'revoke',$this->owner);$this->error(404,fn()=>$this->portal->shared($next['token']));
        $another=$this->portal->createShare((int)$this->order['id'],[],$this->owner);parse_str(parse_url($another['url'],PHP_URL_QUERY),$expired);
        $this->db->run('UPDATE sharing_tokens SET expires_at=? WHERE id=?',['2000-01-01 00:00:00',$another['id']]);$this->error(404,fn()=>$this->portal->shared($expired['token']));
    }
    public function testDeactivationRevokesSessionsAndPreventsDataAccess():void
    {
        $this->db->run('INSERT INTO user_sessions(id,user_id,session_version,expires_at,created_at) VALUES(?,?,?,?,?)',['testsession',$this->a['id'],1,'2030-01-01 00:00:00',Database::now()]);
        $this->portal->setAccountActive($this->a['id'],false,$this->owner);
        self::assertSame(0,(int)$this->db->run('SELECT COUNT(*) FROM user_sessions')->fetchColumn());
        $this->error(404,fn()=>$this->portal->project((int)$this->order['id'],$this->a));
        self::assertSame([],$this->portal->listProjects($this->a));
    }
    public function testQueuedClientCommentRechecksGrantAndTaskVisibilityBeforeDelivery():void
    {
        $this->config['smtp']['enabled']=true;$queue=new QueueService($this->db,$this->config);$portal=new PortalService($this->db,$queue,$this->config);
        $task=$this->work->save('tasks',['title'=>'Public task','project_id'=>$this->order['id'],'client_visible'=>1],$this->owner);
        $portal->comment($this->order['id'],['body'=>'Public message','task_id'=>$task['id'],'visibility'=>'client'],$this->owner);
        $events=new \App\Notifications\EventNotifications($this->db,$this->config);
        $payload=['event_type'=>'client_comment','event_key'=>'comment:1','title'=>'Comment','message'=>'Public message','target_path'=>'/portal/projects/'.$this->order['id']];
        self::assertNotNull($events->delivery($payload,$this->a['id'],'email'));
        $this->work->save('tasks',['version'=>$task['version'],'client_visible'=>0],$this->owner,$task['id']);self::assertNull($events->delivery($payload,$this->a['id'],'email'));
        $portal->comment($this->order['id'],['body'=>'Project message','visibility'=>'client'],$this->owner);
        $portal->grant($this->order['id'],['user_id'=>$this->a['id'],'enabled'=>0],$this->owner);
        $transport=new class implements \App\Notifications\Transport{public array $sent=[];public function send(array $payload):void{$this->sent[]=$payload;}};
        self::assertSame(2,(new QueueService($this->db,$this->config,['email'=>$transport]))->work());self::assertCount(0,$transport->sent);self::assertSame(2,(int)$this->db->run("SELECT COUNT(*) FROM notification_jobs WHERE status='cancelled'")->fetchColumn());
    }
    public function testInnerTransactionCanRollbackWithoutDestroyingOuterTransaction():void
    {
        $this->db->transaction(function():void {
            try{$this->db->transaction(function():void{$this->db->run('UPDATE users SET full_name=? WHERE id=?',['Wrong',$this->owner['id']]);throw new \RuntimeException('rollback inner');});}catch(\RuntimeException){}
            self::assertSame('Správce aplikace',$this->db->run('SELECT full_name FROM users WHERE id=?',[$this->owner['id']])->fetchColumn());
            $this->db->run('UPDATE users SET full_name=? WHERE id=?',['Outer succeeded',$this->owner['id']]);
        });
        self::assertSame('Outer succeeded',$this->db->run('SELECT full_name FROM users WHERE id=?',[$this->owner['id']])->fetchColumn());
    }
}
