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
    /** @var array<string, self> */
    private static array $instances = [];
    private mysqli $conn;
    private string $key;

    /** $key = config section: 'db' (game/site DB) or 'db_funpay' (orders parsed from FunPay). */
    private function __construct(string $key)
    {
        $this->key = $key;
        mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
        $this->conn = new mysqli(
            (string) Config::get($key . '.host'),
            (string) Config::get($key . '.user'),
            (string) Config::get($key . '.pass'),
            (string) Config::get($key . '.name'),
            (int) Config::get($key . '.port', 3306)
        );
        $this->conn->set_charset('utf8mb4');
        $this->run("SET time_zone = ?", [date('P')]);
    }

    public static function get(string $key = 'db'): self
    {
        return self::$instances[$key] ??= new self($key);
    }

    /** Named lock (GET_LOCK) for things no row can be locked for, e.g. "this order id". */
    public function lock(string $name, int $timeout = 5): bool
    {
        return (int) $this->value('SELECT GET_LOCK(?, ?)', [$name, $timeout]) === 1;
    }

    public function unlock(string $name): void
    {
        $this->value('SELECT RELEASE_LOCK(?)', [$name]);
    }

    /** @return array<string, mixed>|null */
    public function one(string $sql, array $params = []): ?array
    {
        if (stripos($sql, 'information_schema.') !== false) {
            return $this->schema($sql, $params)[0] ?? null;
        }
        $stmt = $this->run($sql, $params);
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        return $row ?: null;
    }

    /** @return list<array<string, mixed>> */
    public function all(string $sql, array $params = []): array
    {
        if (stripos($sql, 'information_schema.') !== false) {
            return $this->schema($sql, $params);
        }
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

    /** How long answers about the schema are kept (storage/cache/schema_cache.json). */
    public const SCHEMA_TTL = 300;

    private static ?array $schemaCache = null;
    private static bool $schemaDirty = false;

    /**
     * Questions to information_schema ("does table X / column Y exist yet?", asked by almost every feature on every
     * page so the site works before its SQL file is run) are answered from a small file cache for SCHEMA_TTL seconds
     * instead of the database. bin/update.sh clears storage/cache after running new SQL files; a table added by hand
     * shows up within 5 minutes (or at once after deleting storage/cache/schema_cache.json).
     * @return list<array<string, mixed>>
     */
    private function schema(string $sql, array $params): array
    {
        $file = BASE_PATH . '/storage/cache/schema_cache.json';
        if (self::$schemaCache === null) {
            $c = is_file($file) ? json_decode((string) @file_get_contents($file), true) : null;
            self::$schemaCache = is_array($c) && (int) ($c['at'] ?? 0) > time() - self::SCHEMA_TTL && is_array($c['q'] ?? null)
                ? $c : ['at' => time(), 'q' => []];
        }
        $k = md5($this->key . "\n" . $sql . "\n" . json_encode($params));
        if (!array_key_exists($k, self::$schemaCache['q'])) {
            $stmt = $this->run($sql, $params);
            self::$schemaCache['q'][$k] = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
            $stmt->close();
            if (!self::$schemaDirty) {
                self::$schemaDirty = true;
                register_shutdown_function(static function () use ($file): void {
                    if (is_dir(dirname($file))) {
                        if (@file_put_contents($file, json_encode(self::$schemaCache), LOCK_EX) !== false) {
                            @chmod($file, 0666); // written by cron (root) or by PHP (www): both rewrite it
                        }
                    }
                });
            }
        }
        return self::$schemaCache['q'][$k];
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
