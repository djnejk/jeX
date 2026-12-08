<?php
declare(strict_types=1);
use App\Core\Database;
return static function(Database $db):void {
    $id=$db->isMysql()?'BIGINT UNSIGNED PRIMARY KEY AUTO_INCREMENT':'INTEGER PRIMARY KEY AUTOINCREMENT';$ref=$db->isMysql()?'BIGINT UNSIGNED':'INTEGER';$tail=$db->isMysql()?' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4':'';
    $db->run("CREATE TABLE IF NOT EXISTS invoice_corrections(id $id,invoice_id $ref NOT NULL UNIQUE,owner_id $ref NOT NULL,number VARCHAR(120) NOT NULL,reason TEXT NOT NULL,reason_date DATE NOT NULL,issue_date DATE NOT NULL,currency VARCHAR(3) NOT NULL,total_minor BIGINT NOT NULL,snapshot TEXT NOT NULL,snapshot_hash VARCHAR(64) NOT NULL,pdf_key VARCHAR(48) NOT NULL,pdf_hash VARCHAR(64) NOT NULL,request_key VARCHAR(64) NOT NULL,created_at DATETIME NOT NULL,UNIQUE(owner_id,number),UNIQUE(owner_id,request_key),FOREIGN KEY(invoice_id) REFERENCES invoices(id) ON DELETE RESTRICT,FOREIGN KEY(owner_id) REFERENCES users(id) ON DELETE RESTRICT)$tail");
};
