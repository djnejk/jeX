<?php
declare(strict_types=1);

use App\Core\Database;

return static function (Database $db): void {
    $id = $db->isMysql() ? 'BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY' : 'INTEGER PRIMARY KEY AUTOINCREMENT';
    $ref = $db->isMysql() ? 'BIGINT UNSIGNED' : 'INTEGER';
    $tail = $db->isMysql() ? ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4' : '';
    $db->run("CREATE TABLE IF NOT EXISTS vehicle_plates (
        id $id, owner_id $ref NOT NULL, label VARCHAR(100) NOT NULL,
        registration VARCHAR(24) NOT NULL, photo_file_id $ref NULL, created_at DATETIME NOT NULL,
        CONSTRAINT vehicle_plates_owner_fk FOREIGN KEY (owner_id) REFERENCES users(id) ON DELETE CASCADE
    )$tail");
};
