<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit(1);require dirname(__DIR__).'/vendor/autoload.php';$root=dirname(__DIR__);$path=$root.'/storage/e2e.sqlite';if(!is_file($path))throw new RuntimeException('Run E2E setup first.');$config=require $root.'/config.example.php';$config['app']['key']=str_repeat('a',64);$db=new App\Core\Database(['driver'=>'sqlite','sqlite_path'=>$path]);echo json_encode(Tests\Support\PortalCollectionFixture::build($db,$config),JSON_THROW_ON_ERROR);
