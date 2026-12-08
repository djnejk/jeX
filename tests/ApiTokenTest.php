<?php
declare(strict_types=1);
namespace Tests;
use App\Auth\{ApiTokenService,AuthService};
use App\Core\{Database,HttpError,Migrator};
use PHPUnit\Framework\TestCase;
final class ApiTokenTest extends TestCase
{
    public function testHashOnlyPasswordChallengeExpiryRevocationAndPasswordRotation():void
    {
        $config=require dirname(__DIR__).'/config.example.php';$db=new Database(['driver'=>'sqlite','sqlite_path'=>':memory:']);(new Migrator($db,dirname(__DIR__).'/database/migrations'))->migrate();$auth=new AuthService($db,$config);$owner=['id'=>$auth->seed('api-token-test-password'),'role'=>'owner'];$service=new ApiTokenService($db);
        try{$service->issue(['name'=>'Phone','current_password'=>'wrong'],$owner);self::fail('Expected challenge');}catch(HttpError $e){self::assertSame(422,$e->status);}
        $t=$service->issue(['name'=>'Phone','current_password'=>'api-token-test-password','days'=>1],$owner);self::assertStringStartsWith('jex_',$t['token']);self::assertNotSame($t['token'],$db->one('SELECT token_hash FROM api_tokens')['token_hash']);self::assertSame($owner['id'],$service->resolve($t['token'])['id']);self::assertStringNotContainsString($t['token'],json_encode($service->list([],$owner)));self::assertNull($service->resolve('invalid'));
        $service->revoke($t['id'],$owner);self::assertNull($service->resolve($t['token']));self::assertSame(0,$service->list([],$owner)['meta']['total']);
        $t=$service->issue(['name'=>'Second','current_password'=>'api-token-test-password'],$owner);$db->run('UPDATE api_tokens SET expires_at=? WHERE id=?',['2000-01-01 00:00:00',$t['id']]);self::assertNull($service->resolve($t['token']));$db->run('UPDATE api_tokens SET expires_at=? WHERE id=?',['2099-01-01 00:00:00',$t['id']]);self::assertSame($owner['id'],$service->resolve($t['token'])['id']);$auth->setPassword($owner['id'],'new-api-token-password');self::assertNull($service->resolve($t['token']));self::assertSame(0,$service->list([],$owner)['meta']['total']);
        self::assertSame(2,$service->list(['all'=>1],$owner)['meta']['total']);
    }
}
