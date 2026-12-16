<?php
declare(strict_types=1);
namespace Tests;
use App\Auth\AuthService;
use App\Core\{Database,Migrator};
use PHPUnit\Framework\TestCase;
final class SchemaPruneTest extends TestCase
{
    public function testPrunePreservesOwnerAndSessionWithForeignKeysEnabledAndIsRestartable():void
    {
        $root=dirname(__DIR__);$db=new Database(['driver'=>'sqlite','sqlite_path'=>':memory:']);
        foreach(glob($root.'/database/migrations/*.php')as$file)if(basename($file)<'021_prune_legacy_modules.php')(require $file)($db);
        $config=require $root.'/config.example.php';$config['app']['key']=str_repeat('a',64);$auth=new AuthService($db,$config);$id=$auth->seed('schema-owner-password');
        $db->run('INSERT INTO user_sessions(id,user_id,session_version,expires_at,created_at) VALUES(?,?,?,?,?)',['preserved-session',$id,1,'2099-01-01 00:00:00',Database::now()]);
        $db->run("INSERT INTO clients(owner_id,title,description,created_at,updated_at) VALUES(?,?,?,?,?)",[$id,'Disposable client','',Database::now(),Database::now()]);
        $db->run("INSERT INTO projects(owner_id,title,description,type,status,created_at,updated_at,client_id) VALUES(?,?,?,?,?,?,?,?)",[$id,'Disposable project','','order','active',Database::now(),Database::now(),$db->pdo->lastInsertId()]);
        $owner=$db->one('SELECT * FROM users WHERE id=?',[$id]);$migration=require $root.'/database/migrations/021_prune_legacy_modules.php';$migration($db);$migration($db);
        self::assertSame($owner,$db->one('SELECT * FROM users WHERE id=?',[$id]));self::assertSame(1,(int)$db->run('PRAGMA foreign_keys')->fetchColumn());self::assertSame([],$db->all('PRAGMA foreign_key_check'));
        self::assertSame('preserved-session',$db->one('SELECT id FROM user_sessions')['id']);
        self::assertSame(['audit_logs','login_attempts','password_reset_tokens','user_sessions','users'],array_column($db->all("SELECT name FROM sqlite_master WHERE type='table' AND name NOT LIKE 'sqlite_%' ORDER BY name"),'name'));
        self::assertSame($id,(int)$auth->attempt('admin','schema-owner-password','127.0.0.1')['id']);
    }
    public function testFreshInstallContainsAuthenticationAndNotesSchema():void
    {
        $db=new Database(['driver'=>'sqlite','sqlite_path'=>':memory:']);$migrator=new Migrator($db,dirname(__DIR__).'/database/migrations');$migrator->migrate();self::assertSame([],$migrator->migrate());
        self::assertTrue(in_array('body_html',array_column($db->all('PRAGMA table_info(notes)'),'name'),true));
        self::assertSame(['audit_logs','database_migrations','login_attempts','note_folders','notes','password_reset_tokens','user_sessions','users','vehicle_plates'],array_column($db->all("SELECT name FROM sqlite_master WHERE type='table' AND name NOT LIKE 'sqlite_%' ORDER BY name"),'name'));
    }
}
