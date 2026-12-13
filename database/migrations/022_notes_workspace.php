<?php
declare(strict_types=1);

use App\Core\Database;

return static function (Database $db): void {
    $id = $db->isMysql() ? 'BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY' : 'INTEGER PRIMARY KEY AUTOINCREMENT';
    $ref = $db->isMysql() ? 'BIGINT UNSIGNED' : 'INTEGER';
    $tail = $db->isMysql() ? ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4' : '';
    $db->run("CREATE TABLE IF NOT EXISTS note_folders (
        id $id, owner_id $ref NOT NULL, name VARCHAR(120) NOT NULL,
        UNIQUE (id, owner_id), UNIQUE (owner_id, name),
        FOREIGN KEY (owner_id) REFERENCES users(id) ON DELETE CASCADE
    )$tail");
    $db->run("CREATE TABLE IF NOT EXISTS notes (
        id $id, owner_id $ref NOT NULL, folder_id $ref NULL,
        title VARCHAR(190) NOT NULL, body TEXT NOT NULL, kind VARCHAR(16) NOT NULL,
        updated_at DATETIME NOT NULL,
        CHECK (kind IN ('note', 'thought')),
        CHECK (kind <> 'thought' OR folder_id IS NULL),
        FOREIGN KEY (owner_id) REFERENCES users(id) ON DELETE CASCADE,
        FOREIGN KEY (folder_id, owner_id) REFERENCES note_folders(id, owner_id) ON DELETE RESTRICT
    )$tail");
};
