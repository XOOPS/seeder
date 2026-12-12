<?php

declare(strict_types=1);

namespace Xoops\Seeder\Xoops;

use InvalidArgumentException;

/** A shared child table identifies its parent by module ID, local ID and optional discriminators. */
final readonly class ModuleReference
{
    /** @var array<string,int|string> */
    public array $where;

    /** @param array<mixed> $where */
    public function __construct(
        public string $field,
        public string $module,
        public string $moduleColumn,
        array $where = [],
    ) {
        $valid = static fn (string $name): bool => (bool) preg_match('/^[a-zA-Z_][a-zA-Z0-9_]*$/D', $name);
        foreach ([$field, $module, $moduleColumn] as $name) {
            if (!$valid($name)) {
                throw new InvalidArgumentException('Invalid module reference identifier.');
            }
        }
        if ($moduleColumn === $field || isset($where[$moduleColumn]) || isset($where[$field])) {
            throw new InvalidArgumentException('Conflicting module reference columns.');
        }
        $filters = [];
        foreach ($where as $name => $value) {
            if (!is_string($name) || !$valid($name) || (!is_string($value) && !is_int($value))) {
                throw new InvalidArgumentException('Invalid module reference value.');
            }
            $filters[$name] = $value;
        }
        $this->where = $filters;
    }
}
