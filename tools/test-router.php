<?php
declare(strict_types=1);
// Test-only entrypoint outside public. Never load the real config.php.
if(PHP_SAPI!=='cli-server'){http_response_code(404);exit;}
$root=dirname(__DIR__);
$path=parse_url($_SERVER['REQUEST_URI'],PHP_URL_PATH);
if(is_string($path)&&preg_match('~^/assets/[a-zA-Z0-9._/-]+$~D',$path)&&!str_contains($path,'..')&&is_file($root.'/public'.$path))return false;
require $root.'/vendor/autoload.php';
$config=require $root.'/config.example.php';
$config['database']=['driver'=>'sqlite','sqlite_path'=>$root.'/storage/e2e.sqlite'];
$config['app']['key']=str_repeat('a',64);$config['app']['base_url']='http://localhost:3001';
$config['session']['name']='jex_test_session';
(new App\Core\Application($config,$root,new Tests\Support\AresHttpFixture()))->handle();
