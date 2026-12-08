<?php
declare(strict_types=1);
namespace App\Core;
final class Pagination
{
    /** SQL fragments are authored by services, never copied from request parameters. */
    public static function query(Database $db,string $select,string $from,array $args,string $order,array $input):array
    {
        $size=Validator::integer($input['per_page']??50,'per_page',1,100);$total=(int)$db->run('SELECT COUNT(*) '.$from,$args)->fetchColumn();$pages=max(1,(int)ceil($total/$size));$page=min(Validator::integer($input['page']??1,'page',1,1000000),$pages);$offset=($page-1)*$size;
        return ['data'=>$db->all("SELECT $select $from ORDER BY $order LIMIT $size OFFSET $offset",$args),'meta'=>['total'=>$total,'page'=>$page,'pages'=>$pages,'per_page'=>$size]];
    }
}
