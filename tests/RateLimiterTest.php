<?php
declare(strict_types=1);
namespace Tests;
use App\Core\{Database,HttpError,Migrator,RateLimiter};
use PHPUnit\Framework\TestCase;
final class RateLimiterTest extends TestCase
{
    public function testWindowBoundaryActorIsolationAndHashedKeys():void
    {
        $db=new Database(['driver'=>'sqlite','sqlite_path'=>':memory:']);(new Migrator($db,dirname(__DIR__).'/database/migrations'))->migrate();$l=new RateLimiter($db,str_repeat('a',64));
        $l->hit('secret-ip:192.0.2.1',2,60,'2030-01-01 00:00:00');$l->hit('secret-ip:192.0.2.1',2,60,'2030-01-01 00:00:59');
        try{$l->hit('secret-ip:192.0.2.1',2,60,'2030-01-01 00:00:59');self::fail('Expected rate limit');}catch(HttpError $e){self::assertSame(429,$e->status);self::assertSame(60,$e->fields['retry_after']);}
        $l->hit('other-user',2,60,'2030-01-01 00:00:59');$l->hit('secret-ip:192.0.2.1',2,60,'2030-01-01 00:01:00');self::assertCount(2,$db->all('SELECT * FROM login_attempts'));self::assertStringNotContainsString('192.0.2.1',json_encode($db->all('SELECT * FROM login_attempts')));
        $l->request('GET','/api/v1/tasks',['id'=>1,'role'=>'owner'],'192.0.2.1');self::assertCount(2,$db->all('SELECT * FROM login_attempts'));
    }
}
