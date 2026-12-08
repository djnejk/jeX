<?php
declare(strict_types=1);
namespace Tests;
use App\Auth\AuthService;
use App\Core\{Database,Migrator};
use App\Notifications\QueueService;
use App\Portal\{PortalInboxService,PortalService};
use App\Workspace\{WorkspaceRepository,WorkspaceService};
use PHPUnit\Framework\TestCase;
final class PortalInboxTest extends TestCase
{
    public function testCursorPagesAndCurrentGrantVisibilityNeverExposeStalePrivateText():void
    {
        $config=require dirname(__DIR__).'/config.example.php';$config['app']['key']=str_repeat('c',64);$db=new Database(['driver'=>'sqlite','sqlite_path'=>':memory:']);(new Migrator($db,dirname(__DIR__).'/database/migrations'))->migrate();$owner=['id'=>(new AuthService($db,$config))->seed('portal-inbox-owner-password'),'role'=>'owner'];$work=new WorkspaceService(new WorkspaceRepository($db));$client=$work->save('clients',['title'=>'Inbox client'],$owner);$portal=new PortalService($db,new QueueService($db,$config),$config);$a=$portal->createAccount($client['id'],['username'=>'inbox-client','email'=>'inbox-client@example.com','full_name'=>'Client','password'=>'portal-inbox-client-password'],$owner)+['role'=>'client'];$project=$work->save('projects',['title'=>'Inbox project','type'=>'order','client_id'=>$client['id']],$owner);$portal->grant($project['id'],['user_id'=>$a['id'],'view_tasks'=>1,'can_comment'=>1],$owner);
        $comment=null;$db->transaction(function()use($portal,$project,$owner,&$comment){for($n=0;$n<53;$n++)$comment=$portal->comment($project['id'],['body'=>'Update '.$n,'visibility'=>'client'],$owner);});$service=new PortalInboxService($db,$config);$page=$service->list([],$a);self::assertCount(50,$page['items']);$next=$service->list(['cursor'=>$page['next_cursor']],$a);self::assertCount(3,$next['items']);self::assertSame(53,count(array_unique(array_merge(array_column($page['items'],'id'),array_column($next['items'],'id')))));
        $db->run("UPDATE comments SET visibility='internal',body='INTERNAL_SECRET' WHERE id=?",[$comment['id']]);self::assertStringNotContainsString('INTERNAL_SECRET',json_encode($service->list([],$a)));
        $task=$work->save('tasks',['title'=>'Visible task','project_id'=>$project['id'],'client_visible'=>1],$owner);$portal->comment($project['id'],['body'=>'Task visibility message','visibility'=>'client','task_id'=>$task['id']],$owner);self::assertStringContainsString('Task visibility message',json_encode($service->list([],$a)));$work->save('tasks',['version'=>$task['version'],'client_visible'=>0],$owner,$task['id']);self::assertStringNotContainsString('Task visibility message',json_encode($service->list([],$a)));
        $portal->grant($project['id'],['user_id'=>$a['id'],'enabled'=>0],$owner);self::assertSame([],$service->list([],$a)['items']);
    }
}
