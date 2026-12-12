<?php

declare(strict_types=1);

namespace Xoops\Seeder\Tests;

use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Xoops\Seeder\AbstractSeeder;
use Xoops\Seeder\Dataset;
use Xoops\Seeder\Example\MessageSeeder;
use Xoops\Seeder\SeedConfiguration;
use Xoops\Seeder\SeedManager;
use Xoops\Seeder\Site;
use Xoops\Seeder\SqlSample;
use Xoops\Seeder\Testing\InMemoryTarget;

final class SeedManagerTest extends TestCase
{
    private SeedManager $manager;

    protected function setUp(): void
    {
        $this->manager = new SeedManager();
        $this->manager->register(new MessageSeeder());
    }

    private function generate(string $name = 'all', int $seed = 27, bool $pm = true): array
    {
        $site = new Site(42, $pm ? ['system' => 1, 'pm' => 13] : ['system' => 1], 76);
        $rows = [];
        $this->manager->run(
            new SeedConfiguration(50, $seed),
            $site,
            $name,
            static function ($seeder, $table, $key, $values) use (&$rows): int {
                $rows[$key] = $values;
                return 100 + count($rows);
            },
        );
        return $rows;
    }

    public function testGroupsAndUsers(): void
    {
        self::assertCount(3, $this->generate('groups'));
        $rows = $this->generate('users');
        self::assertCount(153, $rows);
        self::assertSame(['groupid' => 42, 'uid' => 104], $rows['users:registered.1']);
        self::assertSame(['groupid' => 101, 'uid' => 104], $rows['users:role.1']);
        self::assertSame(0, $rows['users:user.9']['level']);
        self::assertSame(0, $rows['users:user.9']['last_login']);
        self::assertStringEndsWith('@example.invalid', $rows['users:user.1']['email']);
    }

    public function testPermissionsAndOptionalMessages(): void
    {
        $rows = $this->generate('pm');
        self::assertSame(76, $rows['permissions:Editors.menu']['gperm_itemid']);
        self::assertSame(13, $rows['permissions:Subscribers.pm']['gperm_itemid']);
        self::assertSame(104, $rows['pm:pm.2']['from_userid']);
        self::assertSame(107, $rows['pm:pm.2']['to_userid']);
        self::assertArrayNotHasKey('pm:pm.9', $rows);
        self::assertArrayNotHasKey('pm:pm.2', $this->generate('all', 27, false));
    }

    public function testProfileRequiresAnActiveModule(): void
    {
        self::assertSame([], $this->generate('profile'));
        $profiles = [];
        $this->manager->run(
            new SeedConfiguration(1),
            new Site(42, ['system' => 1, 'profile' => 29], null),
            'profile',
            static function ($seeder, $table, $key, $values) use (&$profiles): int {
                if ($table === 'profile_profile') {
                    $profiles[] = $values;
                }
                return 87;
            },
        );
        self::assertSame([['profile_id' => 87]], $profiles);
    }

    public function testReplayAndIndependentStreams(): void
    {
        $rows = $this->generate();
        self::assertSame($rows, $this->generate());
        self::assertSame($rows['users:user.37'], $this->generate('users')['users:user.37']);
        self::assertNotSame($rows['users:user.1'], $this->generate('users', 12)['users:user.1']);
    }

    public function testGoldenPopulationAndActivity(): void
    {
        $target = new InMemoryTarget(501);
        $site = new Site(42, ['system' => 1, 'pm' => 19, 'profile' => 21], 76, true);
        $this->manager->run(new SeedConfiguration(), $site, 'all', $target(...));
        self::assertCount(262, $target->rows);
        self::assertSame(
            'f157deed4dece388edf248e32b382c241e0fdbe89761381e5d301747844aca2a',
            hash('sha256', json_encode($target->rows, JSON_THROW_ON_ERROR)),
        );
        $keys = array_flip($target->ids);
        foreach ($target->rows as $values) {
            if (isset($values['posts'])) {
                self::assertSame(0, $values['posts']);
            }
            if (!isset($values['msg_time'])) {
                continue;
            }
            $from = $target->rows[$keys[$values['from_userid']]];
            $to = $target->rows[$keys[$values['to_userid']]];
            self::assertSame(1, $from['level']);
            self::assertSame(1, $to['level']);
            self::assertGreaterThanOrEqual(max($from['user_regdate'], $to['user_regdate']), $values['msg_time']);
            self::assertLessThanOrEqual($from['last_login'], $values['msg_time']);
            if ($values['read_msg']) {
                self::assertLessThanOrEqual($to['last_login'], $values['msg_time']);
            }
        }
    }

    public function testExportMatchesCheckedInSample(): void
    {
        $sample = file_get_contents(dirname(__DIR__, 2) . '/sql/sample.sql');
        self::assertSame(str_replace("\r\n", "\n", $sample), SqlSample::render());
    }

