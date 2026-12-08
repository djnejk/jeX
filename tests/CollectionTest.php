<?php
declare(strict_types=1);
namespace Tests;
use App\Auth\AuthService;
use App\Core\{Database,HttpError,Migrator};
use App\Workspace\{WorkspaceRepository,WorkspaceService};
use PHPUnit\Framework\TestCase;
final class CollectionTest extends TestCase
{
    private Database $db;private WorkspaceRepository $repo;private WorkspaceService $work;private array $owner;
    protected function setUp():void
    {
        $c=require dirname(__DIR__).'/config.example.php';$c['database']=['driver'=>'sqlite','sqlite_path'=>':memory:'];$this->db=new Database($c['database']);(new Migrator($this->db,dirname(__DIR__).'/database/migrations'))->migrate();$this->owner=['id'=>(new AuthService($this->db,$c))->seed('collection-test-password'),'role'=>'owner'];$this->repo=new WorkspaceRepository($this->db);$this->work=new WorkspaceService($this->repo);
    }
    private function list(string $t,array $f=[]):array{return $this->repo->list($t,$this->owner['id'],$f);}
    private function error(callable $fn):void{try{$fn();self::fail('Expected validation error');}catch(HttpError $e){self::assertSame(422,$e->status);}}
    public function testStableSortingNullsLastAndPaginationValidation():void
    {
        foreach([['Zulu',null],['Alpha','2030-07-02'],['Beta','2030-07-01']]as[$title,$date])$this->work->save('tasks',['title'=>$title,'due_date'=>$date],$this->owner);
        self::assertSame(['Alpha','Beta','Zulu'],array_column($this->list('tasks',['sort'=>'title'])['data'],'title'));self::assertSame(['Zulu','Beta','Alpha'],array_column($this->list('tasks',['sort'=>'title','direction'=>'desc'])['data'],'title'));
        self::assertSame(['Alpha','Beta','Zulu'],array_column($this->list('tasks',['sort'=>'due','direction'=>'desc'])['data'],'title'));
        $last=$this->list('tasks',['page'=>999,'per_page'=>2,'sort'=>'title']);self::assertSame(2,$last['meta']['page']);self::assertSame('Zulu',$last['data'][0]['title']);
        foreach([['sort'=>'title; DROP TABLE users'],['direction'=>'sideways'],['page'=>'x'],['page'=>0],['per_page'=>1.5]]as$f)$this->error(fn()=>$this->list('tasks',$f));
        self::assertSame(100,$this->list('tasks',['per_page'=>999])['meta']['per_page']);
        $this->error(fn()=>$this->list('notes',['sort'=>'priority']));self::assertSame(0,$this->repo->list('tasks',999)['meta']['total']);
    }
    public function testPragueDateRangeIncludesTimedAndAllDayAcrossDst():void
    {
        foreach(['2030-03-30 22:59:59','2030-03-30 23:00:00','2030-03-31 21:59:59','2030-03-31 22:00:00']as$n=>$time)$this->work->save('tasks',['title'=>'Timed '.$n,'due_at'=>$time],$this->owner);
        $this->work->save('tasks',['title'=>'All day','due_date'=>'2030-03-31'],$this->owner);$this->work->save('tasks',['title'=>'No due'],$this->owner);
        self::assertSame(['All day','Timed 1','Timed 2'],array_column($this->list('tasks',['due_from'=>'2030-03-31','due_to'=>'2030-03-31','sort'=>'title'])['data'],'title'));
        $this->error(fn()=>$this->list('tasks',['due_from'=>'2030-02-30']));$this->error(fn()=>$this->list('projects',['due_from'=>'2030-07-02','due_to'=>'2030-07-01']));
    }
    public function testNoteFlagsAndProjectProgressIncludeBeyondFirstHundred():void
    {
        $p=$this->work->save('projects',['title'=>'Large project'],$this->owner);
        $this->db->transaction(function()use($p){for($n=0;$n<105;$n++)$this->work->save('tasks',['title'=>'Task '.$n,'project_id'=>$p['id'],'status'=>$n<100?'done':($n===104?'cancelled':'new')],$this->owner);});
        $project=$this->list('projects')['data'][0];self::assertSame(['total'=>104,'done'=>100,'percent'=>96],$project['progress']);
        $detail=$this->work->detail('projects',$p['id'],$this->owner);self::assertCount(100,$detail['related']['tasks']);self::assertSame(105,$detail['related']['tasks_meta']['total']);
        foreach([[1,0],[0,0],[1,1]]as$n=>[$pinned,$processed])$this->work->save('notes',['title'=>'Note '.$n,'pinned'=>$pinned,'processed'=>$processed],$this->owner);
        self::assertSame(['Note 0'],array_column($this->list('notes',['pinned'=>1,'processed'=>0])['data'],'title'));self::assertSame(2,$this->list('notes',['processed'=>'0'])['meta']['total']);$this->error(fn()=>$this->list('notes',['pinned'=>'false']));
    }
    public function testBacklogPagesAndSingleItemStayOwnerScoped():void
    {
        $p=$this->work->save('projects',['title'=>'Backlog'],$this->owner);$this->db->transaction(function()use($p){for($n=0;$n<55;$n++)$this->db->run('INSERT INTO project_backlog_items(project_id,title,description,created_at) VALUES(?,?,?,?)',[$p['id'],'Idea '.$n,'',Database::now()]);});
        $detail=$this->work->detail('projects',$p['id'],$this->owner);self::assertCount(50,$detail['related']['backlog']);self::assertSame(55,$detail['related']['backlog_meta']['total']);
        $second=$this->work->backlogList($p['id'],['page'=>2],$this->owner);self::assertCount(5,$second['data']);$item=$second['data'][0];self::assertSame($item['id'],$this->work->backlogItem($p['id'],$item['id'],$this->owner)['id']);
        self::assertSame(1,$this->work->backlogList($p['id'],['q'=>'Idea 54'],$this->owner)['meta']['total']);
        try{$this->work->backlogItem($p['id'],$item['id'],['id'=>999,'role'=>'owner']);self::fail('Expected scope error');}catch(HttpError $e){self::assertSame(404,$e->status);}
    }
    public function testProjectCountsIncludeAllOpenAndOverdueWork():void
    {
        $project=$this->work->save('projects',['title'=>'Counts project'],$this->owner);
        foreach([['Late','new','2000-01-01'],['Done','done','2000-01-01'],['Cancelled','cancelled','2000-01-01'],['Open','in_progress',null]]as[$title,$state,$due])$this->work->save('tasks',['title'=>$title,'status'=>$state,'due_date'=>$due,'project_id'=>$project['id']],$this->owner);
        $detail=$this->work->detail('projects',$project['id'],$this->owner);self::assertSame(['open'=>2,'overdue'=>1],$detail['related']['task_counts']);
    }

}
