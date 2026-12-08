<?php
declare(strict_types=1);
use App\Core\Database;
return static function(Database $db):void {
    $id=$db->isMysql()?'BIGINT UNSIGNED PRIMARY KEY AUTO_INCREMENT':'INTEGER PRIMARY KEY AUTOINCREMENT';
    $ref=$db->isMysql()?'BIGINT UNSIGNED':'INTEGER';$tail=$db->isMysql()?' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4':'';
    $db->run("CREATE TABLE IF NOT EXISTS task_reminders(id $id,task_id $ref NOT NULL,owner_id $ref NOT NULL,kind VARCHAR(20) NOT NULL,offset_minutes INTEGER NULL,absolute_at DATETIME NULL,scheduled_at DATETIME NULL,email_enabled INTEGER NOT NULL DEFAULT 0,push_enabled INTEGER NOT NULL DEFAULT 0,enabled INTEGER NOT NULL DEFAULT 1,status VARCHAR(20) NOT NULL,generation INTEGER NOT NULL DEFAULT 1,version INTEGER NOT NULL DEFAULT 1,dispatched_at DATETIME NULL,created_at DATETIME NOT NULL,updated_at DATETIME NOT NULL,FOREIGN KEY(task_id) REFERENCES tasks(id) ON DELETE CASCADE,FOREIGN KEY(owner_id) REFERENCES users(id) ON DELETE RESTRICT)$tail");
    $db->run("CREATE TABLE IF NOT EXISTS task_reminder_jobs(job_id $ref PRIMARY KEY,reminder_id $ref NOT NULL,generation INTEGER NOT NULL,FOREIGN KEY(job_id) REFERENCES notification_jobs(id) ON DELETE CASCADE,FOREIGN KEY(reminder_id) REFERENCES task_reminders(id) ON DELETE CASCADE)$tail");
    foreach(['idx_reminders_due'=>'task_reminders(status,scheduled_at)','idx_reminders_task'=>'task_reminders(task_id,owner_id)']as$name=>$target){
        if($db->isMysql()){if(!$db->one('SELECT INDEX_NAME FROM information_schema.statistics WHERE table_schema=DATABASE() AND table_name=? AND index_name=?',[strstr($target,'(',true),$name]))$db->run("CREATE INDEX $name ON $target");}
        else $db->run("CREATE INDEX IF NOT EXISTS $name ON $target");
    }
};
