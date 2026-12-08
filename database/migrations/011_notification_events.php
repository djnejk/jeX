<?php
declare(strict_types=1);
use App\Core\Database;
return static function(Database $db):void {
    $ref=$db->isMysql()?'BIGINT UNSIGNED':'INTEGER';$tail=$db->isMysql()?' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4':'';
    $db->run("CREATE TABLE IF NOT EXISTS notification_events(user_id $ref NOT NULL,event_key VARCHAR(190) NOT NULL,event_type VARCHAR(60) NOT NULL,created_at DATETIME NOT NULL,PRIMARY KEY(user_id,event_key),FOREIGN KEY(user_id) REFERENCES users(id) ON DELETE CASCADE)$tail");
};
