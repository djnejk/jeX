<?php
declare(strict_types=1);
use App\Core\Database;
return static function(Database $db):void {
    foreach(['idx_tasks_owner_due_at'=>'tasks(owner_id,status,due_at)','idx_comments_project_created'=>'comments(project_id,created_at)','idx_projects_owner_due'=>'projects(owner_id,type,status,due_date)']as$name=>$target){
        if($db->isMysql()){if(!$db->one('SELECT INDEX_NAME FROM information_schema.statistics WHERE table_schema=DATABASE() AND table_name=? AND index_name=?',[strstr($target,'(',true),$name]))$db->run("CREATE INDEX $name ON $target");}
        else $db->run("CREATE INDEX IF NOT EXISTS $name ON $target");
    }
};
