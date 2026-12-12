<?php

declare(strict_types=1);

namespace Xoops\Seeder\Xoops;

use mysqli;
use mysqli_result;
use RuntimeException;

final readonly class Database
{
    public mysqli $connection;
    public string $prefix;
    private bool $fold;

    public function __construct(\XoopsMySQLDatabase $db)
    {
        $this->connection = $db->conn;
        $this->fold = (int) $this->rows('SELECT @@lower_case_table_names AS mode')[0]['mode'] !== 0;
        $this->prefix = $this->canonical($db->prefix());
        if (!preg_match('/^[a-zA-Z0-9_]+$/D', $this->prefix)) {
            throw new RuntimeException('Unsupported database prefix.');
        }
    }

    public function canonical(string $identifier): string
    {
        return $this->fold ? strtolower($identifier) : $identifier;
    }

    public function table(string $name): string
    {
        if (!preg_match('/^[a-zA-Z0-9_]+$/D', $name) || strlen($this->prefix . '_' . $name) > 64) {
            throw new RuntimeException('Invalid table name.');
        }
        return "`{$this->prefix}_{$name}`";
    }

    /**
     * @param list<mixed> $params
     * @return list<array<string,mixed>>
     */
    public function rows(string $sql, array $params = []): array
    {
        $result = $this->query($sql, $params);
        if (!($result instanceof mysqli_result)) {
            throw new RuntimeException('Database read failed: ' . $this->connection->errno);
        }
        return $result->fetch_all(MYSQLI_ASSOC);
    }

    /** @param list<mixed> $params */
    public function write(string $sql, array $params = []): void
    {
        if ($this->query($sql, $params) !== true) {
            throw new RuntimeException('Database write failed: ' . $this->connection->errno);
        }
    }

    /** @param list<mixed> $params */
    private function query(string $sql, array $params): mysqli_result|bool
    {
        try {
            return $this->connection->execute_query($sql, $params);
        } catch (\mysqli_sql_exception $error) {
            throw new RuntimeException('Database operation failed, code ' . $error->getCode(), previous: $error);
        }
    }

    public function schemaFilter(bool $table = false): string
    {
        $schema = $this->fold ? 'LOWER(TABLE_SCHEMA)' : 'TABLE_SCHEMA';
        $current = $this->fold ? 'LOWER(DATABASE())' : 'DATABASE()';
        $name = $this->fold ? 'LOWER(TABLE_NAME)' : 'TABLE_NAME';
        return "CAST($schema AS BINARY) = CAST($current AS BINARY)"
            . ($table ? " AND CAST($name AS BINARY) = CAST(? AS BINARY)" : '');
    }

    /** @return array<string,string> */
    public function engines(): array
    {
        $sql = 'SELECT TABLE_NAME, ENGINE FROM information_schema.TABLES'
            . ' WHERE ' . $this->schemaFilter();
        $rows = $this->rows($sql);
        $engines = [];
        foreach ($rows as $row) {
            $engines[$this->canonical($row['TABLE_NAME'])] = $row['ENGINE'] ?? '';
        }
        return $engines;
    }
}
