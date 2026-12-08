<?php
declare(strict_types=1);
namespace Tests;
use App\Core\{Database,HttpError,Migrator};
use App\Auth\AuthService;
use App\Workspace\{TaxonomyService,WorkspaceRepository,WorkspaceService};
use PHPUnit\Framework\TestCase;
final class TaxonomyTest extends TestCase
{
    private Database $db;private WorkspaceService $service;private TaxonomyService $taxonomy;private array $user;
    protected function setUp():void
    {
        $config=require dirname(__DIR__).'/config.example.php';$config['app']['key']=str_repeat('a',64);$config['database']=['driver'=>'sqlite','sqlite_path'=>':memory:'];
        $this->db=new Database($config['database']);(new Migrator($this->db,dirname(__DIR__).'/database/migrations'))->migrate();
        $id=(new AuthService($this->db,$config))->seed('long-test-password');$this->user=['id'=>$id,'role'=>'owner'];
        $this->service=new WorkspaceService(new WorkspaceRepository($this->db));$this->taxonomy=new TaxonomyService($this->db);
    }
    public function testTagsPersistFilterAndDoNotDisappearOnStatusChange():void
    {
        $task=$this->service->save('tasks',['title'=>'Tagged','tags'=>'php, school, php'],$this->user);
        self::assertSame('php, school',$this->service->detail('tasks',(int)$task['id'],$this->user)['data']['tags']);
        $this->service->save('tasks',['status'=>'done','version'=>1],$this->user,(int)$task['id']);
        self::assertCount(2,$this->taxonomy->list('tags',$this->user));
        $repo=new WorkspaceRepository($this->db);$tag=$this->taxonomy->list('tags',$this->user)[0];
        self::assertSame(1,$repo->list('tasks',$this->user['id'],['tag_id'=>$tag['id']])['meta']['total']);
        $this->taxonomy->delete('tags',(int)$tag['id'],$this->user);
        self::assertSame('school',$this->service->detail('tasks',(int)$task['id'],$this->user)['data']['tags']);
    }
    public function testSystemCategoryAndUsedCategoryCannotBeDeleted():void
    {
        $system=$this->taxonomy->list('note_categories',$this->user)[0];
        try{$this->taxonomy->delete('note_categories',(int)$system['id'],$this->user);self::fail('System category removed');}catch(HttpError $e){self::assertSame(409,$e->status);}
        $category=$this->taxonomy->save('note_categories',['title'=>'Lecture'],$this->user);
        $this->service->save('notes',['title'=>'Note','description'=>'Notes','category_id'=>$category['id']],$this->user);
        try{$this->taxonomy->delete('note_categories',(int)$category['id'],$this->user);self::fail('Used category removed');}catch(HttpError $e){self::assertSame(409,$e->status);}
    }
    public function testInvalidTagRollsBackEntityAndActivity():void
    {
        try{$this->service->save('tasks',['title'=>'x','tags'=>str_repeat('x',61)],$this->user);self::fail('Invalid tag accepted');}catch(HttpError $e){self::assertSame(422,$e->status);}
        self::assertSame(0,(int)$this->db->run('SELECT COUNT(*) FROM tasks')->fetchColumn());self::assertSame(0,(int)$this->db->run('SELECT COUNT(*) FROM activity_logs')->fetchColumn());
    }
    public function testMarkdownEscapesRawHtmlAndUnsafeUrls():void
    {
        $note=$this->service->save('notes',['title'=>'Markdown','description'=>'**Bold** <script>alert(1)</script> [bad](javascript:alert(1))'],$this->user);
        $html=$this->service->detail('notes',(int)$note['id'],$this->user)['related']['rendered_content'];
        self::assertStringContainsString('<strong>Bold</strong>',$html);self::assertStringNotContainsString('<script>',$html);self::assertStringNotContainsString('href="javascript:',$html);
    }
    public function testContradictoryNoteContextIsRejected():void
    {
        $p=$this->service->save('projects',['title'=>'A'],$this->user);$other=$this->service->save('projects',['title'=>'B'],$this->user);
        $task=$this->service->save('tasks',['title'=>'Task','project_id'=>$p['id']],$this->user);
        try{$this->service->save('notes',['title'=>'Wrong context','task_id'=>$task['id'],'project_id'=>$other['id']],$this->user);self::fail('Contradictory context accepted');}catch(HttpError $e){self::assertSame(422,$e->status);}
    }
}
