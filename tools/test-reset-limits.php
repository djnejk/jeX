<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
// Only the isolated browser fixture; no config.php, remote DB or configurable path.
require dirname(__DIR__).'/vendor/autoload.php';
$path=dirname(__DIR__).'/storage/e2e.sqlite';
if(!is_file($path))throw new RuntimeException('Run E2E setup first.');
$db=new App\Core\Database(['driver'=>'sqlite','sqlite_path'=>$path]);
$db->run('DELETE FROM login_attempts');
