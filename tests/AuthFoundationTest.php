<?php
declare(strict_types=1);
namespace Tests;
use App\Auth\AuthService;
use App\Core\{Database,Migrator,HttpError};
use PHPUnit\Framework\TestCase;
final class AuthFoundationTest extends TestCase
{
    public function testExistingOwnerIsPreservedAndLoginUsesConfiguredIdentity():void
    {
        $db=new Database(['driver'=>'sqlite','sqlite_path'=>':memory:']);(new Migrator($db,dirname(__DIR__).'/database/migrations'))->migrate();
        $config=require dirname(__DIR__).'/config.example.php';$config['app']['key']=str_repeat('a',64);$config['owner']=['username'=>'local-owner','email'=>'local-owner@example.com','full_name'=>'Local owner'];
        $auth=new AuthService($db,$config);$id=$auth->seed('local-owner-password');
        self::assertSame($id,(int)$auth->attempt('local-owner','local-owner-password','127.0.0.1')['id']);
        self::assertSame($id,$auth->seed('another-password'));self::assertSame(1,(int)$db->run('SELECT COUNT(*) FROM users')->fetchColumn());
        self::assertNull($db->one("SELECT name FROM sqlite_master WHERE type='table' AND name='note_categories'"));
        try{$auth->attempt('local-owner','wrong','127.0.0.1');self::fail('Expected invalid credentials');}catch(HttpError $e){self::assertSame(401,$e->status);}
    }
    public function testRemovedWorkerCannotRun():void
    {
        $process=proc_open([PHP_BINARY,dirname(__DIR__).'/bin/console.php','queue:work'],[1=>['pipe','w'],2=>['pipe','w']],$pipes);
        self::assertIsResource($process);$output=stream_get_contents($pipes[1]).stream_get_contents($pipes[2]);fclose($pipes[1]);fclose($pipes[2]);self::assertSame(1,proc_close($process));self::assertStringContainsString('not available in the dev skeleton',$output);
    }
}
