<?php
declare(strict_types=1);
namespace App\Core;

use PDO;
use Throwable;

final class Database
{
    private int $depth = 0;
    public readonly PDO $pdo;
    public function __construct(array $config)
    {
        if ($config['driver'] === 'sqlite') {
            $this->pdo = new PDO('sqlite:' . $config['sqlite_path']);
            $this->pdo->exec('PRAGMA foreign_keys = ON');
            $this->pdo->exec('PRAGMA busy_timeout = 5000');
        } else {
            $this->pdo = new PDO(sprintf('mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4', $config['host'], $config['port'], $config['database']), $config['username'], $config['password'], [PDO::ATTR_EMULATE_PREPARES => false]);
            $this->pdo->exec("SET time_zone = '+00:00'");
            $this->pdo->exec("SET SESSION sql_mode = 'STRICT_TRANS_TABLES,ERROR_FOR_DIVISION_BY_ZERO,NO_ENGINE_SUBSTITUTION'");
        }
        $this->pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $this->pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
    }
    public function run(string $sql, array $params = []): \PDOStatement
    {
        $statement = $this->pdo->prepare($sql);
        $statement->execute($params);
        return $statement;
    }
    public function one(string $sql, array $params = []): ?array
    {
        return $this->run($sql, $params)->fetch() ?: null;
    }
    public function all(string $sql, array $params = []): array
    {
        return $this->run($sql, $params)->fetchAll();
    }
    public function transaction(callable $fn): mixed
    {
        $level = $this->depth;
        if ($level === 0) $this->pdo->beginTransaction();
        else $this->pdo->exec('SAVEPOINT jex_tx_' . $level);
        $this->depth++;
        try {
            $result = $fn();
            if ($level === 0) $this->pdo->commit();
            else $this->pdo->exec('RELEASE SAVEPOINT jex_tx_' . $level);
            return $result;
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                if ($level === 0) $this->pdo->rollBack();
                else { $this->pdo->exec('ROLLBACK TO SAVEPOINT jex_tx_' . $level); $this->pdo->exec('RELEASE SAVEPOINT jex_tx_' . $level); }
            }
            throw $e;
        } finally { $this->depth = $level; }
    }
    public function isMysql(): bool { return $this->pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql'; }
    public static function now(): string { return gmdate('Y-m-d H:i:s'); }
}
