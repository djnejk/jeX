<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit(1);
require dirname(__DIR__).'/vendor/autoload.php';
$root=dirname(__DIR__);$path=$root.'/storage/e2e.sqlite';if(!is_file($path))throw new RuntimeException('Run E2E setup first.');
$db=new App\Core\Database(['driver'=>'sqlite','sqlite_path'=>$path]);$owner=$db->one("SELECT id FROM users WHERE role='owner' ORDER BY id LIMIT 1");
$last=$db->transaction(function()use($db,$owner){for($n=0;$n<510;$n++)$db->run('INSERT INTO projects(owner_id,title,description,created_at,updated_at) VALUES(?,?,?,?,?)',[$owner['id'],'ZZZ lookup fixture '.str_pad((string)$n,4,'0',STR_PAD_LEFT),'',App\Core\Database::now(),App\Core\Database::now()]);return (int)$db->pdo->lastInsertId();});
echo json_encode(['id'=>$last,'title'=>'ZZZ lookup fixture 0509'],JSON_THROW_ON_ERROR);
