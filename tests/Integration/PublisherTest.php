<?php

declare(strict_types=1);

namespace Xoops\Seeder\Tests\Integration;

use FilesystemIterator;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use Xoops\Seeder\Testing\InstalledSeederTestCase;

final class PublisherTest extends InstalledSeederTestCase
{
    private const DIRECTORIES = ['class', 'include', 'preloads', 'config', 'language'];

    protected array $fixtureTables = [
        'publisher_categories', 'publisher_items', 'publisher_files', 'publisher_rating',
    ];

    /** Install the example only into Core's disposable, prefixed fixture. */
    private function provider(): string
    {
        $root = $this->site->docroot . '/modules/publisher';
        self::assertDirectoryDoesNotExist($root);
        foreach (self::DIRECTORIES as $directory) {
            mkdir("$root/$directory", 0700, true);
        }
        foreach (['class/PublisherSeeder.php', 'include/seeder.php'] as $path) {
            copy("$this->package/examples/publisher/$path", "$root/$path");
        }
        $config = str_replace(
            "'providers' => []",
            "'providers' => ['publisher']",
            file_get_contents($this->configFile),
        );
        file_put_contents($this->configFile, $config);
        $this->execute("INSERT INTO {p}modules (dirname,name,version,isactive,hasadmin)
            VALUES ('publisher','Publisher',200,1,1)");
        return $root;
    }

    public function testProviderRejectsIncompatibleSiteBeforeDependencies(): void
    {
        $root = $this->provider();
        $options = ['--seeder=publisher', '--count=10', '--seed=712'];
        self::assertContains('publisher', $this->cli(['--list'])['available']);
        self::assertSame([], $this->cli(['--status'])['states']);
        self::assertSame(3, $this->cli(['--seeder=groups'])['planned']);
        $this->assertRejectedBeforeWrites($options, 'Missing Publisher autoloader');
        file_put_contents("$root/preloads/autoloader.php", '<?php');
        $this->assertRejectedBeforeWrites($options, 'Missing Publisher Category handler');
        $this->execute("INSERT INTO {p}modules (dirname,name,isactive) VALUES ('tag','Tag',1)");
        $this->assertRejectedBeforeWrites($options, 'without active Tag');
        self::assertSame(0, $this->db->query("SHOW TABLES LIKE '{$this->prefix}seed_records'")->num_rows);
        $history = $this->cli(['--history', '--seed=712']);
        self::assertSame(['failed', 'failed', 'failed'], array_column($history, 'outcome'));
        self::assertSame('publisher', $history[0]['selection']);
        self::assertSame(0, $history[0]['details']['generated']);
        $this->site->setModuleActive('publisher', false);
        self::assertSame(['publisher'], $this->cli($options)['unavailable']);
        self::assertSame(3, $this->cli(['--seeder=groups'])['planned']);
    }

    #[\PHPUnit\Framework\Attributes\Group('publisher')]
    public function testRealPublisher(): void
    {
        $source = getenv('XOOPS_PUBLISHER');
        if (!$source || PHP_VERSION_ID < 80300) {
            self::markTestSkipped('Set XOOPS_PUBLISHER to Publisher 2.0.0 and run with PHP 8.3+.');
        }
        $root = $this->provider();
        foreach (self::DIRECTORIES as $dir) {
            $files = new RecursiveIteratorIterator(
                new RecursiveDirectoryIterator("$source/$dir", FilesystemIterator::SKIP_DOTS),
                RecursiveIteratorIterator::SELF_FIRST,
            );
            foreach ($files as $file) {
                $path = $files->getSubPathname();
                $dest = "$root/$dir/$path";
                if ($file->isLink() || file_exists($dest)) {
                    continue;
                }
                if ($file->isDir()) {
                    mkdir($dest, 0700, true);
                } else {
                    copy($file->getPathname(), $dest);
                }
            }
        }
        copy("$source/xoops_version.php", "$root/xoops_version.php");
        $ddl = file_get_contents("$source/sql/mysql.sql");
        foreach ($this->fixtureTables as $name) {
            self::assertSame(1, preg_match("/CREATE TABLE `$name`.*?ENGINE = MyISAM;/s", $ddl, $match));
            $this->execute(str_replace("`$name`", "`{p}$name`", $match[0]));
        }
        $path = "$root/include/seeder.php";
        $provider = file_get_contents($path);
        file_put_contents($path, str_replace("getHandler('Item')", "getHandler('Category')", $provider));
        $this->assertRejectedBeforeWrites(
            ['--seeder=publisher', '--count=10', '--seed=712'],
            'Incompatible handler for publisher_items',
        );
        file_put_contents($path, $provider);
        $this->assertFreshReplay('publisher', 10, 712, 43);
        self::assertSame('9', $this->value("SELECT COUNT(*) FROM {p}publisher_items i
            JOIN {p}publisher_categories c ON c.categoryid=i.categoryid JOIN {p}users u ON u.uid=i.uid
            WHERE i.status=3 AND i.datesub BETWEEN u.user_regdate AND u.last_login
            AND c.short_url='community-garden-712' AND i.notifypub=0 AND u.level=1"));
        $mid = $this->value("SELECT mid FROM {p}modules WHERE dirname='publisher'");
        $article = $this->value('SELECT MIN(itemid) FROM {p}publisher_items');
        $this->execute("INSERT INTO {p}xoopscomments (com_modid,com_itemid) VALUES ($mid,$article)");
        $this->site->setModuleActive('publisher', false);
        $review = $this->cli(['--status', '--seed=712'])['review'];
        self::assertCount(3, $review);
        foreach (['publisher:garden', 'publisher:report.1', 'users:user.1'] as $key) {
            self::assertSame('referenced', $review[$key]);
        }
        $this->execute("DELETE FROM {p}xoopscomments WHERE com_modid=$mid AND com_itemid=$article");
        $category = $this->value('SELECT categoryid FROM {p}publisher_categories');
        $group = $this->value("SELECT groupid FROM {p}groups WHERE group_type='User'");
        $this->execute("INSERT INTO {p}group_permission (gperm_groupid,gperm_modid,gperm_itemid,gperm_name)
            VALUES ($group,$mid,$category,'category_read')");
        self::assertSame(['publisher:garden' => 'referenced'], $this->cli(['--status', '--seed=712'])['review']);
        $this->execute("DELETE FROM {p}group_permission WHERE gperm_modid=$mid AND gperm_name='category_read'");
        $this->assertSeedRemoved(712, 43);
        self::assertSame('0', $this->value('SELECT COUNT(*) FROM {p}publisher_items'));
        $this->site->setModuleActive('publisher', true);
        $password = bin2hex(random_bytes(18));
        $this->db->execute_query(
            "INSERT INTO {$this->prefix}users (uname,email,pass,level) VALUES ('reader','reader@example.invalid',?,1)",
            [password_hash($password, PASSWORD_DEFAULT)],
        );
        $reader = $this->db->insert_id;
        $this->execute("INSERT INTO {p}groups_users_link (groupid,uid) VALUES ($group,$reader)");
        $member = $guest = $admin = [];
        $this->db->execute_query(
            "UPDATE {$this->prefix}users SET pass=? WHERE uname='smokeadmin'",
            [password_hash($password, PASSWORD_DEFAULT)],
        );
        $this->site->request('/user.php', $admin, ['op' => 'login', 'uname' => 'smokeadmin', 'pass' => $password]);
        $this->site->request('/user.php', $member, ['op' => 'login', 'uname' => 'reader', 'pass' => $password]);
        $probe = <<<'PHP'
<?php
require __DIR__ . '/mainfile.php';
require __DIR__ . '/modules/publisher/preloads/autoloader.php';
$items = \XoopsModules\Publisher\Helper::getInstance()->getHandler('Item');
$result = $xoopsDB->query('SELECT itemid FROM ' . $xoopsDB->prefix('publisher_items'));
$allowed = [];
while ($row = $xoopsDB->fetchArray($result)) {
    $item = $items->get((int) $row['itemid']);
    if ($item->accessGranted()) {
        $allowed[] = (int) $item->getVar('status');
    }
}
echo json_encode([$xoopsUser ? $xoopsUser->uid() : 0, $allowed]);
PHP;
        file_put_contents($this->site->docroot . '/visibility.php', $probe);
        $rights = $this->value('SELECT COUNT(*) FROM {p}group_permission');
        foreach ([0 => 0, 50 => 5, 100 => 9] as $percent => $published) {
            $args = ['--seeder=publisher', '--count=10', '--seed=713', "--publisher-published-percent=$percent"];
            $counts = ['published' => $published, 'offline' => 9 - $published];
            self::assertSame($counts, $this->cli($args)['itemStatus']['publisher_items']);
            self::assertSame(43, $this->cli([...$args, '--apply'])['generated']);
            self::assertSame(43, $this->cli([...$args, '--apply'])['skipped']);
            self::assertSame($counts, $this->cli(['--status', '--seed=713'])['itemStatus']['publisher_items']);
            self::assertSame((string) $published, $this->value("SELECT COUNT(*) FROM {p}publisher_items
                WHERE status=2 AND datesub<=1767225600 AND dateexpire=0"));
            self::assertSame($rights, $this->value('SELECT COUNT(*) FROM {p}group_permission'));
            $category = $this->value('SELECT categoryid FROM {p}publisher_categories');
            $this->execute("INSERT INTO {p}group_permission (gperm_groupid,gperm_modid,gperm_itemid,gperm_name)
                VALUES ($group,$mid,$category,'category_read')");
            $page = $this->site->request('/visibility.php', $member);
            self::assertSame([$reader, array_fill(0, $published, 2)], json_decode($page['body'], true), $page['body']);
            $page = $this->site->request('/visibility.php', $guest);
            self::assertSame([0, []], json_decode($page['body'], true), $page['body']);
            $page = $this->site->request('/visibility.php', $admin);
            self::assertSame(9, count(json_decode($page['body'], true)[1]));
            $this->execute("DELETE FROM {p}group_permission WHERE gperm_modid=$mid AND gperm_name='category_read'");
            $this->assertSeedRemoved(713, 43);
        }
    }
}
