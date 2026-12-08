<?php
declare(strict_types=1);
namespace Tests;
use App\Auth\{AuthService,ProfileService};
use App\Core\{Database,HttpError,Migrator};
use PHPUnit\Framework\TestCase;
final class ProfileTest extends TestCase
{
    private Database $db; private array $user; private ProfileService $service;
    protected function setUp():void
    {
        $c=require dirname(__DIR__).'/config.example.php';$c['database']=['driver'=>'sqlite','sqlite_path'=>':memory:'];
        $this->db=new Database($c['database']);(new Migrator($this->db,dirname(__DIR__).'/database/migrations'))->migrate();
        $id=(new AuthService($this->db,$c))->seed('profile-test-password');$this->user=$this->db->one('SELECT * FROM users WHERE id=?',[$id]);$this->service=new ProfileService($this->db);
    }
    private function save(array $i=[]):array{return $this->service->save(array_merge(['full_name'=>'Nové jméno','username'=>$this->user['username'],'email'=>$this->user['email']],$i),$this->user);}
    private function error(int $status,callable $fn):void{try{$fn();self::fail('Expected error');}catch(HttpError $e){self::assertSame($status,$e->status);}}
    public function testNameOnlyAndIdentityReauthentication():void
    {
        $id=$this->user['id'];$this->db->run('INSERT INTO user_sessions (id,user_id,session_version,expires_at,created_at) VALUES (?,?,?,?,?)',['session',$id,1,'2099-01-01','2026-01-01']);
        $this->db->run('INSERT INTO password_reset_tokens (user_id,token_hash,expires_at) VALUES (?,?,?)',[$id,'token','2099-01-01']);
        self::assertFalse($this->save()['reauthenticate']);self::assertCount(1,$this->db->all('SELECT * FROM user_sessions'));
        $this->error(422,fn()=>$this->save(['username'=>'newname']));
        $this->error(422,fn()=>$this->save(['username'=>'newname','current_password'=>'wrong']));
        self::assertTrue($this->save(['username'=>'NewName','email'=>'NEW@example.com','current_password'=>'profile-test-password'])['reauthenticate']);
        $row=$this->db->one('SELECT * FROM users WHERE id=?',[$id]);self::assertSame('newname',$row['username']);self::assertSame('new@example.com',$row['email']);self::assertSame(2,$row['session_version']);self::assertCount(0,$this->db->all('SELECT * FROM user_sessions'));self::assertCount(0,$this->db->all('SELECT * FROM password_reset_tokens'));
        $c=require dirname(__DIR__).'/config.example.php';self::assertSame((int)$id,(new AuthService($this->db,$c))->seed('unused-password'));self::assertCount(1,$this->db->all('SELECT * FROM users'));
    }
    public function testValidationIsolationAndCrossIdentifierCollision():void
    {
        $this->error(422,fn()=>$this->save(['username'=>'bad@name']));$this->error(422,fn()=>$this->save(['email'=>'bad']));
        $this->error(403,fn()=>$this->service->save([],['id'=>$this->user['id'],'role'=>'client']));
        $this->db->run('INSERT INTO users (username,email,full_name,password_hash,role,created_at) VALUES (?,?,?,?,?,?)',['legacy@example.com','other@example.com','Other','hash','client',Database::now()]);
        $this->error(409,fn()=>$this->save(['email'=>'LEGACY@example.com','current_password'=>'profile-test-password']));
        self::assertSame($this->user['email'],$this->db->one('SELECT email FROM users WHERE id=?',[$this->user['id']])['email']);
        self::assertCount(0,$this->db->all('SELECT * FROM audit_logs'));
    }
}
