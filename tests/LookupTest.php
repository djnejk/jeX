<?php
declare(strict_types=1);
namespace Tests;
use App\Auth\AuthService;
use App\Core\{Database,HttpError,Migrator};
use App\Workspace\{LookupService,WorkspaceRepository,WorkspaceService};
use PHPUnit\Framework\TestCase;
final class LookupTest extends TestCase
{
    private Database $db;private LookupService $service;private array $owner;
    protected function setUp():void
    {
        $c=require dirname(__DIR__).'/config.example.php';$c['database']=['driver'=>'sqlite','sqlite_path'=>':memory:'];$this->db=new Database($c['database']);(new Migrator($this->db,dirname(__DIR__).'/database/migrations'))->migrate();$this->owner=['id'=>(new AuthService($this->db,$c))->seed('lookup-test-password'),'role'=>'owner'];$this->service=new LookupService($this->db);
    }
    private function error(int $status,callable $fn):void{try{$fn();self::fail('Expected error');}catch(HttpError $e){self::assertSame($status,$e->status);}}
    public function testSearchAndSelectedBeyondFiveHundredRemainScopedAndBounded():void
    {
        $work=new WorkspaceService(new WorkspaceRepository($this->db));$last=null;$this->db->transaction(function()use($work,&$last){for($n=0;$n<510;$n++)$last=$work->save('projects',['title'=>'Lookup '.str_pad((string)$n,4,'0',STR_PAD_LEFT)],$this->owner);});
        $first=$this->service->list('projects',[],$this->owner);self::assertCount(50,$first['data']);self::assertSame(510,$first['meta']['total']);self::assertSame(11,$first['meta']['pages']);
        $page=$this->service->list('projects',['page'=>999],$this->owner);self::assertSame(11,$page['meta']['page']);self::assertCount(10,$page['data']);
        self::assertSame($last['id'],$this->service->list('projects',['q'=>'Lookup 0509'],$this->owner)['data'][0]['id']);self::assertCount(1,$this->service->list('projects',['ids'=>(string)$last['id']],$this->owner)['data']);
        self::assertSame([],$this->service->list('projects',['ids'=>(string)$last['id']],['role'=>'owner','id'=>999])['data']);self::assertSame([],$this->service->list('projects',['q'=>'%'],$this->owner)['data']);
        self::assertSame(['id','title'],array_keys($first['data'][0]));
    }
    public function testValidationAndProjectContext():void
    {
        $this->error(403,fn()=>$this->service->list('projects',[],['role'=>'client','id'=>$this->owner['id']]));$this->error(404,fn()=>$this->service->list('users',[],$this->owner));
        foreach([['q'=>[]],['ids'=>'1 OR 1=1'],['page'=>0],['type'=>'injected'],['ids'=>implode(',',range(1,101))]]as$i)$this->error(422,fn()=>$this->service->list('projects',$i,$this->owner));
        $work=new WorkspaceService(new WorkspaceRepository($this->db));$a=$work->save('projects',['title'=>'A'],$this->owner);$b=$work->save('projects',['title'=>'B'],$this->owner);
        $work->save('tasks',['title'=>'A task','project_id'=>$a['id']],$this->owner);$work->save('tasks',['title'=>'B task','project_id'=>$b['id']],$this->owner);
        self::assertSame(['A task'],array_column($this->service->list('tasks',['project_id'=>$a['id']],$this->owner)['data'],'title'));
    }
}
