<?php

declare(strict_types=1);

namespace Xoops\Seeder\Tests\Unit;

use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use Xoops\Seeder\SeedConfiguration;
use Xoops\Seeder\SeedManager;
use Xoops\Seeder\Site;
use Xoops\Seeder\Testing\ModuleSeederTestCase;
use XoopsModules\Publisher\Constants;
use XoopsModules\Publisher\PublisherSeeder;

final class PublisherSeederTest extends ModuleSeederTestCase
{
    public function testOnlyPublicationChangesWithShare(): void
    {
        require_once __DIR__ . '/../fixtures/publisher.stub';
        require_once __DIR__ . '/../../examples/publisher/class/PublisherSeeder.php';
        $manager = SeedManager::withCoreSeeders();
        $manager->register(new PublisherSeeder());
        $site = new Site(2, ['system' => 1, 'publisher' => 18], null);
        $default = $this->assertModulePlan($manager, $site, 'publisher', new SeedConfiguration());
        foreach ([0 => 0, 10 => 5, 100 => 45] as $percent => $expected) {
            $config = SeedConfiguration::parse('small', '27', ['publisherPublishedPercent' => $percent]);
            $plan = $this->assertModulePlan($manager, $site, 'publisher', $config);
            $rows = $plan->rows;
            self::assertSame($expected, $rows['publisher:garden']['total']);
            $rows['publisher:garden']['total'] = 0;
            $published = [];
            $offline = 0;
            foreach ($rows as $key => $row) {
                if (!str_starts_with($key, 'publisher:report.')) {
                    continue;
                }
                self::assertSame(0, $row['dateexpire']);
                self::assertLessThanOrEqual($config->asOf, $row['datesub']);
                if ($row['status'] === Constants::PUBLISHER_STATUS_PUBLISHED) {
                    $published[] = $key;
                    $rows[$key]['status'] = Constants::PUBLISHER_STATUS_OFFLINE;
                } else {
                    self::assertSame(Constants::PUBLISHER_STATUS_OFFLINE, $row['status']);
                    ++$offline;
                }
            }
            self::assertCount($expected, $published);
            self::assertSame(45 - $expected, $offline);
            self::assertSame($default->rows, $rows);
        }
    }

    public static function invalidShares(): array
    {
        return [[-1], [101], [0.5], ['10'], [true], [null]];
    }

    #[DataProvider('invalidShares')]
    public function testInvalidShare(mixed $percent): void
    {
        $this->expectException(InvalidArgumentException::class);
        SeedConfiguration::parse('small', '27', ['publisherPublishedPercent' => $percent]);
    }
}
