<?php

declare(strict_types=1);

namespace Xoops\Seeder\Xoops;

use RuntimeException;

/** Per-table metadata. Validation still runs for every payload. */
final class RowSchema
{
    /** @var array<string,array<string,mixed>> */
    private array $columns;
    /** @var list<string> */
    private array $required = [];
    private string $select;
    private string $delete;
    /** @var list<int|string> */
    private array $guardParams = [];

    public function __construct(
        private readonly Database $db,
        private readonly string $table,
        public readonly Target $target,
    ) {
        $rows = $db->rows(
            'SELECT COLUMN_NAME, COLUMN_KEY, CHARACTER_MAXIMUM_LENGTH, CHARACTER_OCTET_LENGTH,
                IS_NULLABLE, COLUMN_DEFAULT, EXTRA, DATA_TYPE, CHARACTER_SET_NAME FROM information_schema.COLUMNS
                WHERE ' . $db->schemaFilter(true) . ' ORDER BY ORDINAL_POSITION',
            [trim($table, '`')],
        );
        $this->columns = array_column($rows, null, 'COLUMN_NAME');
        $keys = array_keys(array_filter($this->columns, static fn ($col) => $col['COLUMN_KEY'] === 'PRI'));
        if (
            $keys !== [$target->primary] || !in_array(
                $this->columns[$target->primary]['DATA_TYPE'],
                ['tinyint', 'smallint', 'mediumint', 'int', 'bigint'],
                true,
            )
        ) {
            throw new RuntimeException("Missing table or incompatible primary key in $table.");
        }
        $fields = $terms = [];
        foreach ($this->columns as $name => $column) {
            if ($column['IS_NULLABLE'] === 'NO' && $column['COLUMN_DEFAULT'] === null && $column['EXTRA'] === '') {
                $this->required[] = $name;
            }
            $field = '`' . str_replace('`', '``', $name) . '`';
            if (in_array($column['DATA_TYPE'], ['float', 'double'], true)) {
                // Promote FLOAT on the server before mysqli can round it for display.
                $fields[] = "$field + 0e0 AS $field";
                $terms[] = "($field + 0e0) <=> (? + 0e0)";
            } else {
                // Read text as stored, before the server transcodes it into the connection charset.
                $fields[] = $column['CHARACTER_SET_NAME'] === null ? $field : "CAST($field AS BINARY) AS $field";
                $terms[] = "CAST($field AS BINARY) <=> CAST(? AS BINARY)";
            }
        }
        $where = " WHERE `$target->primary` = ?";
        $this->select = 'SELECT ' . implode(',', $fields) . " FROM $table$where";
        $this->delete = "DELETE FROM $table$where AND " . implode(' AND ', $terms);
    }

    /** @param array<string,int|string> $values */
    public function validate(array $values): void
    {
        if ($this->target->validate !== null) {
            ($this->target->validate)($values);
        }
        foreach ($this->required as $field) {
            if (!isset($values[$field])) {
                throw new RuntimeException("Required field $this->table.$field needs a site-specific adapter.");
            }
        }
        foreach ($values as $field => $value) {
            $column = $this->columns[$field] ?? throw new RuntimeException("Missing column $this->table.$field.");
            if (
                is_string($value) && $column['CHARACTER_MAXIMUM_LENGTH'] !== null
                && (mb_strlen($value, 'UTF-8') > $column['CHARACTER_MAXIMUM_LENGTH']
                || strlen($value) > $column['CHARACTER_OCTET_LENGTH'])
            ) {
                throw new RuntimeException("Value exceeds the capacity of $this->table.$field.");
            }
        }
    }

    /** @return array<string,mixed>|null */
    public function snapshot(int $id): ?array
    {
        return $this->db->rows($this->select, [$id])[0] ?? null;
    }

    /** @param array<string,mixed> $row */
    public static function fingerprint(array $row): string
    {
        ksort($row);
        foreach ($row as $key => $value) {
            if (is_float($value)) {
                $row[$key] = pack('E', $value);
            }
        }
        return hash('sha256', serialize($row));
    }

    /** @param list<int|string> $params */
    public function guardDeletion(string $condition, array $params): void
    {
        $this->delete .= " AND $condition";
        array_push($this->guardParams, ...$params);
    }

    /** @param array<string,mixed> $row */
    public function deleteExact(array $row): void
    {
        $params = [$row[$this->target->primary]];
        foreach ($row as $value) {
            $params[] = is_float($value) ? sprintf('%.17H', $value) : $value;
        }
        $this->db->write($this->delete, [...$params, ...$this->guardParams]);
        if ($this->db->connection->affected_rows !== 1) {
            throw new RuntimeException("Concurrent change to $this->table. Cleanup stopped.");
        }
    }
}
