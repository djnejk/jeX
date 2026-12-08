<?php
declare(strict_types=1);
use App\Core\Database;
return static function(Database $db):void {
    $id=$db->isMysql()?'BIGINT UNSIGNED PRIMARY KEY AUTO_INCREMENT':'INTEGER PRIMARY KEY AUTOINCREMENT';$ref=$db->isMysql()?'BIGINT UNSIGNED':'INTEGER';$tail=$db->isMysql()?' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4':'';
    $db->run("CREATE TABLE IF NOT EXISTS operational_alerts(id $id,owner_id $ref NOT NULL,alert_key VARCHAR(100) NOT NULL,title VARCHAR(190) NOT NULL,body TEXT NOT NULL,active INTEGER NOT NULL DEFAULT 1,generation INTEGER NOT NULL DEFAULT 1,opened_at DATETIME NOT NULL,observed_at DATETIME NOT NULL,resolved_at DATETIME NULL,UNIQUE(owner_id,alert_key),FOREIGN KEY(owner_id) REFERENCES users(id) ON DELETE RESTRICT)$tail");
};
