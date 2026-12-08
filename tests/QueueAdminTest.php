<?php
declare(strict_types=1);
namespace Tests;
use App\Auth\AuthService;
use App\Core\{Database,HttpError,Migrator};
use App\Notifications\QueueService;
use PHPUnit\Framework\TestCase;
final class QueueAdminTest extends TestCase
{
    public function testSafePagedFiltersAndAttemptsOwnership():void
    {
        $c=require dirname(__DIR__).'/config.example.php';$c['app']['key']=str_repeat('c',64);$db=new Database(['driver'=>'sqlite','sqlite_path'=>':memory:']);(new Migrator($db,dirname(__DIR__).'/database/migrations'))->migrate();$id=(new AuthService($db,$c))->seed('queue-admin-password');$q=new QueueService($db,$c);$last=0;
        $db->transaction(function()use($q,$id,&$last){for($n=0;$n<104;$n++)$last=$q->enqueue($id,'email','test',['recipient'=>'private@example.com','message'=>'PRIVATE PAYLOAD'],'admin-'.$n);});
        $p=$q->page($id,['page'=>999]);self::assertSame(5,$p['meta']['page']);self::assertCount(4,$p['data']);self::assertStringNotContainsString('PRIVATE',json_encode($p));self::assertStringNotContainsString('private@example.com',json_encode($p));self::assertSame(0,$q->page(999)['meta']['total']);
        $db->run("UPDATE notification_jobs SET status='failed' WHERE id=?",[$last]);self::assertSame(1,$q->page($id,['status'=>'failed','channel'=>'email','type'=>'test'])['meta']['total']);
        for($n=0;$n<51;$n++)$db->run('INSERT INTO notification_delivery_attempts(job_id,attempt,result,error_code,created_at) VALUES(?,?,?,?,?)',[$last,1,'failed','SAFE_ERROR',Database::now()]);
        $attempts=$q->attempts($last,$id,['page'=>2]);self::assertCount(1,$attempts['data']);self::assertSame(51,$attempts['meta']['total']);self::assertArrayNotHasKey('payload',$attempts['data'][0]);
        try{$q->attempts($last,999);self::fail('Expected scope error');}catch(HttpError $e){self::assertSame(404,$e->status);}
        try{$q->page($id,['status'=>'injected']);self::fail('Expected validation');}catch(HttpError $e){self::assertSame(422,$e->status);}
    }
}
