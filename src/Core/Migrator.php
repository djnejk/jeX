<?php
declare(strict_types=1);
namespace App\Core;

final class Migrator
{
    public function __construct(private Database $db, private string $path) {}
    public function migrate(): array
    {
        $mysql = $this->db->isMysql();
        if ($mysql && (int)$this->db->run("SELECT GET_LOCK('jex_migrations', 10)")->fetchColumn() !== 1) throw new \RuntimeException('Migration lock unavailable.');
        try {
            $this->db->run('CREATE TABLE IF NOT EXISTS database_migrations (version VARCHAR(100) PRIMARY KEY, checksum VARCHAR(64) NOT NULL, applied_at DATETIME NOT NULL)' . ($mysql ? ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4' : ''));
            $applied = [];
            foreach (glob($this->path . '/*.php') as $file) {
                $version = basename($file, '.php');
                $checksum = hash_file('sha256', $file);
                $existing = $this->db->one('SELECT * FROM database_migrations WHERE version = ?', [$version]);
                if ($existing) {
                    if (!hash_equals($existing['checksum'], $checksum)) throw new \RuntimeException('Applied migration was changed: ' . $version);
                    continue;
                }
                $migration = require $file;
                // MySQL DDL commits implicitly: each statement must be restartable.
                $migration($this->db);
                $this->db->run('INSERT INTO database_migrations (version,checksum,applied_at) VALUES (?,?,?)', [$version, $checksum, Database::now()]);
                $applied[] = $version;
            }
            return $applied;
        } finally { if ($mysql) $this->db->run("SELECT RELEASE_LOCK('jex_migrations')"); }
    }
}
