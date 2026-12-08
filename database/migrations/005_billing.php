<?php
declare(strict_types=1);
use App\Core\Database;
return static function(Database $db):void {
    $id=$db->isMysql()?'BIGINT UNSIGNED PRIMARY KEY AUTO_INCREMENT':'INTEGER PRIMARY KEY AUTOINCREMENT';
    $ref=$db->isMysql()?'BIGINT UNSIGNED':'INTEGER';$tail=$db->isMysql()?' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4':'';
    $tables=[
        'invoice_number_sequences'=>"owner_id $ref NOT NULL, sequence_year INTEGER NOT NULL, next_number INTEGER NOT NULL DEFAULT 1, PRIMARY KEY(owner_id,sequence_year), FOREIGN KEY(owner_id) REFERENCES users(id) ON DELETE RESTRICT",
        'invoices'=>"id $id, owner_id $ref NOT NULL, client_id $ref NULL, project_id $ref NULL, number VARCHAR(60) NULL, state VARCHAR(20) NOT NULL DEFAULT 'draft', issue_date DATE NOT NULL, due_date DATE NOT NULL, taxable_date DATE NULL, currency VARCHAR(3) NOT NULL, supplier_snapshot TEXT NOT NULL, customer_snapshot TEXT NOT NULL, billing_snapshot TEXT NOT NULL, subtotal_minor BIGINT NOT NULL, tax_minor BIGINT NOT NULL, total_minor BIGINT NOT NULL, issued_snapshot TEXT NULL, snapshot_hash VARCHAR(64) NULL, pdf_key VARCHAR(64) NULL, pdf_hash VARCHAR(64) NULL, void_reason TEXT NULL, version INTEGER NOT NULL DEFAULT 1, created_at DATETIME NOT NULL, updated_at DATETIME NOT NULL, issued_at DATETIME NULL, UNIQUE(owner_id,number), FOREIGN KEY(owner_id) REFERENCES users(id) ON DELETE RESTRICT, FOREIGN KEY(client_id) REFERENCES clients(id) ON DELETE RESTRICT, FOREIGN KEY(project_id) REFERENCES projects(id) ON DELETE RESTRICT",
        'invoice_items'=>"id $id, invoice_id $ref NOT NULL, position INTEGER NOT NULL, title VARCHAR(500) NOT NULL, quantity_milli BIGINT NOT NULL, unit VARCHAR(30) NOT NULL, unit_price_minor BIGINT NOT NULL, discount_bp INTEGER NOT NULL, vat_bp INTEGER NOT NULL, base_minor BIGINT NOT NULL, tax_minor BIGINT NOT NULL, total_minor BIGINT NOT NULL, FOREIGN KEY(invoice_id) REFERENCES invoices(id) ON DELETE CASCADE",
        'invoice_payments'=>"id $id, invoice_id $ref NOT NULL, owner_id $ref NOT NULL, amount_minor BIGINT NOT NULL, paid_on DATE NOT NULL, method VARCHAR(30) NOT NULL, note TEXT NOT NULL, idempotency_key VARCHAR(64) NOT NULL, reversed_at DATETIME NULL, reversal_reason TEXT NULL, created_at DATETIME NOT NULL, UNIQUE(owner_id,idempotency_key), FOREIGN KEY(invoice_id) REFERENCES invoices(id) ON DELETE RESTRICT, FOREIGN KEY(owner_id) REFERENCES users(id) ON DELETE RESTRICT",
    ];
    foreach($tables as$table=>$columns)$db->run("CREATE TABLE IF NOT EXISTS $table ($columns)$tail");
    foreach(['idx_invoices_due'=>'invoices(owner_id,state,due_date)','idx_invoices_project'=>'invoices(project_id,state)','idx_payments_invoice'=>'invoice_payments(invoice_id,reversed_at)','idx_comments_author'=>'comments(author_id,created_at)','idx_requests_author'=>'client_requests(author_id,created_at)']as$name=>$target){
        if($db->isMysql()){if(!$db->one('SELECT INDEX_NAME FROM information_schema.statistics WHERE table_schema=DATABASE() AND table_name=? AND index_name=?',[strstr($target,'(',true),$name]))$db->run("CREATE INDEX $name ON $target");}
        else $db->run("CREATE INDEX IF NOT EXISTS $name ON $target");
    }
};
