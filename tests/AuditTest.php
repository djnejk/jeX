<?php
declare(strict_types=1);
namespace Tests;
use App\Auth\AuthService;
use App\Core\{AuditService,Database,HttpError,Migrator};
use App\Workspace\{WorkspaceRepository,WorkspaceService};
use PHPUnit\Framework\TestCase;
final class AuditTest extends TestCase
{
    public function testSafeBeforeAfterOwnerScopeAndHistoryFilters():void
    {
        $c=require dirname(__DIR__).'/config.example.php';$db=new Database(['driver'=>'sqlite','sqlite_path'=>':memory:']);(new Migrator($db,dirname(__DIR__).'/database/migrations'))->migrate();$owner=['id'=>(new AuthService($db,$c))->seed('audit-test-password'),'role'=>'owner'];$work=new WorkspaceService(new WorkspaceRepository($db));$audit=new AuditService($db);
        $t=$work->save('tasks',['title'=>'Audit task','due_date'=>'2030-07-01'],$owner);$work->save('tasks',['status'=>'done','due_date'=>'2030-07-02','version'=>$t['version']],$owner,$t['id']);
        $history=$audit->list(['source'=>'audit','entity'=>'tasks'],$owner);self::assertSame(2,$history['meta']['total']);self::assertSame('new',$history['data'][0]['context']['before']['status']);self::assertSame('done',$history['data'][0]['context']['after']['status']);
        $audit->record($owner['id'],'test.safe','tasks',$t['id'],['password'=>'SECRET','email'=>'private@example.com'],['payload'=>'PRIVATE','email'=>true]);$entry=$audit->list(['source'=>'audit','q'=>'test.safe'],$owner)['data'][0];self::assertSame([],$entry['context']['before']);self::assertSame(['email'=>true],$entry['context']['after']);self::assertStringNotContainsString('SECRET',json_encode($entry));self::assertSame(0,$audit->list([],['id'=>999,'role'=>'owner'])['meta']['total']);
        try{$audit->list([],['id'=>$owner['id'],'role'=>'client']);self::fail('Expected owner guard');}catch(HttpError $e){self::assertSame(403,$e->status);}
        self::assertSame(2,$audit->list(['q'=>'Audit task'],$owner)['meta']['total']);
    }
    public function testImportantSettingsLogSafeContextAndEntityFilter():void
    {
        $c=require dirname(__DIR__).'/config.example.php';$db=new Database(['driver'=>'sqlite','sqlite_path'=>':memory:']);(new Migrator($db,dirname(__DIR__).'/database/migrations'))->migrate();$owner=['id'=>(new AuthService($db,$c))->seed('settings-audit-password'),'role'=>'owner'];
        (new \App\Notifications\ReminderDefaults($db))->save(['version'=>0,'enabled'=>1,'offsets'=>[60],'email_enabled'=>1],$owner);
        (new \App\Core\OperationsService($db,$c))->configure(['enabled'=>1,'version'=>0],$owner);
        (new \App\Billing\InvoiceService($db,$c,dirname(__DIR__)))->savePreferences(['vat_payer'=>1,'bank_account'=>'PRIVATE_BANK_ACCOUNT','supplier'=>['name'=>'PRIVATE_SUPPLIER']],$owner);
        $history=(new AuditService($db))->list(['source'=>'audit','entity'=>'users','entity_id'=>$owner['id'],'q'=>'settings.'],$owner);self::assertSame(3,$history['meta']['total']);self::assertStringNotContainsString('PRIVATE',json_encode($history));self::assertSame(true,$history['data'][0]['context']['after']['vat_payer']);self::assertSame(0,(new AuditService($db))->list(['source'=>'audit','entity_id'=>999],$owner)['meta']['total']);
    }

}
