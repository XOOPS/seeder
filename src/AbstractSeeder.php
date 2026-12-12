<?php

declare(strict_types=1);

namespace Xoops\Seeder;

abstract class AbstractSeeder
{
    /**
     * @param list<string> $dependencies
     * @param list<string> $tables All possible destinations, for transaction planning.
     */
    public function __construct(
        public readonly string $name,
        public readonly array $dependencies = [],
        public readonly int $version = 1,
        public readonly ?string $module = null,
        public readonly array $tables = [],
    ) {
    }

    abstract public function seed(Dataset $data): void;
}
