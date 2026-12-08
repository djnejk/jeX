<?php
declare(strict_types=1);
use App\Core\Database;

return static function (Database $db): void {
    $id = $db->isMysql() ? 'BIGINT UNSIGNED PRIMARY KEY AUTO_INCREMENT' : 'INTEGER PRIMARY KEY AUTOINCREMENT';
    $ref = $db->isMysql() ? 'BIGINT UNSIGNED' : 'INTEGER';
    $tail = $db->isMysql() ? ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4' : '';
    $add = static function (string $table, string $column, string $definition) use ($db): void {
        $exists = $db->isMysql()
            ? $db->one('SELECT COLUMN_NAME FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name=? AND column_name=?', [$table,$column])
            : array_filter($db->all("PRAGMA table_info($table)"), static fn($c) => $c['name'] === $column);
        if (!$exists) $db->run("ALTER TABLE $table ADD COLUMN $column $definition");
    };
    $add('projects','client_description',"TEXT NOT NULL DEFAULT ''");
    $add('tasks','client_description',"TEXT NOT NULL DEFAULT ''");
    $add('notes','client_visible','INTEGER NOT NULL DEFAULT 0');
    $tables = [
        'client_users' => "client_id $ref NOT NULL, user_id $ref NOT NULL UNIQUE, created_at DATETIME NOT NULL, PRIMARY KEY(client_id,user_id), FOREIGN KEY(client_id) REFERENCES clients(id) ON DELETE RESTRICT, FOREIGN KEY(user_id) REFERENCES users(id) ON DELETE RESTRICT",
        'project_permissions' => "project_id $ref NOT NULL, user_id $ref NOT NULL, view_tasks INTEGER NOT NULL DEFAULT 0, can_comment INTEGER NOT NULL DEFAULT 0, request_task INTEGER NOT NULL DEFAULT 0, created_at DATETIME NOT NULL, PRIMARY KEY(project_id,user_id), FOREIGN KEY(project_id) REFERENCES projects(id) ON DELETE CASCADE, FOREIGN KEY(user_id) REFERENCES users(id) ON DELETE CASCADE",
        'sharing_tokens' => "id $id, project_id $ref NOT NULL, token_hash VARCHAR(64) NOT NULL UNIQUE, expires_at DATETIME NULL, revoked_at DATETIME NULL, created_at DATETIME NOT NULL, FOREIGN KEY(project_id) REFERENCES projects(id) ON DELETE CASCADE",
        'comments' => "id $id, project_id $ref NOT NULL, task_id $ref NULL, author_id $ref NOT NULL, body TEXT NOT NULL, visibility VARCHAR(20) NOT NULL DEFAULT 'internal', created_at DATETIME NOT NULL, updated_at DATETIME NOT NULL, version INTEGER NOT NULL DEFAULT 1, FOREIGN KEY(project_id) REFERENCES projects(id) ON DELETE RESTRICT, FOREIGN KEY(task_id) REFERENCES tasks(id) ON DELETE RESTRICT, FOREIGN KEY(author_id) REFERENCES users(id) ON DELETE RESTRICT",
        'client_requests' => "id $id, project_id $ref NOT NULL, author_id $ref NOT NULL, title VARCHAR(190) NOT NULL, body TEXT NOT NULL, status VARCHAR(20) NOT NULL DEFAULT 'pending', response TEXT NOT NULL, converted_task_id $ref NULL UNIQUE, version INTEGER NOT NULL DEFAULT 1, created_at DATETIME NOT NULL, reviewed_at DATETIME NULL, FOREIGN KEY(project_id) REFERENCES projects(id) ON DELETE RESTRICT, FOREIGN KEY(author_id) REFERENCES users(id) ON DELETE RESTRICT, FOREIGN KEY(converted_task_id) REFERENCES tasks(id) ON DELETE RESTRICT",
    ];
    foreach ($tables as $table => $columns) $db->run("CREATE TABLE IF NOT EXISTS $table ($columns)$tail");
    foreach (['idx_comments_project'=>'comments(project_id,visibility,created_at)','idx_requests_project'=>'client_requests(project_id,status)','idx_shares_project'=>'sharing_tokens(project_id,revoked_at)'] as $name=>$target) {
        if ($db->isMysql()) {
            if (!$db->one('SELECT INDEX_NAME FROM information_schema.statistics WHERE table_schema=DATABASE() AND table_name=? AND index_name=?',[strstr($target,'(',true),$name])) $db->run("CREATE INDEX $name ON $target");
        } else $db->run("CREATE INDEX IF NOT EXISTS $name ON $target");
    }
};
