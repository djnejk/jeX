<?php
declare(strict_types=1);
namespace Tests;
use App\Core\Logger;
use PHPUnit\Framework\TestCase;
final class LoggerTest extends TestCase
{
    public function testSeparateJsonChannelsWhitelistSensitiveContextAndRotate():void
    {
        $root=sys_get_temp_dir().'/jex-log-test-'.bin2hex(random_bytes(6));
        try{
            foreach(['application','error','security','cron','delivery']as$channel){$l=Logger::create($root,$channel);$l->info('Safe event',['request_id'=>'test','job_id'=>5,'password'=>'SECRET_PASSWORD','recipient'=>'private@example.com','payload'=>['token'=>'SECRET_TOKEN']]);$l->close();}
            $files=glob($root.'/storage/logs/*.log');self::assertCount(5,$files);
            foreach($files as$file){$text=file_get_contents($file);self::assertStringNotContainsString('SECRET',$text);self::assertStringNotContainsString('private@example.com',$text);$entry=json_decode(trim($text),true,32,JSON_THROW_ON_ERROR);self::assertSame(['request_id'=>'test','job_id'=>5],$entry['context']);self::assertMatchesRegularExpression('/(application|error|security|cron|delivery)-\d{4}-\d{2}-\d{2}\.log$/',$file);}
        }finally{foreach(glob($root.'/storage/logs/*')?:[]as$f)unlink($f);foreach([$root.'/storage/logs',$root.'/storage',$root]as$d)if(is_dir($d))rmdir($d);}
    }
}
