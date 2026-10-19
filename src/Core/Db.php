<?php
declare(strict_types=1);

namespace Sam\Core;

use mysqli;
use mysqli_stmt;

/**
 * Thin mysqli wrapper. Every query goes through a prepared statement;
 * there is deliberately no way to run a query with values glued into SQL.
 */
final class Db
{
    private static ?self $instance = null;
    private mysqli $conn;

    private function __construct()
    {
        mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
        $this->conn = new mysqli(
            (string) Config::get('db.host'),
            (string) Config::get('db.user'),
            (string) Config::get('db.pass'),
            (string) Config::get('db.name'),
            (int) Config::get('db.port', 3306)
        );
        $this->conn->set_charset('utf8mb4');
        $this->run("SET time_zone = ?", [date('P')]);
    }

    public static function get(): self
    {
        return self::$instance ??= new self();
    }

    /** @return array<string, mixed>|null */
    public function one(string $sql, array $params = []): ?array
    {
        $stmt = $this->run($sql, $params);
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        return $row ?: null;
    }

    /** @return list<array<string, mixed>> */
    public function all(string $sql, array $params = []): array
    {
        $stmt = $this->run($sql, $params);
        $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();
        return $rows;
    }

    public function value(string $sql, array $params = []): mixed
    {
        $row = $this->one($sql, $params);
        return $row === null ? null : reset($row);
    }

    /** Runs INSERT/UPDATE/DELETE and returns the number of affected rows. */
    public function exec(string $sql, array $params = []): int
    {
        $stmt = $this->run($sql, $params);
        $affected = $stmt->affected_rows;
        $stmt->close();
        return $affected;
    }

    public function lastId(): int
    {
        return (int) $this->conn->insert_id;
    }

    /**
     * @template T
     * @param callable(self): T $fn
     * @return T
     */
    public function transaction(callable $fn): mixed
    {
        $this->conn->begin_transaction();
        try {
            $result = $fn($this);
            $this->conn->commit();
            return $result;
        } catch (\Throwable $e) {
            $this->conn->rollback();
            throw $e;
        }
    }

    private function run(string $sql, array $params): mysqli_stmt
    {
        $stmt = $this->conn->prepare($sql);
        if ($params) {
            $types = '';
            $values = [];
            foreach ($params as $p) {
                $types .= match (true) {
                    is_int($p), is_bool($p) => 'i',
                    is_float($p) => 'd',
                    default => 's',
                };
                $values[] = is_bool($p) ? (int) $p : $p;
            }
            $stmt->bind_param($types, ...$values);
        }
        $stmt->execute();
        return $stmt;
    }
}
