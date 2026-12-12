<?php

declare(strict_types=1);

namespace Xoops\Seeder;

use Closure;
use InvalidArgumentException;

final class SeedManager
{
    /** @var array<string,AbstractSeeder> */
    private array $seeders = [];

    /** @param array<string,string> $profileFields */
    public static function withCoreSeeders(array $profileFields = []): self
    {
        return new self(profileFields: $profileFields);
    }

    /** @param array<string,string> $profileFields */
    public function __construct(bool $core = true, array $profileFields = [])
    {
        if (!$core) {
            return;
        }
        $this->register(new GroupSeeder());
        $this->register(new UserSeeder());
        $this->register(new PermissionSeeder());
        $this->register(new ProfileSeeder($profileFields));
    }

    public function has(string $name): bool
    {
        return isset($this->seeders[$name]);
    }

    public function register(AbstractSeeder $seeder): void
    {
        $name = $seeder->name;
        if ($seeder->version < 1 || $seeder->version > 4294967295) {
            throw new InvalidArgumentException('Invalid seeder version.');
        }
        foreach ($seeder->tables as $table) {
            if (!preg_match('/^[a-z][a-z0-9_]*$/D', $table)) {
                throw new InvalidArgumentException('Invalid destination table.');
            }
        }
        if ($name === 'all' || isset($this->seeders[$name]) || !preg_match('/^[a-z][a-z0-9_]{0,31}$/D', $name)) {
            throw new InvalidArgumentException("Invalid or duplicate seeder: $name");
        }
        $this->seeders[$name] = $seeder;
    }

    /**
     * @param list<string> $unavailable
     * @return array<string,AbstractSeeder>
     */
    public function order(string $selection, ?Site $site = null, array &$unavailable = []): array
    {
        $unavailable = [];
        $ordered = [];
        $visiting = [];
        $visit = function (string $name) use (&$visit, &$ordered, &$visiting, $site, &$unavailable): void {
            if (isset($ordered[$name]) || in_array($name, $unavailable, true)) {
                return;
            }
            if (isset($visiting[$name])) {
                throw new InvalidArgumentException("Dependency cycle at $name");
            }
            $seeder = $this->seeders[$name] ?? throw new InvalidArgumentException("Unknown seeder: $name");
            if ($site && $seeder->module !== null && !isset($site->modules[$seeder->module])) {
                $unavailable[] = $name;
                return;
            }
            $visiting[$name] = true;
            foreach ($seeder->dependencies as $dependency) {
                $visit($dependency);
                if (!isset($ordered[$dependency])) {
                    unset($visiting[$name]);
                    $unavailable[] = $name;
                    return;
                }
            }
            unset($visiting[$name]);
            $ordered[$name] = $seeder;
        };
        foreach ($selection === 'all' ? array_keys($this->seeders) : [$selection] as $name) {
            $visit($name);
        }
        return $ordered;
    }

    /**
     * @param Closure(AbstractSeeder,string,string,array<string,int|string>):int $write
     * @param Closure(string):void|null $progress
     */
    public function run(
        SeedConfiguration $config,
        Site $site,
        string $selection,
        Closure $write,
        ?Closure $progress = null,
        ?SeedResult $result = null,
    ): void {
        $data = new Dataset($config, $site, $write);
        foreach ($this->order($selection, $site) as $current) {
            if ($progress !== null) {
                $progress($current->name);
            }
            $start = hrtime(true);
            $before = [$result?->planned, $result?->generated, $result?->skipped];
            $failed = 1;
            try {
                $data->execute($current);
                $failed = 0;
            } finally {
                if ($result !== null) {
                    $result->seeders[$current->name] = [
                        'planned' => $result->planned - $before[0],
                        'generated' => $result->generated - $before[1],
                        'skipped' => $result->skipped - $before[2],
                        'failed' => $failed,
                        'milliseconds' => round((hrtime(true) - $start) / 1e6, 2),
                    ];
                }
            }
        }
    }
}
