<?php
declare(strict_types=1);

if (PHP_SAPI === 'cli-server') {
    $path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
    if (is_string($path)
        && preg_match('~^/assets/(?:[a-zA-Z0-9_-]+/)*[a-zA-Z0-9_-]+\.(?:css|js|eot|ico|png|svg|ttf|woff2?)$~D', $path)
        && is_file(__DIR__ . $path)
    ) {
        return false;
    }
}

ini_set('display_errors','0');
$root=__DIR__;
require $root.'/vendor/autoload.php';
if(!is_file($root.'/config.php')){http_response_code(503);echo 'Aplikace není nakonfigurována. Spusťte CLI config:init.';exit;}
$config=require $root.'/config.php';
date_default_timezone_set('UTC');
(new App\Core\Application($config,$root))->handle();
