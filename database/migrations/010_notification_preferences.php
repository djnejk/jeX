<?php
declare(strict_types=1);
use App\Core\Database;
return static function(Database $db):void {
    $ref=$db->isMysql()?'BIGINT UNSIGNED':'INTEGER';$tail=$db->isMysql()?' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4':'';
    $db->run("CREATE TABLE IF NOT EXISTS notification_preferences(user_id $ref NOT NULL,event_type VARCHAR(60) NOT NULL,inbox_enabled INTEGER NOT NULL,email_enabled INTEGER NOT NULL,push_enabled INTEGER NOT NULL,version INTEGER NOT NULL DEFAULT 1,updated_at DATETIME NOT NULL,PRIMARY KEY(user_id,event_type),FOREIGN KEY(user_id) REFERENCES users(id) ON DELETE CASCADE)$tail");
};
