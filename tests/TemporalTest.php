<?php
declare(strict_types=1);
namespace Tests;
use App\Core\{Database,Migrator};
use App\Auth\AuthService;
use App\Workspace\{WorkspaceRepository,WorkspaceService};
use PHPUnit\Framework\TestCase;
final class TemporalTest extends TestCase
{
    public function testTodayFilterUsesPragueBoundariesRatherThanUtcCalendarDay():void
    {
        $config=require dirname(__DIR__).'/config.example.php';$config['app']['key']=str_repeat('a',64);$config['database']=['driver'=>'sqlite','sqlite_path'=>':memory:'];
        $db=new Database($config['database']);(new Migrator($db,dirname(__DIR__).'/database/migrations'))->migrate();
        $id=(new AuthService($db,$config))->seed('long-test-password');$user=['id'=>$id,'role'=>'owner'];
        $repo=new WorkspaceRepository($db);$service=new WorkspaceService($repo);
        $local=new \DateTimeImmutable('today',new \DateTimeZone('Europe/Prague'));
        $service->save('tasks',['title'=>'Local midnight','due_local'=>$local->format('Y-m-d').'T00:15'],$user);
        $service->save('tasks',['title'=>'Previous evening','due_local'=>$local->modify('-1 day')->format('Y-m-d').'T23:15'],$user);
        $service->save('tasks',['title'=>'All day','due_date'=>$local->format('Y-m-d')],$user);
        $today=$repo->list('tasks',$id,['when'=>'today']);
        self::assertSame(2,$today['meta']['total']);
        self::assertEqualsCanonicalizing(['Local midnight','All day'],array_column($today['data'],'title'));
    }
}
