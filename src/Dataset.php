<?php

declare(strict_types=1);

namespace Xoops\Seeder;

use Closure;
use Faker\Factory;
use Faker\Generator;
use LogicException;

final class Dataset
{
    /** @var array<string,int> */
    private array $ids = [];
    /** @var array<int,SeedUser> */
    public array $users = [];
    /** @var array<string,int|null> */
    private array $aliases = [];
    private Generator $faker;
    private AbstractSeeder $current;

    /** @param Closure(AbstractSeeder,string,string,array<string,int|string>):int $insert */
    public function __construct(
        public readonly SeedConfiguration $config,
        public readonly Site $site,
        private readonly Closure $insert,
    ) {
        $this->faker = Factory::create($config->locale);
    }

    public function execute(AbstractSeeder $seeder): void
    {
        $this->current = $seeder;
        $seeder->seed($this);
    }

    public function faker(string $key): Generator
    {
        // Reset per record so skipping rows or enabling another module cannot shift the stream.
        mt_srand(crc32($this->config->seed . '/' . $key), MT_RAND_MT19937);
        return $this->faker;
    }

    /** @param array<string,int|string> $values */
    public function add(string $table, string $key, array $values): int
    {
        $qualified = $this->current->name . ':' . $key;
        if (isset($this->ids[$qualified]) || !preg_match('/^[a-zA-Z0-9_.-]{1,96}$/D', $key)) {
            throw new LogicException("Invalid or duplicate record key: $key");
        }
        $id = ($this->insert)($this->current, $table, $qualified, $values);
        $this->aliases[$key] = array_key_exists($key, $this->aliases) ? null : $id;
        return $this->ids[$qualified] = $id;
    }

    public function id(string $key): int
    {
        return $this->ids[$key] ?? $this->aliases[$key] ?? throw new LogicException("Unresolved dependency: $key");
    }
}
