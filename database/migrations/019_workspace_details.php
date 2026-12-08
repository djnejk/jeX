<?php
declare(strict_types=1);
use App\Core\Database;
return static function(Database $db):void {
    foreach(['projects'=>['summary'=>"VARCHAR(500) NOT NULL DEFAULT ''",'icon'=>"VARCHAR(30) NOT NULL DEFAULT 'projects'"],'clients'=>['vat_payer'=>'INTEGER NOT NULL DEFAULT 0']]as$table=>$fields)foreach($fields as$name=>$type){
        $exists=$db->isMysql()?$db->one('SELECT COLUMN_NAME FROM information_schema.columns WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=? AND COLUMN_NAME=?',[$table,$name]):array_filter($db->all("PRAGMA table_info($table)"),fn($r)=>$r['name']===$name);
        if(!$exists)$db->run("ALTER TABLE $table ADD COLUMN $name $type");
    }
    foreach(['idx_activity_entity'=>'activity_logs(owner_id,entity_type,entity_id,id)','idx_audit_entity'=>'audit_logs(user_id,entity_type,entity_id,id)']as$name=>$target){
        if($db->isMysql()){if(!$db->one('SELECT INDEX_NAME FROM information_schema.statistics WHERE table_schema=DATABASE() AND table_name=? AND index_name=?',[strstr($target,'(',true),$name]))$db->run("CREATE INDEX $name ON $target");}
        else $db->run("CREATE INDEX IF NOT EXISTS $name ON $target");
    }
};
