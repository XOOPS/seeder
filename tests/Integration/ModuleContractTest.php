<?php

declare(strict_types=1);

namespace Xoops\Seeder\Tests\Integration;

use Xoops\Seeder\Testing\InstalledSeederTestCase;

final class ModuleContractTest extends InstalledSeederTestCase
{
    private function registerReferences(): void
    {
        $this->execute("INSERT INTO {p}modules (mid,dirname,isactive,hasadmin,name)
            VALUES (19,'pm',1,1,'PM'),(23,'other',1,0,'Other')");
        $provider = <<<'PHP'
<?php
use Xoops\Seeder\Xoops\ModuleReference;

return static function ($install): void {
    $install->references['priv_msgs']['xoopscomments'][] =
        new ModuleReference('com_itemid', 'pm', 'com_modid');
    $install->references['priv_msgs']['xoopsnotifications'][] =
        new ModuleReference('not_itemid', 'pm', 'not_modid', ['not_category' => 'message']);
};
PHP;
        file_put_contents(dirname($this->configFile) . '/refs.php', $provider);
        file_put_contents($this->configFile, str_replace(
            "'extensions' => [",
            "'extensions' => [require __DIR__ . '/refs.php', ",
            file_get_contents($this->configFile),
        ));
    }

    public function testScopedRelationsAndHistory(): void
    {
        $this->registerReferences();
        self::assertSame([], $this->cli(['--history']));
        $this->cli(['--seeder=pm', '--count=3']);
        self::assertSame([], $this->cli(['--history']));
        self::assertSame(0, $this->db->query("SHOW TABLES LIKE '{$this->prefix}seed_runs'")->num_rows);
        $this->assertFreshReplay('pm', 3, 42, 26);
        $first = $this->value('SELECT MIN(msg_id) FROM {p}priv_msgs');
        $last = $this->value('SELECT MAX(msg_id) FROM {p}priv_msgs');
        $this->execute("INSERT INTO {p}xoopscomments (com_modid,com_itemid) VALUES (23,$last),(19,$first)");
        $this->execute("INSERT INTO {p}xoopsnotifications (not_modid,not_itemid,not_category)
            VALUES (19,$last,'different'),(23,$last,'message')");
        $this->site->setModuleActive('pm', false);
        $review = $this->cli(['--status', '--seed=42'])['review'];
        self::assertCount(3, $review);
        foreach (['pm:pm.2', 'users:user.1', 'users:user.2'] as $key) {
            self::assertSame('referenced', $review[$key]);
        }
        $this->cli(['--cleanup', '--seed=42', '--confirm=delete-42'], false);
        $this->execute('DELETE FROM {p}xoopscomments WHERE com_modid=19');
        $this->assertSeedRemoved(42, 26);
        self::assertSame('1', $this->value('SELECT COUNT(*) FROM {p}xoopscomments WHERE com_modid=23'));
        $history = $this->cli(['--history', '--seed=42']);
        self::assertSame(['completed', 'failed', 'completed', 'completed'], array_column($history, 'outcome'));
        self::assertSame(26, $history[0]['details']['deleted']);
        self::assertSame(26, $history[2]['details']['skipped']);
        self::assertSame([3], $history[3]['details']['versions']['pm']);
        self::assertSame(3, $history[3]['details']['count']);
        self::assertSame('en_US', $history[3]['details']['locale']);
        self::assertStringNotContainsString('example.invalid', json_encode($history));
        self::assertStringNotContainsString($this->site->prefix, json_encode($history));
        self::assertSame([], $this->cli(['--history', '--seed=43']));
        $artifact = getenv('XOOPS_SEED_HISTORY_FILE');
        if ($artifact) {
            self::assertNotFalse(file_put_contents($artifact, json_encode($history, JSON_THROW_ON_ERROR)));
        }
    }

    public function testUnresolvedOwnershipStopsCleanupWithoutLosingTheInventory(): void
    {
        $this->registerReferences();
        $this->assertFreshReplay('pm', 3, 42, 26);
        $config = file_get_contents($this->configFile);
        $status = ['--status', '--seed=42'];
        $prune = ['--cleanup', '--seed=42', '--prune-missing', '--confirm=prune-42'];
        $this->execute("UPDATE {p}modules SET dirname='retired' WHERE mid=19");
        $result = $this->cli($status);
        self::assertSame('module ID unavailable for pm', $result['unresolved']['priv_msgs']);
        self::assertSame('unresolved', $result['review']['pm:pm.2']);
        self::assertSame('unreviewed', $result['review']['users:user.1']);
        $this->cli($prune, false);
        $this->execute("UPDATE {p}modules SET dirname='pm' WHERE mid=19");

        $missing = str_replace("require \$package . '/examples/pm.php'", '', $config);
        file_put_contents($this->configFile, str_replace("'providers' => []", "'providers' => ['gone']", $missing));
        self::assertSame('none', $this->cli(['--status', '--seed=43'])['recovery']);
        $result = $this->cli($status);
        self::assertArrayHasKey('provider:gone', $result['unresolved']);
        self::assertSame('adapter unavailable', $result['unresolved']['priv_msgs']);
        $this->cli($prune, false);
        file_put_contents($this->configFile, $config);

        $this->execute('RENAME TABLE {p}priv_msgs TO {p}renamed_messages');
        try {
            $result = $this->cli($status);
            self::assertSame('table unavailable', $result['unresolved']['priv_msgs']);
            self::assertSame(2, $result['states']['unresolved']);
            $this->cli($prune, false);
            self::assertSame('26', $this->value('SELECT COUNT(*) FROM {p}seed_records'));
        } finally {
            $this->execute('RENAME TABLE {p}renamed_messages TO {p}priv_msgs');
        }
        $this->assertSeedRemoved(42, 26);
    }

    public function testUnsupportedStorageLeavesOwnershipIntact(): void
    {
        $this->registerReferences();
        $this->assertFreshReplay('pm', 3, 42, 26);
        $this->execute('RENAME TABLE {p}priv_msgs TO {p}original_messages');
        try {
            $this->execute('CREATE VIEW {p}priv_msgs AS SELECT msg_id FROM {p}original_messages');
            try {
                $status = $this->cli(['--status', '--seed=42']);
                self::assertSame('unsupported storage', $status['unresolved']['priv_msgs']);
                self::assertArrayHasKey('users', $status['unresolved']);
                self::assertSame('none', $status['recovery']);
                $this->cli(['--cleanup', '--seed=42', '--confirm=delete-42'], false);
            } finally {
                $this->execute('DROP VIEW {p}priv_msgs');
            }
        } finally {
            $this->execute('RENAME TABLE {p}original_messages TO {p}priv_msgs');
        }
        $this->execute('RENAME TABLE {p}xoopscomments TO {p}saved_comments');
        try {
            $this->execute('CREATE TABLE {p}xoopscomments (id INT) ENGINE=MEMORY');
            try {
                $status = $this->cli(['--status', '--seed=42']);
                self::assertArrayHasKey('priv_msgs', $status['unresolved']);
                self::assertSame('none', $status['recovery']);
                $this->cli(['--cleanup', '--seed=42', '--confirm=delete-42'], false);
                self::assertSame('26', $this->value('SELECT COUNT(*) FROM {p}seed_records'));
            } finally {
                $this->execute('DROP TABLE {p}xoopscomments');
            }
        } finally {
            $this->execute('RENAME TABLE {p}saved_comments TO {p}xoopscomments');
        }
        $this->assertSeedRemoved(42, 26);
    }

    public function testNewSelfReferenceBlocksFinalDelete(): void
    {
        // The trigger writes in the InnoDB journal statement. Keep users on MyISAM for partial cleanup.
        $this->execute('ALTER TABLE {p}groups ADD parentid INT DEFAULT NULL, ENGINE=InnoDB');
        $extension = <<<'PHP'
'extensions' => [static function ($install): void {
    $install->references['groups']['groups'][] = 'parentid';
},
PHP;
        file_put_contents($this->configFile, str_replace(
            "'extensions' => [",
            $extension,
            file_get_contents($this->configFile),
        ));
        $this->assertFreshReplay('users', 1, 42, 6);
        $parent = $this->value("SELECT MIN(row_id) FROM {p}seed_records WHERE entity='groups'");
        $this->execute("CREATE TRIGGER {p}child AFTER DELETE ON {p}seed_records FOR EACH ROW
            INSERT INTO {p}groups (name,parentid) SELECT 'External child',$parent WHERE OLD.entity='groups'");
        $error = $this->cli(['--cleanup', '--seed=42', '--confirm=delete-42'], false);
        self::assertStringContainsString('Concurrent change', $error['error']);
        self::assertSame('2', $this->value("SELECT COUNT(*) FROM {p}groups c
            JOIN {p}groups p ON p.groupid=c.parentid WHERE p.groupid=$parent"));
        self::assertSame(1, $this->cli(['--status', '--seed=42'])['states']['referenced']);
        $this->execute('DROP TRIGGER {p}child');
        $this->execute("DELETE FROM {p}groups WHERE parentid=$parent");
        $this->assertSeedRemoved(42, 1);
    }

    public function testReadOnlyPreflightAndHistoryFailure(): void
    {
        $original = file_get_contents($this->configFile);
        $extension = <<<'PHP'
'extensions' => [static function ($install): void {
    $install->preflight['users'][] = static function () use ($install): void {
        $table = $install->db->table('groups');
        $install->db->write("INSERT INTO $table (name) VALUES ('Unexpected write')");
    };
},
PHP;
        file_put_contents($this->configFile, str_replace("'extensions' => [", $extension, $original));
        $this->assertRejectedBeforeWrites(['--seeder=users'], '1792');
        file_put_contents($this->configFile, $original);
        $this->cli(['--apply', '--seeder=private@example.invalid'], false);
        $history = $this->cli(['--history']);
        self::assertSame('invalid', $history[0]['selection']);
        self::assertStringNotContainsString('example.invalid', json_encode($history));
        $this->execute("CREATE TRIGGER {p}audit BEFORE UPDATE ON {p}seed_runs FOR EACH ROW
            SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Cannot finalize'");
        $error = $this->cli(['--apply', '--seeder=groups'], false)['error'];
        self::assertStringContainsString('"historyFailed":true', $error);
        self::assertSame('running', $this->cli(['--history'])[0]['outcome']);
        self::assertSame(3, $this->cli(['--status'])['states']['unchanged']);
        $this->execute('DROP TRIGGER {p}audit');
        $this->assertSeedRemoved(27, 3);
    }

    public function testScopedReferenceCreatedDuringCleanup(): void
    {
        $this->registerReferences();
        $this->assertFreshReplay('pm', 3, 42, 26);
        $first = $this->value('SELECT MIN(msg_id) FROM {p}priv_msgs');
        // GTID consistency requires the trigger and journal writes to use the same engine.
        $this->execute('ALTER TABLE {p}xoopsnotifications ENGINE=InnoDB');
        // Fire between two domain deletes. A trigger on priv_msgs cannot write a table read by its DELETE.
        $this->execute("CREATE TRIGGER {p}late AFTER DELETE ON {p}seed_records FOR EACH ROW
            INSERT INTO {p}xoopsnotifications (not_modid,not_itemid,not_category) VALUES (19,$first,'message')");
        $error = $this->cli(['--cleanup', '--seed=42', '--confirm=delete-42'], false);
        self::assertStringContainsString('Concurrent change', $error['error']);
        self::assertSame($first, $this->value('SELECT msg_id FROM {p}priv_msgs'));
        self::assertSame('partial_cleanup', $this->cli(['--history'])[0]['outcome']);
        $this->execute('DROP TRIGGER {p}late');
        $this->execute('DELETE FROM {p}xoopsnotifications WHERE not_modid=19');
        $this->assertSeedRemoved(42, 25);
    }
}
