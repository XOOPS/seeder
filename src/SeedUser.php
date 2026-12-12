<?php

declare(strict_types=1);

namespace Xoops\Seeder;

final readonly class SeedUser
{
    public function __construct(
        public int $id,
        public int $registered,
        public int $login,
        public bool $active,
    ) {
    }
}
