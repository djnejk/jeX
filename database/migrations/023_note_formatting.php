<?php
declare(strict_types=1);

use App\Core\Database;

return static function (Database $db): void {
    $hasColumn = $db->isMysql()
        ? $db->one("SHOW COLUMNS FROM notes LIKE 'body_html'") !== null
        : in_array('body_html', array_column($db->all('PRAGMA table_info(notes)'), 'name'), true);
    if (!$hasColumn) {
        $db->run('ALTER TABLE notes ADD COLUMN body_html TEXT NULL');
    }
};
