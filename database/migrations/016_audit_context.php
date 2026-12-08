<?php
declare(strict_types=1);
use App\Core\Database;
return static function(Database $db):void {
    $fields=['entity_type'=>'VARCHAR(40) NULL','entity_id'=>($db->isMysql()?'BIGINT UNSIGNED':'INTEGER').' NULL','context'=>'TEXT NULL'];
    foreach($fields as$name=>$type){$exists=$db->isMysql()?$db->one('SELECT COLUMN_NAME FROM information_schema.columns WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=? AND COLUMN_NAME=?',['audit_logs',$name]):array_filter($db->all('PRAGMA table_info(audit_logs)'),fn($r)=>$r['name']===$name);if(!$exists)$db->run("ALTER TABLE audit_logs ADD COLUMN $name $type");}
    foreach(['idx_audit_user_created'=>'audit_logs(user_id,created_at,id)','idx_activity_owner_created'=>'activity_logs(owner_id,created_at,id)']as$name=>$target){if($db->isMysql()){if(!$db->one('SELECT INDEX_NAME FROM information_schema.statistics WHERE table_schema=DATABASE() AND table_name=? AND index_name=?',[strstr($target,'(',true),$name]))$db->run("CREATE INDEX $name ON $target");}else $db->run("CREATE INDEX IF NOT EXISTS $name ON $target");}
};
