<?php
declare(strict_types=1);
require dirname(__DIR__).'/vendor/autoload.php';
$root=dirname(__DIR__);$path=$root.'/storage/e2e.sqlite';
if(is_file($path))unlink($path);
$config=require $root.'/config.example.php';$config['database']=['driver'=>'sqlite','sqlite_path'=>$path];$config['app']['key']=str_repeat('a',64);
$db=new App\Core\Database($config['database']);
(new App\Core\Migrator($db,$root.'/database/migrations'))->migrate();
(new App\Auth\AuthService($db,$config))->seed('test');
echo "Isolated E2E SQLite database prepared.\n";
