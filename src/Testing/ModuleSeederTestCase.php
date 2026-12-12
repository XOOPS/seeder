<?php

declare(strict_types=1);

namespace Xoops\Seeder\Testing;

use PHPUnit\Framework\TestCase;
use Xoops\Seeder\SeedConfiguration;
use Xoops\Seeder\SeedManager;
use Xoops\Seeder\Site;

/** Requires PHPUnit. Supply the manager, module and dataset in the concrete test. */
abstract class ModuleSeederTestCase extends TestCase
{
    protected function assertModulePlan(
        SeedManager $manager,
        Site $site,
        string $name,
        SeedConfiguration $config,
    ): InMemoryTarget {
        $order = $manager->order($name, $site);
        self::assertArrayHasKey($name, $order);
        $module = $order[$name]->module;
        self::assertNotNull($module);
        $modules = $site->modules;
        unset($modules[$module]);
        $inactive = new Site($site->registered, $modules, $site->menuBlock, $site->admin, $site->policies);
        $unavailable = [];
        self::assertSame([], $manager->order($name, $inactive, $unavailable));
        self::assertContains($name, $unavailable);
        $first = new InMemoryTarget(501);
        $again = new InMemoryTarget(501);
        $manager->run($config, $site, $name, $first(...));
        $manager->run($config, $site, $name, $again(...));
        self::assertSame($first->rows, $again->rows);
        self::assertSame($first->ids, $again->ids);
        self::assertNotEmpty(array_filter(
            array_keys($first->rows),
            static fn (string $key): bool => str_starts_with($key, "$name:"),
        ));
        return $first;
    }
}
