<?php

declare(strict_types=1);

namespace Xoops\Seeder\Tests;

use InvalidArgumentException;
use Xoops\Seeder\Example\MessageSeeder;
use Xoops\Seeder\SeedConfiguration;
use Xoops\Seeder\SeedManager;
use Xoops\Seeder\Site;
use Xoops\Seeder\Testing\ModuleSeederTestCase;
use Xoops\Seeder\Xoops\ModuleReference;
use Xoops\Seeder\Xoops\Target;

final class ModuleContractTest extends ModuleSeederTestCase
{
    public function testMessagePlan(): void
    {
        $manager = SeedManager::withCoreSeeders();
        $manager->register(new MessageSeeder());
        $site = new Site(7, ['system' => 1, 'pm' => 32], null);
        $target = $this->assertModulePlan($manager, $site, 'pm', new SeedConfiguration(3, 42));
        self::assertSame($target->ids['users:user.2'], $target->rows['pm:pm.2']['to_userid']);
    }

    public function testCustomVolatileFieldsCannotChangeIdentity(): void
    {
        $target = new Target('id', [['slug']], static fn () => 1, volatile: ['views']);
        $row = ['id' => 1, 'slug' => 'article', 'views' => 0];
        self::assertSame($target->stable($row), $target->stable(['views' => 5] + $row));
        self::assertNotSame($target->stable($row), $target->stable(['slug' => 'other'] + $row));
        $this->expectException(InvalidArgumentException::class);
        new Target('id', [['slug']], static fn () => 1, volatile: ['slug']);
    }

    public function testRejectsInvalidReferenceIdentifiers(): void
    {
        $this->expectException(InvalidArgumentException::class);
        new ModuleReference('com_itemid', 'demo', 'com_modid', ['bad column' => 1]);
    }
}