    public function testIndependentProvidersAndUnavailableDependencies(): void
    {
        $manager = new SeedManager(false);
        foreach (['first', 'second'] as $name) {
            $manager->register(new class ($name) extends AbstractSeeder {
                public function seed(Dataset $data): void
                {
                    $data->add('demo', 'one', ['a' => 1]);
                }
            });
            $this->manager->register(new class ($name, ['profile']) extends AbstractSeeder {
                public function seed(Dataset $data): void
                {
                    throw new \LogicException();
                }
            });
        }
        $site = new Site(42, ['system' => 1], null);
        $target = new InMemoryTarget();
        $manager->run(new SeedConfiguration(), $site, 'all', $target(...));
        self::assertSame(['first:one', 'second:one'], array_keys($target->rows));
        $unavailable = [];
        $this->manager->order('all', $site, $unavailable);
        self::assertSame(['profile', 'pm', 'first', 'second'], $unavailable);
        $active = new Site(42, ['system' => 1, 'profile' => 2], null, pmAdmin: true);
        self::assertTrue($active->pmAdmin);
        $this->manager->order('all', $active, $unavailable);
        self::assertSame(['pm'], $unavailable);
    }

    public function testLocaleAndEpoch(): void
    {
        $config = new SeedConfiguration(5, 27, 'fr_FR', 1600000000);
        $target = new InMemoryTarget();
        $this->manager->run($config, new Site(1, ['system' => 1], null), 'users', $target(...));
        self::assertLessThanOrEqual($config->asOf, $target->rows['users:user.1']['last_login']);
        $this->expectException(InvalidArgumentException::class);
        new SeedConfiguration(locale: 'xx_XX');
    }

    public function testActivityAndLocaleVariety(): void
    {
        foreach (['en_US', 'ja_JP', 'ru_RU'] as $locale) {
            $config = new SeedConfiguration(200, 27, $locale);
            $target = new InMemoryTarget();
            $this->manager->run($config, new Site(1, ['system' => 1], null), 'users', $target(...));
            $users = array_filter($target->rows, static fn ($row) => isset($row['uname']));
            $names = array_column($users, 'uname');
            self::assertCount(200, array_unique($names));
            self::assertGreaterThan(1, count(array_unique(array_map(fn ($s) => explode('_', $s)[0], $names))));
            self::assertTrue(mb_check_encoding($users, 'UTF-8'));
            self::assertLessThanOrEqual(255, max(array_map('strlen', array_column($users, 'bio'))));
            $active = array_filter($users, static fn ($row) => $row['level']);
            $logins = array_column($active, 'last_login');
            self::assertLessThan($config->asOf - 30 * 86400, min($logins));
            self::assertGreaterThan($config->asOf - 7 * 86400, max($logins));
            foreach ($active as $user) {
                self::assertGreaterThanOrEqual($user['user_regdate'], $user['last_login']);
                self::assertLessThanOrEqual($config->asOf, $user['last_login']);
            }
        }
    }

    #[DataProvider('invalidSettings')]
    public function testInvalidSettings(array $settings): void
    {
        $this->expectException(InvalidArgumentException::class);
        SeedConfiguration::parse('small', '27', $settings);
    }

    public static function invalidSettings(): array
    {
        return [[['locale' => 1]], [['asOf' => '1767225600']], [['asOf' => null]]];
    }

    public function testEngineDoesNotRequireTheInstalledSite(): void
    {
        foreach (glob(dirname(__DIR__, 2) . '/src/*.php') as $file) {
            self::assertDoesNotMatchRegularExpression(
                '/(?:xoops_get|XOOPS_[A-Z]|\\\\Xoops(?:Object|Database)|\\\\Seeder\\\\Xoops\\\\|\\\\Xmf\\\\|mysqli)/',
                file_get_contents($file),
                basename($file),
            );
        }
    }

    public function testLargeVolume(): void
    {
        $names = [];
        $this->manager->run(
            SeedConfiguration::parse('large', '2147483647'),
            new Site(11, ['system' => 1], null),
            'users',
            function ($seeder, $table, $key, $values) use (&$names): int {
                if ($table === 'users') {
                    self::assertLessThanOrEqual(25, strlen($values['uname']));
                    self::assertLessThanOrEqual(255, strlen($values['bio']));
                    $names[$values['uname']] = true;
                }
                return 1;
            },
        );
        self::assertCount(5000, $names);
    }

    public static function badInputs(): array
    {
        return [['0', '2'], ['10001', '1'], ['s', '27'], ['small', '-1'], ['medium', '2147483648']];
    }

    #[DataProvider('badInputs')]
    public function testInvalidInput(string $volume, string $seed): void
    {
        $this->expectException(InvalidArgumentException::class);
        SeedConfiguration::parse($volume, $seed);
    }

    public function testDependencyCycle(): void
    {
        $this->manager->register(new class ('broken', ['broken']) extends AbstractSeeder {
            public function seed(Dataset $data): void
            {
            }
        });
        $this->expectException(InvalidArgumentException::class);
        $this->manager->order('all');
    }
}
