<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
// Test-only entry point: never loads config.php or accepts a database path/transport.
require dirname(__DIR__).'/vendor/autoload.php';
$root=dirname(__DIR__);$path=$root.'/storage/e2e.sqlite';
if(!is_file($path))throw new RuntimeException('Run the isolated E2E setup first.');
$config=require $root.'/config.example.php';$config['database']=['driver'=>'sqlite','sqlite_path'=>$path];$config['app']['key']=str_repeat('a',64);
$db=new App\Core\Database($config['database']);
$result=match($argv[1]??''){
    'system:monitor'=>(new App\Core\OperationsService($db,$config))->process(),
    'projects:check-upcoming'=>(new App\Notifications\UpcomingService($db,$config))->process('projects'),
    'billing:check-upcoming'=>(new App\Notifications\UpcomingService($db,$config))->process('services'),
    'reminders:process'=>(new App\Notifications\ReminderService($db,$config))->process(),
    'tasks:check-overdue'=>(new App\Notifications\OverdueService($db,$config))->process('tasks'),
    'invoices:check-overdue'=>(new App\Notifications\OverdueService($db,$config))->process('invoices'),
    default=>throw new RuntimeException('Unsupported isolated test command.'),
};
echo $result."\n";
