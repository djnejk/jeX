<?php
declare(strict_types=1);
namespace App\Notifications;
interface HttpClient
{
    /** @return array{body:string|false,status:int,errno?:int} Error URLs/messages must not escape this boundary. */
    public function get(string $url,int $timeout):array;
}
