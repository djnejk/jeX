<?php
declare(strict_types=1);
namespace App\Core;

use Monolog\Handler\RotatingFileHandler;
use Monolog\Logger as MonoLogger;
use Monolog\Formatter\JsonFormatter;
use Monolog\LogRecord;

final class Logger
{
    public static function create(string $root,string $channel='application'): MonoLogger
    {
        if(!in_array($channel,['application','error','security','cron','delivery'],true))throw new \InvalidArgumentException('Unsupported log channel.');
        if (!is_dir($root . '/storage/logs')) mkdir($root . '/storage/logs', 0700, true);
        $logger = new MonoLogger($channel);
        $handler=new RotatingFileHandler($root . '/storage/logs/'.$channel.'.log',14,MonoLogger::DEBUG,true,0600,true);$handler->setFormatter(new JsonFormatter());$logger->pushHandler($handler);
        $logger->pushProcessor(static function(LogRecord $record):LogRecord{
            $safe=[];foreach(['request_id','user_id','job_id','entity_id','command','status','duration_ms','exception_type','code','attempt','channel','type','action','http_status']as$key)if(isset($record->context[$key])&&is_scalar($record->context[$key]))$safe[$key]=is_string($record->context[$key])?mb_substr(preg_replace('/[\x00-\x1f\x7f]/',' ',$record->context[$key]),0,190):$record->context[$key];
            return $record->with(context:$safe);
        });
        return $logger;
    }
    public static function write(string $root,string $channel,string $level,string $message,array $context=[]):void
    {
        try{self::create($root,$channel)->log($level,$message,$context);}catch(\Throwable){error_log('jeX: structured logging unavailable.');}
    }
}
