<?php
declare(strict_types=1);
ini_set('display_errors','0');
require dirname(__DIR__).'/vendor/autoload.php';
$root=dirname(__DIR__);
if(!is_file($root.'/config.php')){http_response_code(503);echo 'Aplikace není nakonfigurována. Spusťte CLI config:init.';exit;}
$config=require $root.'/config.php';
date_default_timezone_set('UTC');
(new App\Core\Application($config,$root))->handle();
