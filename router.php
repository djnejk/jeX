<?php
declare(strict_types=1);
// Development server: only expose actual assets, never arbitrary PHP files.
$path=parse_url($_SERVER['REQUEST_URI'],PHP_URL_PATH);
if(is_string($path) && preg_match('~^/assets/(?:[a-zA-Z0-9_-]+/)*[a-zA-Z0-9_-]+\.(?:css|js|eot|ico|png|svg|ttf|woff2?)$~D',$path) && is_file(__DIR__.$path))return false;
require __DIR__.'/index.php';
