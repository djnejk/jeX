<?php
declare(strict_types=1);
use App\Core\Database;
return static function(Database $db):void {
    foreach(['project_permissions'=>['view_finance','view_invoices'],'client_users'=>['invoice_access']]as$table=>$columns)foreach($columns as$column){
        $exists=$db->isMysql()?$db->one('SELECT COLUMN_NAME FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name=? AND column_name=?',[$table,$column]):array_filter($db->all("PRAGMA table_info($table)"),static fn($r)=>$r['name']===$column);
        if(!$exists)$db->run("ALTER TABLE $table ADD COLUMN $column INTEGER NOT NULL DEFAULT 0");
    }
};
