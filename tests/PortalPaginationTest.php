<?php
declare(strict_types=1);
namespace Tests;
use App\Core\{Database,Migrator,HttpError};
use App\Auth\AuthService;
use App\Portal\PortalService;
use App\Notifications\QueueService;
use PHPUnit\Framework\TestCase;
final class PortalPaginationTest extends TestCase
{
    public function testAllPagesRemainScopedAndOldProjectInvoiceIsNotLost():void
    {
        $config=require dirname(__DIR__).'/config.example.php';$config['app']['key']=str_repeat('d',64);$db=new Database(['driver'=>'sqlite','sqlite_path'=>':memory:']);(new Migrator($db,dirname(__DIR__).'/database/migrations'))->migrate();$owner=['id'=>(new AuthService($db,$config))->seed('pagination-owner-password'),'role'=>'owner'];$fixture=Support\PortalCollectionFixture::build($db,$config);$user=['id'=>$fixture['user'],'role'=>'client'];$portal=new PortalService($db,new QueueService($db,$config),$config);
        $page=$portal->listProjects($user,['page'=>2]);self::assertSame(55,$page['meta']['total']);self::assertCount(5,$page['data']);self::assertStringNotContainsString('SECRET',json_encode($page));
        $invoices=$portal->invoices($user,['page'=>5]);self::assertSame(211,$invoices['meta']['total']);self::assertCount(11,$invoices['data']);self::assertSame('PAGE0000',end($invoices['data'])['number']);self::assertSame(12112,(int)end($invoices['data'])['remaining_minor']);
        $detail=$portal->project($fixture['project'],$user,['tasks_page'=>2,'notes_page'=>2,'comments_page'=>2,'requests_page'=>2]);self::assertCount(5,$detail['tasks']);self::assertSame(55,$detail['progress']['total']);self::assertSame(10,$detail['progress']['done']);self::assertSame(18,$detail['progress']['percent']);self::assertCount(5,$detail['notes']);self::assertCount(5,$detail['comments']);self::assertCount(5,$detail['requests']);self::assertSame('PAGE0000',$detail['invoices'][0]['number']);self::assertStringNotContainsString('SECRET',json_encode($detail));
        $focused=$portal->comments($fixture['project'],$owner,['focus'=>$fixture['first_comment']]);self::assertSame(2,$focused['meta']['page']);self::assertContains($fixture['first_comment'],array_map('intval',array_column($focused['data'],'id')));
        $choices=$portal->taskChoices($fixture['project'],$user,['q'=>'task 054']);self::assertSame(1,$choices['meta']['total']);self::assertSame(['id','title'],array_keys($choices['data'][0]));
        $overview=(new \App\Workspace\ClientOverviewService($db))->get($fixture['client'],['services_page'=>2],$owner);self::assertSame(211*12112,(int)$overview['finance'][0]['invoiced_minor']);self::assertSame(55,$overview['services']['meta']['total']);self::assertCount(5,$overview['services']['data']);self::assertSame(55,(int)$overview['orders'][0]['total']);
        $recurring=new \App\Billing\RecurringService($db,$config,dirname(__DIR__));self::assertCount(5,$recurring->list($fixture['project'],$owner,['page'=>2])['data']);$history=$recurring->detail($fixture['service'],$owner,['occurrences_page'=>3]);self::assertCount(5,$history['occurrences']);self::assertSame(105,$history['occurrences_meta']['total']);
        try{(new \App\Workspace\ClientOverviewService($db))->get($fixture['client'],[],$user);self::fail('Owner only client overview');}catch(HttpError $e){self::assertSame(403,$e->status);}
        try{(new \App\Workspace\ClientOverviewService($db))->get($fixture['client'],[],['id'=>999,'role'=>'owner']);self::fail('Other owner');}catch(HttpError $e){self::assertSame(404,$e->status);}
        $work=new \App\Workspace\WorkspaceService(new \App\Workspace\WorkspaceRepository($db));$record=$work->save('projects',['title'=>'Project details','summary'=>'Short summary','icon'=>'school'],$owner);self::assertSame('school',$record['icon']);self::assertSame('Short summary',$record['summary']);
        try{$work->save('projects',['title'=>'Invalid icon','icon'=>'<script>'],$owner);self::fail('Icon whitelist');}catch(HttpError $e){self::assertSame(422,$e->status);}
        $billing=new \App\Billing\InvoiceService($db,$config,dirname(__DIR__));$last=$billing->list(['page'=>999,'per_page'=>100,'sort'=>'number','direction'=>'asc'],$owner);self::assertSame(3,$last['meta']['page']);self::assertCount(11,$last['data']);self::assertSame('PAGE0200',$last['data'][0]['number']);
        try{$billing->list(['sort'=>'id; DROP TABLE users'],$owner);self::fail('Sort whitelist');}catch(HttpError $e){self::assertSame(422,$e->status);}
        $portal->grant($fixture['project'],['user_id'=>$user['id'],'enabled'=>0],$owner);self::assertSame(210,$portal->invoices($user,[])['meta']['total']);
        try{$portal->project($fixture['project'],$user,['tasks_page'=>2]);self::fail('Revoked project');}catch(HttpError $e){self::assertSame(404,$e->status);}
        try{$portal->listProjects($user,['page'=>0]);self::fail('Invalid page');}catch(HttpError $e){self::assertSame(422,$e->status);}
    }
}
