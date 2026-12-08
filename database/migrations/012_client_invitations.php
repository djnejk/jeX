<?php
declare(strict_types=1);
use App\Core\Database;
return static function(Database $db):void {
    $id=$db->isMysql()?'BIGINT UNSIGNED PRIMARY KEY AUTO_INCREMENT':'INTEGER PRIMARY KEY AUTOINCREMENT';$ref=$db->isMysql()?'BIGINT UNSIGNED':'INTEGER';$tail=$db->isMysql()?' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4':'';
    $exists=$db->isMysql()?$db->one('SELECT COLUMN_NAME FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name=? AND column_name=?',['client_users','onboarding_status']):array_filter($db->all('PRAGMA table_info(client_users)'),fn($c)=>$c['name']==='onboarding_status');
    if(!$exists)$db->run("ALTER TABLE client_users ADD COLUMN onboarding_status VARCHAR(20) NOT NULL DEFAULT 'active'");
    $db->run("CREATE TABLE IF NOT EXISTS client_invitations(id $id,client_id $ref NOT NULL,user_id $ref NOT NULL,owner_id $ref NOT NULL,token_hash VARCHAR(64) NOT NULL UNIQUE,email VARCHAR(190) NOT NULL,delivery VARCHAR(20) NOT NULL,expires_at DATETIME NOT NULL,used_at DATETIME NULL,revoked_at DATETIME NULL,job_id $ref NULL,created_at DATETIME NOT NULL,FOREIGN KEY(client_id) REFERENCES clients(id) ON DELETE RESTRICT,FOREIGN KEY(user_id) REFERENCES users(id) ON DELETE RESTRICT,FOREIGN KEY(owner_id) REFERENCES users(id) ON DELETE RESTRICT,FOREIGN KEY(job_id) REFERENCES notification_jobs(id) ON DELETE SET NULL)$tail");
    if($db->isMysql()){if(!$db->one('SELECT INDEX_NAME FROM information_schema.statistics WHERE table_schema=DATABASE() AND table_name=? AND index_name=?',['client_invitations','idx_invitation_user']))$db->run('CREATE INDEX idx_invitation_user ON client_invitations(user_id,used_at,revoked_at)');}
    else $db->run('CREATE INDEX IF NOT EXISTS idx_invitation_user ON client_invitations(user_id,used_at,revoked_at)');
};
