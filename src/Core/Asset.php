<?php
declare(strict_types=1);
namespace App\Core;

final class Asset
{
    public static function version():string
    {
        $version=trim(file_get_contents(dirname(__DIR__,2).'/VERSION'));
        if(!preg_match('/\A[0-9]+\.[0-9]+\.[0-9]+(?:-[a-zA-Z0-9.-]+)?\z/D',$version))throw new \LogicException('Invalid application version.');
        return $version;
    }
    public static function url(string $name):string
    {
        if(!preg_match('/\A[a-z0-9-]+\.(?:css|js)\z/D',$name))throw new \LogicException('Invalid asset name.');
        $file=dirname(__DIR__,2).'/public/assets/'.$name;
        if(!is_file($file))throw new \LogicException('Missing asset.');
        return '/assets/'.$name.'?v='.self::version();
    }
}
