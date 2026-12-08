<?php
declare(strict_types=1);
namespace Tests;

use App\Auth\AuthService;
use App\Core\{Database,HttpError,Migrator,Router,Validator};
use App\Workspace\{WorkspaceRepository,WorkspaceService};
use PHPUnit\Framework\TestCase;

final class WorkspaceTest extends TestCase
{
    private Database $db;
    private AuthService $auth;
    private WorkspaceService $service;
    private WorkspaceRepository $repo;
    private array $user;
    private array $config;
    protected function setUp(): void
    {
        $this->config=require dirname(__DIR__).'/config.example.php';
        $this->config['database']=['driver'=>'sqlite','sqlite_path'=>':memory:'];
        $this->config['app']['key']=bin2hex(random_bytes(32));
        $this->db=new Database($this->config['database']);
        (new Migrator($this->db,dirname(__DIR__).'/database/migrations'))->migrate();
        $this->auth=new AuthService($this->db,$this->config);
        $id=$this->auth->seed('development-password');
        $this->user=['id'=>$id,'role'=>'owner'];
        $this->repo=new WorkspaceRepository($this->db);$this->service=new WorkspaceService($this->repo);
    }
    private function error(int $status,callable $fn): void
    {
        try{$fn();self::fail('Expected HTTP error '.$status);}catch(HttpError $e){self::assertSame($status,$e->status);}
    }
    public function testMigrationsAreRepeatableAndSeedPreservesPassword(): void
    {
        self::assertSame([],(new Migrator($this->db,dirname(__DIR__).'/database/migrations'))->migrate());
        $before=$this->db->one('SELECT * FROM users WHERE id=?',[$this->user['id']]);
        $this->auth->seed('different-password');
        self::assertSame($before,$this->db->one('SELECT * FROM users WHERE id=?',[$this->user['id']]));
        self::assertNotSame('development-password',$before['password_hash']);
        self::assertTrue(password_verify('development-password',$before['password_hash']));
    }
    public function testAuthenticationAndBruteForceLimit(): void
    {
        self::assertSame('admin',$this->auth->attempt('owner@example.com','development-password','127.0.0.1')['username']);
        for($i=0;$i<9;$i++)$this->error(401,fn()=>$this->auth->attempt('admin','wrong','127.0.0.1'));
        $this->error(429,fn()=>$this->auth->attempt('admin','development-password','127.0.0.1'));
    }
    public function testPasswordChangeRevokesAllSessions(): void
    {
        $this->db->run('INSERT INTO user_sessions (id,user_id,session_version,expires_at,created_at) VALUES (?,?,?,?,?)',['hash',$this->user['id'],1,'2030-01-01 00:00:00',Database::now()]);
        $this->auth->changePassword($this->user['id'],'development-password','A-much-better-password');
        self::assertSame(0,(int)$this->db->run('SELECT COUNT(*) FROM user_sessions')->fetchColumn());
        self::assertSame(2,(int)$this->db->run('SELECT session_version FROM users')->fetchColumn());
        self::assertTrue(password_verify('A-much-better-password',$this->db->run('SELECT password_hash FROM users')->fetchColumn()));
    }
    public function testProductionRefusesWeakDevelopmentSeed(): void
    {
        $this->db->run('DELETE FROM note_categories');$this->db->run('DELETE FROM users');
        $this->config['app']['production']=true;
        $this->expectException(\RuntimeException::class);
        (new AuthService($this->db,$this->config))->seed('test');
    }
    public function testCrudAndOptimisticConcurrency(): void
    {
        $task=$this->service->save('tasks',['title'=>'First task','due_date'=>'2026-12-10'],$this->user);
        $updated=$this->service->save('tasks',['status'=>'done','version'=>1],$this->user,(int)$task['id']);
        self::assertNotNull($updated['completed_at']);self::assertSame(2,(int)$updated['version']);
        $this->error(409,fn()=>$this->service->save('tasks',['title'=>'Stale','version'=>1],$this->user,(int)$task['id']));
        self::assertSame('First task',$this->repo->find('tasks',(int)$task['id'],$this->user['id'])['title']);
        self::assertCount(2,$this->db->all('SELECT * FROM activity_logs'));
    }
    public function testIdorAndClientBackofficeIsolation(): void
    {
        $task=$this->service->save('tasks',['title'=>'Private'],$this->user);
        $this->error(404,fn()=>$this->service->detail('tasks',(int)$task['id'],['id'=>999,'role'=>'owner']));
        $this->error(403,fn()=>$this->service->detail('tasks',(int)$task['id'],['id'=>$this->user['id'],'role'=>'client']));
        $this->error(403,fn()=>$this->service->save('notes',['description'=>'x'],['id'=>$this->user['id'],'role'=>'client']));
        $this->error(404,fn()=>$this->service->save('tasks',['title'=>'x','project_id'=>999],$this->user));
    }
    public function testCrossOwnerReferenceIsRejected(): void
    {
        $project=$this->service->save('projects',['title'=>'Private project'],$this->user);
        $this->db->run('INSERT INTO users (username,email,full_name,password_hash,role,created_at) VALUES (?,?,?,?,?,?)',['other','other@example.com','Other',password_hash('private-password',PASSWORD_DEFAULT),'owner',Database::now()]);
        $other=(int)$this->db->pdo->lastInsertId();
        $this->error(404,fn()=>$this->service->save('tasks',['title'=>'x','project_id'=>$project['id']],['id'=>$other,'role'=>'owner']));
    }
    public function testNoteConversionIsAtomicAndDuplicateSafe(): void
    {
        $note=$this->service->save('notes',['description'=>'A quick thought','quick'=>true],$this->user);
        self::assertNotNull($note['category_id']);
        $this->error(422,fn()=>$this->service->convert('notes',(int)$note['id'],['due_date'=>'2026-02-30'],$this->user));
        self::assertNull($this->repo->find('notes',(int)$note['id'],$this->user['id'])['converted_task_id']);
        self::assertSame(0,(int)$this->db->run('SELECT COUNT(*) FROM tasks')->fetchColumn());
        $task=$this->service->convert('notes',(int)$note['id'],['title'=>'Edited title'],$this->user);
        self::assertSame('Edited title',$task['title']);
        self::assertSame((int)$task['id'],(int)$this->repo->find('notes',(int)$note['id'],$this->user['id'])['converted_task_id']);
        $this->error(409,fn()=>$this->service->convert('notes',(int)$note['id'],[],$this->user));
        self::assertSame(1,(int)$this->db->run('SELECT COUNT(*) FROM tasks')->fetchColumn());
    }
    public function testBacklogConversionRetainsProjectAndDoesNotDuplicate(): void
    {
        $project=$this->service->save('projects',['title'=>'LED'],$this->user);
        $items=$this->service->backlog((int)$project['id'],['title'=>'Add WiFi'],$this->user);
        $item=$items[0];$task=$this->service->convert('project_backlog_items',(int)$item['id'],['priority'=>3],$this->user);
        self::assertSame((int)$project['id'],(int)$task['project_id']);
        self::assertSame('converted',$this->db->run('SELECT status FROM project_backlog_items')->fetchColumn());
        $this->error(409,fn()=>$this->service->convert('project_backlog_items',(int)$item['id'],[],$this->user));
    }
    public function testChecklistBelongsToCorrectTask(): void
    {
        $task=$this->service->save('tasks',['title'=>'A'],$this->user);
        $other=$this->service->save('tasks',['title'=>'B'],$this->user);
        $items=$this->service->checklist((int)$task['id'],['title'=>'Step'],$this->user);
        $item=$items[0];
        $this->error(404,fn()=>$this->service->checklist((int)$other['id'],['completed'=>1],$this->user,(int)$item['id']));
        $items=$this->service->checklist((int)$task['id'],['completed'=>1,'position'=>5],$this->user,(int)$item['id']);
        self::assertSame(1,(int)$items[0]['completed']);self::assertSame(5,(int)$items[0]['position']);
        self::assertSame([],$this->service->checklist((int)$task['id'],[],$this->user,(int)$item['id'],true));
    }
    public function testSchoolHierarchyAndCurrentPeriod(): void
    {
        $a=$this->service->save('study_periods',['title'=>'Winter','is_current'=>1],$this->user);
        $b=$this->service->save('study_periods',['title'=>'Summer','is_current'=>1],$this->user);
        self::assertSame(0,(int)$this->repo->find('study_periods',(int)$a['id'],$this->user['id'])['is_current']);
        self::assertSame(1,(int)$b['is_current']);
        $s=$this->service->save('subjects',['title'=>'Math','period_id'=>$b['id']],$this->user);
        $p=$this->service->save('projects',['title'=>'School project','type'=>'school','subject_id'=>$s['id']],$this->user);
        $t=$this->service->save('tasks',['title'=>'Study','project_id'=>$p['id']],$this->user);
        self::assertSame((int)$s['id'],(int)$t['subject_id']);
        $this->error(422,fn()=>$this->service->save('projects',['title'=>'Bad','type'=>'school'],$this->user));
    }
    public function testProjectProgressExcludesCancelledTasks(): void
    {
        $p=$this->service->save('projects',['title'=>'Project'],$this->user);
        self::assertSame(0,$this->service->progress((int)$p['id'],$this->user['id'])['percent']);
        foreach(['done','new','cancelled']as $state)$this->service->save('tasks',['title'=>$state,'status'=>$state,'project_id'=>$p['id']],$this->user);
        self::assertSame(['total'=>2,'done'=>1,'percent'=>50],$this->service->progress((int)$p['id'],$this->user['id']));
    }
    public function testInvalidStatusAndDatesAreRejected(): void
    {
        $this->error(422,fn()=>$this->service->save('tasks',['title'=>'x','status'=>'invalid'],$this->user));
        $this->error(422,fn()=>$this->service->save('tasks',['title'=>'x','due_date'=>'2026-02-29'],$this->user));
        $this->error(422,fn()=>$this->service->save('tasks',['title'=>'x','due_date'=>'2028-02-29','due_local'=>'2028-02-29T12:00'],$this->user));
        $this->error(422,fn()=>$this->service->save('tasks',['title'=>'x','due_local'=>'2026-03-29T02:30'],$this->user));
        self::assertSame('2028-02-29',Validator::date('2028-02-29','date'));
        $task=$this->service->save('tasks',['title'=>'Time','due_local'=>'2026-12-10T12:00'],$this->user);
        self::assertSame('2026-12-10 11:00:00',$task['due_at']);self::assertNull($task['due_date']);
    }
    public function testSearchInjectionAndPagination(): void
    {
        $this->service->save('tasks',['title'=>'Normal'],$this->user);
        self::assertSame([],$this->repo->list('tasks',$this->user['id'],['q'=>"' OR 1=1 --"])['data']);
        self::assertSame([],$this->repo->list('tasks',$this->user['id'],['q'=>'%'])['data']);
        self::assertSame(100,$this->repo->list('tasks',$this->user['id'],['per_page'=>999])['meta']['per_page']);
    }
    public function testOwnerIdentityComesFromPrivateConfigurationAndReseedPreservesExistingAccount(): void
    {
        $db=new Database(['driver'=>'sqlite','sqlite_path'=>':memory:']);
        (new Migrator($db,dirname(__DIR__).'/database/migrations'))->migrate();
        $config=$this->config;$config['owner']=['username'=>'custom-owner','email'=>'custom-owner@example.com','full_name'=>'Ukázkový správce'];
        $auth=new AuthService($db,$config);$id=$auth->seed('custom-owner-password');
        self::assertSame($id,(int)$auth->attempt('custom-owner@example.com','custom-owner-password','127.0.0.1')['id']);
        $config['owner']=['username'=>'replacement','email'=>'replacement@example.com','full_name'=>'Jiná identita'];
        self::assertSame($id,(new AuthService($db,$config))->seed('replacement-password'));
        self::assertSame('custom-owner',$db->one('SELECT username FROM users WHERE id=?',[$id])['username']);
        self::assertSame($id,(int)$auth->attempt('custom-owner','custom-owner-password','127.0.0.1')['id']);
    }
    public function testRouterParametersAndMethodHandling(): void
    {
        $router=new Router();$router->add('GET','/tasks/{id}',fn($p)=>(int)$p['id']);
        self::assertSame(12,$router->dispatch('GET','/tasks/12'));
        $this->error(405,fn()=>$router->dispatch('POST','/tasks/12'));
        $this->error(404,fn()=>$router->dispatch('GET','/tasks/abc'));
    }
}
