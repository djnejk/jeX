<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require dirname(__DIR__).'/vendor/autoload.php';
$root=dirname(__DIR__);$path=$root.'/storage/e2e.sqlite';if(!is_file($path))throw new RuntimeException('Run E2E setup first.');
$config=require $root.'/config.example.php';$config['database']=['driver'=>'sqlite','sqlite_path'=>$path];$config['app']['key']=str_repeat('a',64);$db=new App\Core\Database($config['database']);$owner=$db->one('SELECT id FROM users WHERE username=?',['admin']);
$queue=new App\Notifications\QueueService($db,$config);$id=$queue->enqueue((int)$owner['id'],'email','test',['recipient'=>'ops-fixture@example.com','message'=>'PRIVATE FIXTURE PAYLOAD'],'operations-e2e');
$db->run("UPDATE notification_jobs SET status='failed',finished_at=?,last_error='MOCK_DELIVERY_FAILED' WHERE id=?",[App\Core\Database::now(),$id]);
