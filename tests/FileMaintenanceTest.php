<?php
declare(strict_types=1);
namespace Tests;
use App\Auth\AuthService;
use App\Billing\InvoiceService;
use App\Core\{Database,FileMaintenance,Migrator};
use PHPUnit\Framework\TestCase;
final class FileMaintenanceTest extends TestCase
{
    public function testDryRunOnlyRemovesOldUnreferencedWhitelistedFiles():void
    {
        $root=sys_get_temp_dir().'/jex-maintenance-'.bin2hex(random_bytes(6));foreach([$root,$root.'/storage',$root.'/storage/pdf-cache',$root.'/invoices',$root.'/public']as$d)mkdir($d,0700);
        $db=new Database(['driver'=>'sqlite','sqlite_path'=>':memory:']);(new Migrator($db,dirname(__DIR__).'/database/migrations'))->migrate();$c=require dirname(__DIR__).'/config.example.php';$owner=['id'=>(new AuthService($db,$c))->seed('maintenance-owner-password'),'role'=>'owner'];$c['billing']['pdf_directory']=$root.'/invoices';
        $invoice=(new InvoiceService($db,$c,dirname(__DIR__)))->save(['items'=>[['title'=>'Work','quantity'=>'1','unit_price'=>'1']]],$owner);$keep=str_repeat('a',48);$orphan=str_repeat('b',48);$recent=str_repeat('c',48);$db->run('UPDATE invoices SET pdf_key=? WHERE id=?',[$keep,$invoice['id']]);
        $files=[$root.'/invoices/'.$keep.'.pdf',$root.'/invoices/'.$orphan.'.pdf',$root.'/invoices/'.$recent.'.pdf',$root.'/invoices/unrelated.pdf',$root.'/storage/pdf-cache/old.tmp',$root.'/storage/pdf-cache/font.ttf'];
        foreach($files as$f){file_put_contents($f,'test');touch($f,time()-10*86400);}touch($files[2],time());
        try{$service=new FileMaintenance($db,$root,$root.'/invoices');self::assertSame(2,$service->clean()['candidates']);self::assertFileExists($files[1]);self::assertSame(2,$service->clean(true)['removed']);self::assertFileDoesNotExist($files[1]);self::assertFileDoesNotExist($files[4]);foreach([0,2,3,5]as$n)self::assertFileExists($files[$n]);self::assertSame(0,$service->clean(true)['removed']);}
        finally{foreach($files as$f)if(is_file($f))unlink($f);foreach([$root.'/storage/pdf-cache',$root.'/storage',$root.'/invoices',$root.'/public',$root]as$d)rmdir($d);}
    }
}
