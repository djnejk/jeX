<?php
declare(strict_types=1);
use App\Core\Database;
return static function(Database $db):void {
    $id=$db->isMysql()?'BIGINT UNSIGNED PRIMARY KEY AUTO_INCREMENT':'INTEGER PRIMARY KEY AUTOINCREMENT';
    $ref=$db->isMysql()?'BIGINT UNSIGNED':'INTEGER';$tail=$db->isMysql()?' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4':'';
    $db->run("CREATE TABLE IF NOT EXISTS tags (id $id, owner_id $ref NOT NULL, title VARCHAR(60) NOT NULL, UNIQUE(owner_id,title), FOREIGN KEY(owner_id) REFERENCES users(id) ON DELETE CASCADE)$tail");
    foreach(['task'=>'tasks','note'=>'notes','project'=>'projects']as$type=>$table)$db->run("CREATE TABLE IF NOT EXISTS {$type}_tags ({$type}_id $ref NOT NULL, tag_id $ref NOT NULL, PRIMARY KEY({$type}_id,tag_id), FOREIGN KEY({$type}_id) REFERENCES $table(id) ON DELETE CASCADE, FOREIGN KEY(tag_id) REFERENCES tags(id) ON DELETE CASCADE)$tail");
    if($db->isMysql()) {
        if(!$db->one("SELECT INDEX_NAME FROM information_schema.statistics WHERE table_schema=DATABASE() AND table_name='note_categories' AND index_name='uq_category_title'"))$db->run('CREATE UNIQUE INDEX uq_category_title ON note_categories(owner_id,title)');
    }else $db->run('CREATE UNIQUE INDEX IF NOT EXISTS uq_category_title ON note_categories(owner_id,title)');
};
