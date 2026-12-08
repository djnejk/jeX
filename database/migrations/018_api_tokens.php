<?php
declare(strict_types=1);
use App\Core\Database;
return static function(Database $db):void {
    $id=$db->isMysql()?'BIGINT UNSIGNED PRIMARY KEY AUTO_INCREMENT':'INTEGER PRIMARY KEY AUTOINCREMENT';$ref=$db->isMysql()?'BIGINT UNSIGNED':'INTEGER';$tail=$db->isMysql()?' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4':'';
    $db->run("CREATE TABLE IF NOT EXISTS api_tokens(id $id,user_id $ref NOT NULL,name VARCHAR(80) NOT NULL,token_hash VARCHAR(64) NOT NULL UNIQUE,session_version INTEGER NOT NULL,expires_at DATETIME NOT NULL,created_at DATETIME NOT NULL,last_used_at DATETIME NULL,revoked_at DATETIME NULL,FOREIGN KEY(user_id) REFERENCES users(id) ON DELETE CASCADE)$tail");
};
