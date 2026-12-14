<?php

declare(strict_types=1);

namespace Xoops\Seeder;

/** Append-only. Updated is reserved and always zero. Counts include work subsequently rolled back. */
final class SeedResult
{
    public int $generated = 0;
    public int $planned = 0;
    public int $skipped = 0;
    public int $updated = 0;
    public int $failed = 0;
    public int $deleted = 0;
    public int $rolledBack = 0;
    public int $released = 0;
    /** @var array{table:string,id:int,key:string}|null */
    public ?array $unverified = null;
    /** @var array<string,list<int>> */
    public array $versions = [];
    /** @var array<string,string> Installed Composer package versions. */
    public array $packages = [];
    /** @var array<string,array<string,string>> Versions recorded by each owning run, when known. */
    public array $runPackages = [];
    /** @var array<string,string> Composer references where the installer supplied one. */
    public array $references = [];
    /** @var array<string,array<string,string>> References indexed by owning run ID. */
    public array $runReferences = [];
    /** @var array<int,int> SQL warning code to count, without server messages. */
    public array $warnings = [];
    /** @var array<string,string> Entity to reason why ownership cannot be verified. */
    public array $unresolved = [];
    public bool $historyFailed = false;
    public string $recovery = 'none';
    /** @var list<string> */
    public array $unavailable = [];
    /** @var array<string,array<string,int|float>> */
    public array $seeders = [];
    /** @var array<string,int> */
    public array $runs = [];
    /** @var array<string,int> */
    public array $states = [];
    /** @var array<string,array<string,int>> Planned or observed statuses by table. */
    public array $itemStatus = [];
    /** @var array<string,array{missing:int,atRisk:int}> Rows with absent users, by source column. */
    public array $missingAuthors = [];
    /** @var array<string,string> */
    public array $review = [];
    public readonly string $run;

    public function hasAuthorCollision(): bool
    {
        return array_sum(array_column($this->missingAuthors, 'atRisk')) > 0;
    }

    public function __construct()
    {
        $this->run = bin2hex(random_bytes(12));
    }
}
