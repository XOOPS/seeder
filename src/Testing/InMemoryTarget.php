<?php

declare(strict_types=1);

namespace Xoops\Seeder\Testing;

use Xoops\Seeder\AbstractSeeder;

final class InMemoryTarget
{
    /** @var array<string,array<string,int|string>> */
    public array $rows = [];
    /** @var array<string,int> */
    public array $ids = [];

    public function __construct(private int $next = 1)
    {
    }

    /** @param array<string,int|string> $values */
    public function __invoke(AbstractSeeder $seeder, string $table, string $key, array $values): int
    {
        $this->rows[$key] = $values;
        return $this->ids[$key] = $this->next++;
    }
}
