<?php
declare(strict_types=1);
namespace Tests;
use App\Auth\AuthService;
use App\Core\{BackupService,Database,Migrator};
use PHPUnit\Framework\TestCase;
final class BackupTest extends TestCase
{
    public function testEncryptedBackupRestoresDatabasePrivateConfigAndPdfExactly():void
    {
        $root=sys_get_temp_dir().'/jex-backup-'.bin2hex(random_bytes(6));mkdir($root,0700);mkdir($root.'/storage',0700);mkdir($root.'/invoices',0700);mkdir($root.'/public',0700);$key=bin2hex(random_bytes(32));
        $db=new Database(['driver'=>'sqlite','sqlite_path'=>':memory:']);(new Migrator($db,dirname(__DIR__).'/database/migrations'))->migrate();$c=require dirname(__DIR__).'/config.example.php';(new AuthService($db,$c))->seed('backup-test-password');file_put_contents($root.'/config.php','PRIVATE_CONFIG_SECRET');file_put_contents($root.'/invoices/test.pdf',"%PDF-1.4\nPrivate invoice\n");
        try{
            $backup=new BackupService($db,$root);$result=$backup->create($root.'/archive.zip',$key,$root.'/config.php',$root.'/invoices');self::assertGreaterThan(30,$result['tables']);self::assertStringNotContainsString('PRIVATE_CONFIG_SECRET',file_get_contents($root.'/archive.zip'));
            $target=new Database(['driver'=>'sqlite','sqlite_path'=>':memory:']);$restored=(new BackupService($target,$root))->restore($root.'/archive.zip',$key,$root.'/restored');self::assertSame($result['rows'],$restored['rows']);self::assertSame('PRIVATE_CONFIG_SECRET',file_get_contents($root.'/restored/config.php'));self::assertSame(hash_file('sha256',$root.'/invoices/test.pdf'),hash_file('sha256',$root.'/restored/invoices/test.pdf'));self::assertSame($db->all('SELECT * FROM users'),$target->all('SELECT * FROM users'));self::assertSame([],$target->all('PRAGMA foreign_key_check'));
            try{(new BackupService(new Database(['driver'=>'sqlite','sqlite_path'=>':memory:']),$root))->restore($root.'/archive.zip',bin2hex(random_bytes(32)),$root.'/wrong');self::fail('Expected wrong-key failure');}catch(\RuntimeException){self::assertDirectoryDoesNotExist($root.'/wrong');}
            try{$backup->create($root.'/archive.zip',$key,$root.'/config.php',$root.'/invoices');self::fail('Expected overwrite refusal');}catch(\RuntimeException){self::assertFileExists($root.'/archive.zip');}
            try{$backup->create($root.'/public/public.zip',$key,$root.'/config.php',$root.'/invoices');self::fail('Expected public-path refusal');}catch(\RuntimeException){self::assertFileDoesNotExist($root.'/public/public.zip');}
        }finally{
            // Only fixed paths created within this unique test directory.
            foreach([$root.'/restored/invoices/test.pdf',$root.'/restored/config.php',$root.'/restored/database.ndjson',$root.'/invoices/test.pdf',$root.'/config.php',$root.'/archive.zip']as$f)if(is_file($f))unlink($f);
            foreach([$root.'/restored/invoices',$root.'/restored',$root.'/invoices',$root.'/storage',$root.'/public',$root]as$d)if(is_dir($d))rmdir($d);
        }
    }
}
