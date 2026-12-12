<?php

declare(strict_types=1);

namespace Xoops\Seeder\Xoops;

use Closure;
use InvalidArgumentException;
use RuntimeException;

final readonly class Target
{
    /**
     * @param list<list<string>> $unique Alternative keys to check under the site's collation.
     * @param Closure():void|null $preflight Read-only compatibility check.
     * @param list<string> $volatile Ignore these fields for replay only.
     * @param Closure(array<string,int|string>):void|null $validate Check every plan, including replay.
     * @param Closure(array<string,int|string>):int $insert Must insert one new row and return its ID.
     */
    public function __construct(
        public string $primary,
        public array $unique,
        public Closure $insert,
        public ?Closure $preflight = null,
        public array $volatile = [],
        public ?Closure $validate = null,
    ) {
        if (!$unique || in_array([], $unique, true)) {
            throw new InvalidArgumentException('Declare at least one nonempty collision key.');
        }
        $identity = array_merge([$primary], ...$unique);
        if (array_intersect($identity, $volatile)) {
            throw new InvalidArgumentException('Identity fields cannot be volatile.');
        }
        foreach ([...$identity, ...$volatile] as $column) {
            if (!preg_match('/^[a-zA-Z_][a-zA-Z0-9_]*$/D', $column)) {
                throw new InvalidArgumentException('Invalid column.');
            }
        }
    }

    /** @param array<string,mixed> $row */
    public function stable(array $row): string
    {
        return RowSchema::fingerprint(array_diff_key($row, array_flip($this->volatile)));
    }

    public static function checked(\XoopsObject $object, mixed $success, string $primary): int
    {
        $errors = $object->getErrors();
        if ($errors) {
            $fields = [];
            foreach (array_keys($object->getVars()) as $field) {
                if (!preg_match('/^[a-zA-Z_][a-zA-Z0-9_]*$/D', $field)) {
                    continue;
                }
                foreach ($errors as $error) {
                    if (is_string($error) && preg_match("/\\b$field\\b/", $error)) {
                        $fields[] = $field;
                        break;
                    }
                }
            }
            $hint = $fields ? ' Check ' . implode(', ', $fields) . '.' : ' Check lengths and required values.';
            throw new RuntimeException($object::class . ' rejected changed fields (' . count($errors)
                . ' validation errors).' . $hint);
        }
        return $success ? (int) $object->getVar($primary) : 0;
    }

    /** @param list<list<string>> $unique */
    public static function module(
        Database $db,
        string $module,
        string $object,
        string $table,
        string $primary,
        array $unique,
    ): self {
        return self::handler(
            $db,
            $table,
            $primary,
            $unique,
            static fn () => xoops_getModuleHandler($object, $module, true),
        );
    }

    /**
     * @param list<list<string>> $unique
     * @param Closure():mixed $load
     * @param list<string> $fields Additional object fields used by this provider.
     * @param list<string> $volatile
     */
    public static function handler(
        Database $db,
        string $table,
        string $primary,
        array $unique,
        Closure $load,
        array $fields = [],
        array $volatile = [],
    ): self {
        $resolve = static function () use ($db, $table, $primary, $load): \XoopsPersistableObjectHandler {
            $handler = $load();
            if (
                !($handler instanceof \XoopsPersistableObjectHandler) || $handler->keyName !== $primary
                || $db->canonical($handler->table) !== trim($db->table($table), '`')
            ) {
                throw new RuntimeException("Incompatible handler for $table.");
            }
            return $handler;
        };
        $check = static function () use ($resolve, $table, $primary, $unique, $fields): void {
            $record = $resolve()->create();
            $required = array_merge([$primary], $fields, ...$unique);
            if (array_diff($required, array_keys($record->getVars()))) {
                throw new RuntimeException("Incompatible object fields in $table.");
            }
        };
        $insert = static function ($values) use ($resolve, $table, $primary): int {
            $handler = $resolve();
            $record = $handler->create();
            if (array_diff_key($values, $record->getVars())) {
                throw new RuntimeException("Unknown handler field in $table.");
            }
            $record->setVars($values);
            return self::checked($record, $handler->insert($record), $primary);
        };
        return new self($primary, $unique, $insert, $check, $volatile);
    }

    /** @param array<string,int|string> $values */
    public function checkCollision(Database $db, string $table, array $values): void
    {
        foreach ($this->unique as $columns) {
            $terms = [];
            $params = [];
            foreach ($columns as $column) {
                $terms[] = "`$column` = ?";
                $params[] = $values[$column] ?? throw new InvalidArgumentException("Missing $column");
            }
            $sql = "SELECT 1 FROM $table WHERE " . implode(' AND ', $terms) . ' LIMIT 1';
            if ($db->rows($sql, $params)) {
                throw new InvalidArgumentException("Unowned duplicate in $table (" . implode(', ', $columns) . ').');
            }
        }
    }
}
