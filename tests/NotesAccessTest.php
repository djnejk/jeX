<?php
declare(strict_types=1);
namespace Tests;

use App\Auth\AuthService;
use App\Core\{Database,HttpError,Migrator};
use App\Notes\Notes;
use PHPUnit\Framework\TestCase;

final class NotesAccessTest extends TestCase
{
    public function testAccountsCannotReadEachOthersNotesOrFileIntoAnotherOwnersFolder(): void
    {
        $root=dirname(__DIR__);
        $db=new Database(['driver'=>'sqlite','sqlite_path'=>':memory:']);
        (new Migrator($db,$root.'/database/migrations'))->migrate();
        $config=require $root.'/config.example.php';
        $firstId=(new AuthService($db,$config))->seed('local-test-password');
        $db->run("INSERT INTO users (username,email,full_name,password_hash,role,created_at) VALUES (?,?,?,?,?,?)",
            ['other-owner','other@example.com','Other owner','test-fixture','owner',Database::now()]);
        $second=new Notes($db,(int)$db->pdo->lastInsertId());
        $first=new Notes($db,$firstId);
        $folder=$first->createFolder('Soukromá složka');
        $note=$first->save(['title'=>'Soukromá poznámka'],null,'quick');

        self::assertSame([],$second->folders());
        self::assertSame([],$second->thoughts());
        foreach ([fn()=>$second->find($note),fn()=>$second->save(['title'=>'Cizí složka','folder'=>(string)$folder],null,'edit')] as $operation) {
            try {
                $operation();
                self::fail('Expected a 404 for another owner’s record.');
            } catch (HttpError $error) {
                self::assertSame(404,$error->status);
            }
        }
        self::assertSame([],$second->listing(null));
    }
}
