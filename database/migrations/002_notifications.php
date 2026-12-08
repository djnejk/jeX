<?php
declare(strict_types=1);
use App\Core\Database;
return static function(Database $db):void {
    $id=$db->isMysql()?'BIGINT UNSIGNED PRIMARY KEY AUTO_INCREMENT':'INTEGER PRIMARY KEY AUTOINCREMENT';
    $ref=$db->isMysql()?'BIGINT UNSIGNED':'INTEGER';$tail=$db->isMysql()?' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4':'';
    $db->run("CREATE TABLE IF NOT EXISTS notification_jobs (id $id, user_id $ref NOT NULL, channel VARCHAR(30) NOT NULL, type VARCHAR(80) NOT NULL, payload TEXT NOT NULL, dedupe_key VARCHAR(190) NOT NULL UNIQUE, priority INTEGER NOT NULL DEFAULT 0, status VARCHAR(20) NOT NULL DEFAULT 'pending', attempts INTEGER NOT NULL DEFAULT 0, max_attempts INTEGER NOT NULL, available_at DATETIME NOT NULL, lease_token VARCHAR(64) NULL, locked_until DATETIME NULL, created_at DATETIME NOT NULL, finished_at DATETIME NULL, last_error VARCHAR(100) NULL, FOREIGN KEY(user_id) REFERENCES users(id) ON DELETE RESTRICT)$tail");
    $db->run("CREATE TABLE IF NOT EXISTS notification_delivery_attempts (id $id, job_id $ref NOT NULL, attempt INTEGER NOT NULL, result VARCHAR(30) NOT NULL, error_code VARCHAR(100) NULL, created_at DATETIME NOT NULL, FOREIGN KEY(job_id) REFERENCES notification_jobs(id) ON DELETE CASCADE)$tail");
    $db->run("CREATE TABLE IF NOT EXISTS inbox_items (id $id, user_id $ref NOT NULL, event_key VARCHAR(190) NOT NULL, title VARCHAR(190) NOT NULL, body TEXT NOT NULL, target_path VARCHAR(190) NULL, is_read INTEGER NOT NULL DEFAULT 0, status VARCHAR(20) NOT NULL DEFAULT 'open', created_at DATETIME NOT NULL, UNIQUE(user_id,event_key), FOREIGN KEY(user_id) REFERENCES users(id) ON DELETE CASCADE)$tail");
    $db->run("CREATE TABLE IF NOT EXISTS cron_execution_logs (id $id, command VARCHAR(80) NOT NULL, started_at DATETIME NOT NULL, finished_at DATETIME NULL, duration_ms INTEGER NULL, status VARCHAR(20) NOT NULL, error_code VARCHAR(100) NULL)$tail");
    foreach(['idx_queue_available'=>'notification_jobs(status,available_at,priority)','idx_inbox_user'=>'inbox_items(user_id,status,is_read)']as$name=>$target){
        if($db->isMysql()) {if(!$db->one('SELECT INDEX_NAME FROM information_schema.statistics WHERE table_schema=DATABASE() AND table_name=? AND index_name=?',[strstr($target,'(',true),$name]))$db->run("CREATE INDEX $name ON $target");}
        else $db->run("CREATE INDEX IF NOT EXISTS $name ON $target");
    }
};
