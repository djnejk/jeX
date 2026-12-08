<?php
declare(strict_types=1);
use App\Core\Database;
return static function(Database $db):void {
    $id=$db->isMysql()?'BIGINT UNSIGNED PRIMARY KEY AUTO_INCREMENT':'INTEGER PRIMARY KEY AUTOINCREMENT';$ref=$db->isMysql()?'BIGINT UNSIGNED':'INTEGER';$tail=$db->isMysql()?' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4':'';
    $db->run("CREATE TABLE IF NOT EXISTS calendar_events(id $id,owner_id $ref NOT NULL,title VARCHAR(190) NOT NULL,description TEXT NOT NULL,project_id $ref NULL,subject_id $ref NULL,all_day INTEGER NOT NULL DEFAULT 1,starts_on DATE NULL,ends_on DATE NULL,starts_at DATETIME NULL,ends_at DATETIME NULL,status VARCHAR(20) NOT NULL DEFAULT 'active',version INTEGER NOT NULL DEFAULT 1,created_at DATETIME NOT NULL,updated_at DATETIME NOT NULL,FOREIGN KEY(owner_id) REFERENCES users(id) ON DELETE RESTRICT,FOREIGN KEY(project_id) REFERENCES projects(id) ON DELETE RESTRICT,FOREIGN KEY(subject_id) REFERENCES subjects(id) ON DELETE RESTRICT)$tail");
    $db->run("CREATE TABLE IF NOT EXISTS calendar_feeds(id $id,owner_id $ref NOT NULL,title VARCHAR(190) NOT NULL,sources TEXT NOT NULL,token_hash VARCHAR(64) NOT NULL UNIQUE,revoked_at DATETIME NULL,created_at DATETIME NOT NULL,FOREIGN KEY(owner_id) REFERENCES users(id) ON DELETE RESTRICT)$tail");
    foreach(['idx_events_owner_date'=>'calendar_events(owner_id,starts_on)','idx_events_owner_time'=>'calendar_events(owner_id,starts_at)']as$name=>$target){if($db->isMysql()){if(!$db->one('SELECT INDEX_NAME FROM information_schema.statistics WHERE table_schema=DATABASE() AND table_name=? AND index_name=?',[strstr($target,'(',true),$name]))$db->run("CREATE INDEX $name ON $target");}else $db->run("CREATE INDEX IF NOT EXISTS $name ON $target");}
};
