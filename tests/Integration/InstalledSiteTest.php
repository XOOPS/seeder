<?php

declare(strict_types=1);

namespace Xoops\Seeder\Tests;

use Xoops\Seeder\Testing\InstalledSeederTestCase;

final class InstalledSiteTest extends InstalledSeederTestCase
{
    protected array $fixtureTables = ['profile_profile', 'profile_category', 'profile_field'];

    private function standaloneInclude(): string
    {
        return 'require_once ' . var_export($this->package . '/vendor/autoload.php', true) . ';';
    }

    private function installLoaderProbe(string $config, bool $conflict): void
    {
        $name = $conflict ? 'conflictprobe' : 'localprobe';
        $dir = $this->site->docroot . "/modules/$name/include";
        mkdir($dir, 0700, true);
        $callback = <<<'PHP'
<?php
return static function ($install) {
    $loader = new \Composer\Autoload\ClassLoader(__DIR__);
    $loader->addPsr4('Probe\\', __DIR__);
    $loader->register(true);
};
PHP;
        if ($conflict) {
            $callback = '<?php ' . $this->standaloneInclude() . ' return static function () {};';
        }
        file_put_contents("$dir/seeder.php", $callback);
        $provider = str_replace("'providers' => []", "'providers' => ['$name']", $config);
        file_put_contents($this->configFile, $provider);
    }

    public function testCliUsesTheSiteLoaderWhenInstalled(): void
    {
        self::assertContains('users', $this->cli(['--list'])['available']);
        $direct = $this->package . '/bin/seed.php';
        if ($this->cliPath === $direct) {
            self::assertSame('3', $this->value('SELECT COUNT(*) FROM {p}groups'));
            return;
        }
        $proxy = $this->cliPath;
        $apply = ['--apply', '--seeder=groups'];
        $this->cliPath = $direct;
        self::assertStringContainsString('php vendor/bin/seed.php', $this->cli($apply, false)['error']);
        $this->cliPath = $proxy;

        $original = file_get_contents($this->configFile);
        $load = $this->standaloneInclude();
        file_put_contents(
            dirname($this->configFile) . '/seeder-qa.php',
            str_replace('return [', "$load\nreturn [", $original),
        );
        $error = $this->cli([...$apply, '--config=qa'], false)['error'];
        self::assertStringContainsString('Conflicting', $error);
        $this->installLoaderProbe($original, true);
        self::assertStringContainsString('Conflicting', $this->cli($apply, false)['error']);
        $this->installLoaderProbe($original, false);
        self::assertSame(3, $this->cli(['--seeder=groups'])['planned']);
        self::assertSame('3', $this->value('SELECT COUNT(*) FROM {p}groups'));
        self::assertSame(0, $this->db->query("SHOW TABLES LIKE '{$this->prefix}seed_runs'")->num_rows);

        // At this later stage the runner records the rejected apply, without writing domain rows.
        $lazy = "'extensions' => [static function (\$site) {"
            . "\$site->preflight['groups'][] = static function () { $load }; }, ";
        file_put_contents($this->configFile, str_replace("'extensions' => [", $lazy, $original));
        $this->assertRejectedBeforeWrites(['--seeder=groups'], 'Conflicting');
        self::assertSame('1', $this->value("SELECT COUNT(*) FROM {p}seed_runs WHERE outcome='failed'"));
    }

    public function testPackageVersionsFollowOwningRunAndHandleLegacyHistory(): void
    {
        $options = ['--seeder=users', '--count=2'];
        $first = $this->cli(['--apply', ...$options]);
        $second = $this->cli(['--apply', '--seeder=users', '--count=3']);
        $status = $this->cli(['--status']);
        $packages = $status['packages'];
        foreach (['fakerphp/faker', 'xoops/seeder'] as $package) {
            self::assertNotEmpty($packages[$package]);
        }
        self::assertSame($packages, $this->cli(['--history'])[0]['details']['packages']);
        self::assertSame($packages, $status['runPackages'][$first['run']]);
        self::assertSame($packages, $status['runPackages'][$second['run']]);
        self::assertNotEmpty($status['references']['fakerphp/faker']);
        self::assertSame($status['references'], $status['runReferences'][$first['run']]);
        self::assertSame($status['references'], $this->cli(['--history'])[0]['details']['references']);
        $this->db->execute_query(
            "UPDATE {$this->prefix}seed_runs SET details=? WHERE run_id=?",
            [json_encode(['packages' => $packages]), $second['run']],
        );
        $status = $this->cli(['--status']);
        self::assertArrayNotHasKey($second['run'], $status['runReferences']);
        self::assertSame($packages, $status['runPackages'][$second['run']]);
        $change = "UPDATE {$this->prefix}seed_runs SET details=? WHERE run_id=?";
        $this->db->execute_query($change, ['{', $first['run']]);
        $history = $this->cli(['--history']);
        self::assertTrue($history[1]['detailsInvalid']);
        self::assertNull($history[1]['details']);
        self::assertSame($packages, $history[0]['details']['packages']);
        self::assertArrayNotHasKey($first['run'], $this->cli(['--status'])['runPackages']);
        $this->db->execute_query($change, ['false', $first['run']]);
        self::assertTrue($this->cli(['--history'])[1]['detailsInvalid']);
        $this->db->execute_query($change, ['{"packages":false,"references":42}', $first['run']]);
        $status = $this->cli(['--status']);
        self::assertArrayNotHasKey($first['run'], $status['runPackages']);
        self::assertArrayNotHasKey($first['run'], $status['runReferences']);
        $this->execute("UPDATE {p}seed_records SET locale='fr_FR', as_of=as_of-1,
            plan_hash=REPEAT('0',64) WHERE record_key='users:user.1'");
        $hint = $this->cli($options, false)['error'];
        self::assertStringContainsString('Locale changed', $hint);
        self::assertStringContainsString('Epoch changed', $hint);
        self::assertStringNotContainsString('Faker version changed', $hint);
        // Simulate a change since the original insert, followed by a newer expansion.
        $this->db->execute_query(
            "UPDATE {$this->prefix}seed_runs SET details=? WHERE run_id=?",
            [json_encode(['packages' => ['fakerphp/faker' => 'v0.1.0']]), $first['run']],
        );
        $this->execute("UPDATE {p}seed_records SET plan_hash=REPEAT('0',64) WHERE record_key='users:user.1'");
        $error = $this->cli($options, false)['error'];
        self::assertStringContainsString('Plan changed at users:user.1', $error);
        self::assertStringContainsString('Faker version changed', $error);
        $this->execute("UPDATE {p}seed_runs SET details='{}'");
        self::assertSame([], $this->cli(['--status'])['runPackages']);
        $error = $this->cli($options, false)['error'];
        self::assertStringContainsString('Plan changed', $error);
        self::assertStringNotContainsString('Faker version changed', $error);
        $this->execute('DROP TABLE {p}seed_runs');
        self::assertSame([], $this->cli(['--status'])['runPackages']);
        $this->assertSeedRemoved(27, $first['generated'] + $second['generated']);
    }

    public function testPreviewDetectsMissingAuthorsBeforeNewUsersInheritContent(): void
    {
        $this->fixtureTables[] = 'xoopspoll_log';
        $this->execute('CREATE TABLE {p}xoopspoll_log (user_id INT NOT NULL) ENGINE=InnoDB');
        $this->execute('ALTER TABLE {p}users AUTO_INCREMENT = 51');
        $this->execute('INSERT INTO {p}xoopscomments (com_uid) VALUES (0),(1),(51),(51),(55)');
        $this->execute('INSERT INTO {p}xoopspoll_log VALUES (0),(1),(52),(55)');
        $options = ['--seeder=users', '--count=2'];
        self::assertSame([], $this->cli(['--seeder=groups'])['missingAuthors']);
        $preview = $this->cli([...$options, '--dry-run']);
        self::assertSame(9, $preview['planned']);
        self::assertSame(['missing' => 3, 'atRisk' => 2], $preview['missingAuthors']['xoopscomments.com_uid']);
        self::assertSame(['missing' => 2, 'atRisk' => 1], $preview['missingAuthors']['xoopspoll_log.user_id']);
        self::assertSame(0, $this->db->query("SHOW TABLES LIKE '{$this->prefix}seed_%'")->num_rows);
        $blocked = $this->cli([...$options, '--apply'], false);
        self::assertStringContainsString('inherit existing records', $blocked['error']);
        self::assertSame('1', $this->value('SELECT COUNT(*) FROM {p}users'));
        self::assertSame('3', $this->value('SELECT COUNT(*) FROM {p}groups'));
        self::assertSame('2', $this->value('SELECT COUNT(*) FROM {p}xoopscomments WHERE com_uid=51'));
        self::assertSame('1', $this->value('SELECT COUNT(*) FROM {p}xoopspoll_log WHERE user_id=52'));

        $this->execute('ALTER TABLE {p}users AUTO_INCREMENT = 53');
        $this->assertFreshReplay('users', 2, 27, 9);
        self::assertSame([], $this->cli($options)['missingAuthors']);
        $extend = $this->cli(['--seeder=users', '--count=3']);
        self::assertSame(1, $extend['missingAuthors']['xoopspoll_log.user_id']['atRisk']);
        $this->assertSeedRemoved(27, 9);
        self::assertSame('4', $this->value('SELECT COUNT(*) FROM {p}xoopspoll_log'));
    }

    public function testHandlersAndRecovery(): void
    {
        $cleanup = ['--cleanup', '--seed=27', '--confirm=delete-27'];
        $this->execute("INSERT INTO {p}modules (mid,dirname,isactive,hasadmin,name) VALUES (19,'pm',1,1,'PM')");
        $mode = $this->value('SELECT @@lower_case_table_names');
        if (getenv('XOOPS_EXPECT_CASE_MODE') !== false) {
            self::assertSame(getenv('XOOPS_EXPECT_CASE_MODE'), $mode);
        }
        if ($mode !== '0') {
            $secure = $this->site->temp . '/data/data/secure.php';
            foreach ([$secure, $this->configFile] as $file) {
                $prefix = $this->site->prefix;
                file_put_contents($file, str_replace($prefix, ucfirst($prefix), file_get_contents($file)));
            }
        }
        $name = hash('sha256', getenv('XOOPS_2FA_TEST_DATABASE') . '/' . $this->site->prefix . '/xoops-seeder');
        self::assertSame('1', $this->value("SELECT GET_LOCK('$name', 0)"));
        try {
            self::assertStringContainsString('Another seeder', $this->cli(['--apply'], false)['error']);
        } finally {
            $this->db->query("SELECT RELEASE_LOCK('$name')");
        }
        self::assertSame(['profile'], $this->cli(['--list'])['unavailable']);
        $preview = $this->cli(['--count=5', '--dry-run']);
        self::assertSame('compensation', $preview['recovery']);
        self::assertSame(34, $preview['planned']);
        self::assertSame('1', $this->value('SELECT COUNT(*) FROM {p}users'));
        self::assertSame(0, $this->db->query("SHOW TABLES LIKE '{$this->prefix}seed_records'")->num_rows);

        $this->execute("ALTER TABLE {p}users ADD custom_required VARCHAR(12) NOT NULL");
        $failure = $this->cli(['--apply', '--seeder=users', '--count=1'], false);
        self::assertStringContainsString('custom_required', $failure['error']);
        self::assertSame('3', $this->value('SELECT COUNT(*) FROM {p}groups'));
        $this->execute('ALTER TABLE {p}users DROP COLUMN custom_required');
        $this->execute("INSERT INTO {p}groups (name) VALUES ('Sample 27 Editors')");
        $failure = $this->cli(['--apply', '--count=5'], false);
        self::assertStringContainsString('Unowned duplicate', $failure['error']);
        self::assertStringContainsString('"rolledBack":1', $failure['error']);
        self::assertSame('compensated', $this->cli(['--history'])[0]['outcome']);
        self::assertSame('4', $this->value('SELECT COUNT(*) FROM {p}groups'));
        $this->execute("DELETE FROM {p}groups WHERE name='Sample 27 Editors'");
        $this->execute("INSERT INTO {p}users (uname,email) VALUES ('existing','overlap@example.invalid')");
        $this->execute("INSERT INTO {p}groups_users_link (uid,groupid)
            SELECT u.uid, g.groupid FROM {p}users u CROSS JOIN {p}groups g
            WHERE u.uname='existing' AND g.group_type='User'");

        $applied = $this->cli(['--apply', '--seeder=pm', '--count=5']);
        self::assertSame(34, $applied['generated']);
        if (isset($applied['warnings'][6414])) {
            fprintf(STDERR, "Mixed-engine warning 6414 occurred %d times on apply.\n", $applied['warnings'][6414]);
        }
        self::assertSame(34, $this->cli(['--apply', '--count=5'])['skipped']);
        self::assertSame('4', $this->value('SELECT COUNT(*) FROM {p}priv_msgs m
            JOIN {p}users a ON m.from_userid=a.uid JOIN {p}users b ON m.to_userid=b.uid'));
        self::assertSame('10', $this->value("SELECT COUNT(*) FROM {p}groups_users_link l
            JOIN {p}users u ON u.uid=l.uid JOIN {p}groups g ON g.groupid=l.groupid
            WHERE u.pass='!disabled' AND g.group_type IN ('', 'User')"));
        self::assertSame('4', $this->value("SELECT COUNT(*) FROM {p}group_permission p
            JOIN {p}groups g ON g.groupid=p.gperm_groupid WHERE g.group_type=''
            AND p.gperm_name='module_read' AND p.gperm_itemid=19"));
        self::assertSame('3', $this->value("SELECT COUNT(*) FROM {p}group_permission p
            JOIN {p}groups g ON g.groupid=p.gperm_groupid JOIN {p}newblocks b ON b.bid=p.gperm_itemid
            WHERE g.group_type='' AND p.gperm_name='block_read'"));
        self::assertSame('1', $this->value("SELECT COUNT(*) FROM {p}group_permission p
            JOIN {p}groups g ON g.groupid=p.gperm_groupid WHERE g.group_type=''
            AND p.gperm_name='module_admin' AND p.gperm_itemid=19"));
        self::assertSame('0', $this->value("SELECT COUNT(*) FROM {p}group_permission p
            JOIN {p}groups g ON g.groupid=p.gperm_groupid JOIN {p}groups_users_link l ON l.groupid=g.groupid
            WHERE g.group_type='' AND p.gperm_name LIKE '%admin'"));

        $manager = $this->value("SELECT groupid FROM {p}groups WHERE name='Sample 27 PM Managers'");
        $member = $this->value("SELECT MIN(uid) FROM {p}users WHERE pass='!disabled'");
        $this->execute("INSERT INTO {p}groups_users_link (groupid,uid) VALUES ($manager,$member)");
        $this->assertRejectedBeforeWrites(['--seeder=pm', '--count=5'], 'Administration group must be empty');
        $this->execute("DELETE FROM {p}groups_users_link WHERE groupid=$manager AND uid=$member");

        $this->cli(['--cleanup', '--seed=27', '--confirm=delete-26'], false);
        $this->execute("INSERT INTO {p}xoopscomments (com_uid) SELECT MAX(uid) FROM {p}users");
        self::assertStringContainsString('Unowned reference', $this->cli($cleanup, false)['error']);
        $this->execute('DELETE FROM {p}xoopscomments WHERE com_uid=(SELECT MAX(uid) FROM {p}users)');
        $this->execute("UPDATE {p}users SET user_mailok=1 WHERE pass='!disabled'");
        self::assertStringContainsString('Tracked row changed', $this->cli(['--apply'], false)['error']);
        self::assertStringContainsString('Tracked row changed', $this->cli($cleanup, false)['error']);
        self::assertSame('34', $this->value('SELECT COUNT(*) FROM {p}seed_records'));
        $this->execute("UPDATE {p}users SET user_mailok=0 WHERE pass='!disabled'");
        $original = $this->value("SELECT row_id FROM {p}seed_records WHERE record_key='users:user.1'");
        $extended = $this->cli(['--apply', '--size=small']);
        self::assertSame(34, $extended['skipped']);
        self::assertSame(175, $extended['generated']);
        self::assertSame($original, $this->value("SELECT row_id FROM {p}seed_records WHERE record_key='users:user.1'"));
        self::assertSame(209, $this->cli($cleanup)['deleted']);
        self::assertSame(0, $this->cli($cleanup)['deleted']);
        self::assertSame('2', $this->value('SELECT COUNT(*) FROM {p}users'));
        self::assertSame('1', $this->value("SELECT COUNT(*) FROM {p}users u
            JOIN {p}groups_users_link l ON u.uid=l.uid WHERE u.uname='existing'"));
    }

    private function registerProbe(string $table, string $body): void
    {
        $extension = <<<'PHP'
return static function ($install): void {
    $install->manager->register(new class ('probe', tables: ['TABLE']) extends \Xoops\Seeder\AbstractSeeder {
        public function seed(\Xoops\Seeder\Dataset $data): void
        {
            BODY
        }
    });
};
PHP;
        $provider = dirname($this->configFile) . '/probe.php';
        file_put_contents($provider, "<?php\n" . str_replace(['TABLE', 'BODY'], [$table, $body], $extension));
        file_put_contents($this->configFile, str_replace(
            "'extensions' => [",
            "'extensions' => [require __DIR__ . '/probe.php', ",
            file_get_contents($this->configFile),
        ));
    }

    public function testReviewProtectsParentsAndPrunesOnlyConfirmedMissingRows(): void
    {
        $this->execute("INSERT INTO {p}modules (mid,dirname,isactive,hasadmin,name) VALUES (19,'pm',1,1,'PM')");
        $this->cli(['--seeder=pm', '--count=4', '--apply']);
        $this->execute('ALTER TABLE {p}priv_msgs ADD note VARCHAR(20) NULL');
        $this->execute("UPDATE {p}priv_msgs SET note='retain' ORDER BY msg_id LIMIT 1");
        $this->execute('UPDATE {p}users SET posts=1 WHERE pass="!disabled" ORDER BY uid DESC LIMIT 1');
        $replay = $this->cli(['--seeder=pm', '--count=4', '--apply']);
        self::assertSame(0, $replay['generated']);
        $this->execute("DELETE FROM {p}priv_msgs ORDER BY msg_id DESC LIMIT 1");
        $this->execute("UPDATE {p}modules SET isactive=0 WHERE dirname='pm'");
        $review = $this->cli(['--status'])['review'];
        self::assertSame('modified', $review['pm:pm.2']);
        self::assertSame('missing', $review['pm:pm.4']);
        self::assertSame('volatile', $review['users:user.4']);
        self::assertSame('referenced', $review['users:user.1']);
        self::assertSame('referenced', $review['users:user.2']);
        $cleanup = ['--cleanup', '--seed=27', '--adopt-changed'];
        $this->cli([...$cleanup, '--confirm=release-27'], false);
        $result = $this->cli([...$cleanup, '--prune-missing', '--confirm=release-all-27']);
        self::assertSame(5, $result['released']);
        self::assertSame('1', $this->value("SELECT COUNT(*) FROM {p}priv_msgs p
            JOIN {p}users a ON a.uid=p.from_userid JOIN {p}users b ON b.uid=p.to_userid WHERE p.note='retain'"));
        self::assertSame('0', $this->value('SELECT COUNT(*) FROM {p}seed_records'));
        self::assertSame('4', $this->value('SELECT COUNT(*) FROM {p}users'));
    }

    public function testMinimalConfigAndPerPayloadValidation(): void
    {
        // Keep only the site binding and defaults. No package path, autoloader or PM extension.
        $private = file_get_contents($this->configFile);
        $start = strpos($private, "'environment' =>");
        $end = strpos($private, "'extensions' =>");
        self::assertNotFalse($start);
        self::assertNotFalse($end);
        $binding = substr($private, $start, $end - $start);
        file_put_contents($this->configFile, "<?php return [" . $binding . "'extensions' => []];");
        self::assertSame(3, $this->cli(['--seeder=groups'])['planned']);
        $this->execute('ALTER TABLE {p}groups ADD custom_required VARCHAR(12) NOT NULL');
        $this->registerProbe('groups', <<<'PHP'
            $data->add('groups', 'first', ['name' => 'first', 'custom_required' => 'present']);
            $data->add('groups', 'second', ['name' => 'second']);
PHP);
        $error = $this->cli(['--seeder=probe'], false)['error'];
        self::assertStringContainsString('custom_required', $error);
        self::assertStringContainsString('"planned":1', $error);
        self::assertSame('3', $this->value('SELECT COUNT(*) FROM {p}groups'));
    }

    public function testExtensionCannotGrantSystemAdministrationToMembers(): void
    {
        $group = (int) $this->value('SELECT MIN(groupid) FROM {p}groups_users_link');
        self::assertGreaterThan(0, $group);
        $this->registerProbe('group_permission', <<<PHP
            \$data->add('group_permission', 'grant', ['gperm_name' => 'system_admin',
                'gperm_groupid' => $group, 'gperm_modid' => 1, 'gperm_itemid' => 99]);
PHP);
        $this->assertRejectedBeforeWrites(['--seeder=probe'], 'Administration group must be empty');
    }

    public function testFloatSnapshotsAndFailedCompensation(): void
    {
        $this->execute('ALTER TABLE {p}groups ADD a FLOAT DEFAULT 5.7,
            ADD b FLOAT DEFAULT 3.3, ADD c FLOAT DEFAULT 9.5');
        $this->execute("ALTER TABLE {p}groups ADD city VARCHAR(50) CHARACTER SET latin1 DEFAULT 'José'");
        $this->cli(['--seeder=groups', '--apply']);
        self::assertSame(3, $this->cli(['--seeder=groups'])['skipped']);
        $this->execute("UPDATE {p}groups SET city='Jose' WHERE name='Sample 27 Editors'");
        self::assertSame('modified', $this->cli(['--status'])['review']['groups:Editors']);
        $this->execute("UPDATE {p}groups SET city='José' WHERE name='Sample 27 Editors'");
        self::assertSame(3, $this->cli(['--cleanup', '--seed=27', '--confirm=delete-27'])['deleted']);
        $this->execute("INSERT INTO {p}groups (name) VALUES ('Sample 27 Subscribers')");
        $this->execute("CREATE TRIGGER {p}refuse BEFORE DELETE ON {p}groups FOR EACH ROW
            BEGIN IF OLD.name='Sample 27 Moderators' THEN
            SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='test'; END IF; END");
        $error = $this->cli(['--seeder=groups', '--apply'], false)['error'];
        self::assertStringContainsString('Unowned duplicate', $error);
        self::assertStringContainsString('Recovery failed for run', $error);
        self::assertStringContainsString('after 1 records', $error);
        $history = $this->cli(['--history']);
        self::assertSame('recovery_failed', $history[0]['outcome']);
        self::assertSame(1, $history[0]['details']['rolledBack']);
        self::assertStringContainsString('1644', $error);
        self::assertSame('1', $this->value("SELECT COUNT(*) FROM {p}groups WHERE name='Sample 27 Moderators'"));
        self::assertSame('1', $this->value('SELECT COUNT(*) FROM {p}seed_records'));
        $this->execute('DROP TRIGGER {p}refuse');
        self::assertSame(1, $this->cli(['--cleanup', '--seed=27', '--confirm=delete-27'])['deleted']);
    }

    public function testTransactionalRollbackAndProfile(): void
    {
        $cleanup = ['--cleanup', '--seed=27', '--confirm=delete-27'];
        foreach (['groups', 'users', 'groups_users_link', 'priv_msgs', 'group_permission'] as $table) {
            $this->execute("ALTER TABLE {p}$table ENGINE=InnoDB");
        }
        $this->execute("INSERT INTO {p}groups (name) VALUES ('Sample 27 Subscribers')");
        $failed = $this->cli(['--apply', '--seeder=groups'], false);
        self::assertStringContainsString('"rolledBack":2', $failed['error']);
        self::assertSame('rolled_back', $this->cli(['--history'])[0]['outcome']);
        self::assertSame('4', $this->value('SELECT COUNT(*) FROM {p}groups'));
        self::assertSame('0', $this->value('SELECT COUNT(*) FROM {p}seed_records'));
        $this->execute("DELETE FROM {p}groups WHERE name='Sample 27 Subscribers'");

        self::assertEquals(['profile'], $this->cli(['--seeder=profile'])['unavailable']);
        $schema = file_get_contents($this->site->source . '/modules/profile/sql/mysql.sql');
        foreach (['profile_profile', 'profile_category', 'profile_field'] as $table) {
            $pattern = "/CREATE TABLE `$table`.*?ENGINE=MyISAM;/s";
            self::assertSame(1, preg_match($pattern, $schema, $match));
            $this->execute(str_replace(["`$table`", 'MyISAM'], ["`{p}$table`", 'InnoDB'], $match[0]));
        }
        $this->site->setModuleActive('profile', true);
        $this->execute('ALTER TABLE {p}profile_profile ADD short_text VARCHAR(32) NULL');
        $this->execute("INSERT INTO {p}profile_field
            (field_name,field_type,field_valuetype,field_maxlength,field_required)
            VALUES ('short_text','textbox',1,3,1)");
        $this->registerProbe('profile_profile', <<<'PHP'
            $data->add('profile_profile', 'bad', ['profile_id' => 123, 'short_text' => 'too long']);
PHP);
        $error = $this->cli(['--seeder=probe', '--apply'], false)['error'];
        self::assertStringContainsString('validation errors', $error);
        self::assertStringContainsString('short_text', $error);
        self::assertStringNotContainsString('too long', $error);
        self::assertSame('0', $this->value('SELECT COUNT(*) FROM {p}profile_profile'));
        $this->execute("UPDATE {p}profile_field SET field_maxlength=32 WHERE field_name='short_text'");
        $settings = str_replace(
            "'profileFields' => []",
            "'profileFields' => ['short_text' => 'word']",
            file_get_contents($this->configFile),
        );
        file_put_contents($this->configFile, $settings);
        $this->cli(['--apply', '--seeder=profile', '--count=3']);
        self::assertSame('3', $this->value("SELECT COUNT(*) FROM {p}profile_profile WHERE short_text<>''"));
        self::assertSame('3', $this->value('SELECT COUNT(*) FROM {p}profile_profile p
            JOIN {p}users u ON u.uid=p.profile_id'));
        self::assertSame(15, $this->cli($cleanup)['deleted']);
        $this->site->setModuleActive('profile', false);
    }

    public function testReferenceCreatedAfterReviewBlocksExactDelete(): void
    {
        $this->cli(['--seeder=users', '--count=1', '--apply']);
        $this->execute("CREATE TRIGGER {p}new_reference AFTER DELETE ON {p}groups_users_link
            FOR EACH ROW INSERT INTO {p}xoopscomments (com_uid) VALUES (OLD.uid)");
        $cleanup = ['--cleanup', '--seed=27', '--confirm=delete-27'];
        $error = $this->cli($cleanup, false)['error'];
        self::assertStringContainsString('Concurrent change', $error);
        self::assertSame('2', $this->value('SELECT COUNT(*) FROM {p}users'));
        self::assertSame('1', $this->value("SELECT COUNT(*) FROM {p}seed_records WHERE entity='users'"));
        $this->execute('DROP TRIGGER {p}new_reference');
        $this->execute('DELETE FROM {p}xoopscomments WHERE com_uid=(SELECT MAX(uid) FROM {p}users)');
        self::assertSame(4, $this->cli($cleanup)['deleted']);
    }

    public function testFailedSnapshotKeepsRecoveryIdentity(): void
    {
        $this->execute('CREATE TABLE {p}probe (id INT AUTO_INCREMENT PRIMARY KEY, title VARCHAR(20)) ENGINE=MyISAM');
        try {
            $this->registerProbe('probe', <<<'PHP'
                $data->add('probe', 'item', ['title' => 'probe']);
PHP);
            $file = dirname($this->configFile) . '/probe.php';
            $adapter = <<<'PHP'
    $db = $install->db;
    $install->targets['probe'] = new \Xoops\Seeder\Xoops\Target('id', [['title']], static function ($row) use ($db) {
        $table = $db->table('probe');
        $db->write("INSERT INTO $table (title) VALUES (?)", [$row['title']]);
        $id = $db->connection->insert_id;
        // Simulate a failed post-insert read with a stale projection, leaving the journal reachable.
        $db->write("ALTER TABLE $table CHANGE title label VARCHAR(20)");
        return $id;
    });
PHP;
            file_put_contents($file, str_replace(
                '    $install->manager',
                $adapter . "\n    \$install->manager",
                file_get_contents($file),
            ));
            $error = $this->cli(['--apply', '--seeder=probe'], false)['error'];
            self::assertStringContainsString('Manual recovery required', $error);
            self::assertStringContainsString('"table":"probe","id":1', $error);
            self::assertSame('1', $this->value('SELECT COUNT(*) FROM {p}probe'));
            $this->execute('ALTER TABLE {p}probe CHANGE label title VARCHAR(20)');
            self::assertSame('unverified', $this->cli(['--status'])['review']['probe:item']);
            $this->cli(['--cleanup', '--seed=27', '--confirm=delete-27'], false);
            $this->cli(['--cleanup', '--seed=27', '--adopt-changed', '--confirm=release-27']);
            self::assertSame('1', $this->value('SELECT COUNT(*) FROM {p}probe'));
            self::assertSame('0', $this->value('SELECT COUNT(*) FROM {p}seed_records'));
        } finally {
            $this->execute('DROP TABLE {p}probe');
        }
    }

    public function testSelectedTablesAndLegacyOwnership(): void
    {
        $this->site->setModuleActive('profile', true);
        $this->execute('ALTER TABLE {p}groups ENGINE=InnoDB');
        self::assertSame('transaction', $this->cli(['--seeder=groups'])['recovery']);
        $error = $this->cli(['--seeder=profile', '--apply'], false);
        self::assertStringContainsString('Missing table', $error['error']);
        self::assertSame('3', $this->value('SELECT COUNT(*) FROM {p}groups'));
        self::assertSame(3, $this->cli(['--seeder=groups', '--apply'])['generated']);
        $this->execute('ALTER TABLE {p}seed_records DROP row_fields, DROP stable_hash, DROP replay_hash');
        $rows = $this->db->execute_query("SELECT * FROM {$this->prefix}groups WHERE group_type=''");
        foreach ($rows->fetch_all(MYSQLI_ASSOC) as $row) {
            $this->db->execute_query(
                "UPDATE {$this->prefix}seed_records SET row_hash=?,record_key=SUBSTRING_INDEX(record_key,':',-1)
                    WHERE row_id=?",
                [hash('sha256', serialize($row)), $row['groupid']],
            );
        }
        self::assertSame(3, $this->cli(['--status'])['states']['unchanged']);
        self::assertStringContainsString('Legacy journal', $this->cli(['--seeder=groups'], false)['error']);
        self::assertSame(3, $this->cli(['--cleanup', '--seed=27', '--confirm=delete-27'])['deleted']);
        self::assertSame('3', $this->value('SELECT COUNT(*) FROM {p}groups'));
    }

    public function testWebConfirmationAndGuards(): void
    {
        $cleanup = ['--cleanup', '--seed=27', '--confirm=delete-27'];
        copy($this->package . '/admin/seed-admin.php', $this->site->docroot . '/seed-admin.php');
        $cookies = [];
        copy(__DIR__ . '/../fixtures/check-autoload.php', $this->site->docroot . '/check-autoload.php');
        $probe = $this->site->request('/check-autoload.php', $cookies);
        self::assertSame(200, $probe['status'], $this->site->serverLog());
        $shared = is_dir(getenv('XOOPS_CORE') . '/htdocs/xoops_lib/vendor/xoops/seeder');
        self::assertSame($shared ? 'shared' : 'optional', trim($probe['body']));
        self::assertSame(403, $this->site->request('/seed-admin.php', $cookies)['status']);
        $password = bin2hex(random_bytes(18));
        $this->db->execute_query(
            "UPDATE {$this->prefix}users SET pass=? WHERE uname='smokeadmin'",
            [password_hash($password, PASSWORD_DEFAULT)],
        );
        $this->site->request('/user.php', $cookies, ['op' => 'login', 'uname' => 'smokeadmin', 'pass' => $password]);
        if ($shared) {
            $original = file_get_contents($this->configFile);
            $load = $this->standaloneInclude();
            file_put_contents($this->configFile, str_replace('return [', "$load\nreturn [", $original));
            self::assertSame(400, $this->site->request('/seed-admin.php', $cookies)['status']);
            $this->installLoaderProbe($original, true);
            self::assertSame(400, $this->site->request('/seed-admin.php', $cookies)['status']);
            $this->installLoaderProbe($original, false);
            self::assertSame(200, $this->site->request('/seed-admin.php', $cookies)['status']);
            self::assertSame('3', $this->value('SELECT COUNT(*) FROM {p}groups'));
            self::assertSame(0, $this->db->query("SHOW TABLES LIKE '{$this->prefix}seed_runs'")->num_rows);
            file_put_contents($this->configFile, $original);
        }
        $page = $this->site->request('/seed-admin.php', $cookies);
        self::assertSame(200, $page['status'], $this->site->serverLog());
        $form = ['seeder' => 'groups', 'operation' => 'apply', 'volume' => 'small', 'seed' => '27'];
        self::assertSame(403, $this->site->request('/seed-admin.php', $cookies, $form)['status']);
        self::assertStringNotContainsString('>pm</option>', $page['body']);
        $form['confirm'] = 'apply-27';
        $page = $this->site->request('/seed-admin.php', $cookies);
        $blocked = $this->site->request('/seed-admin.php', $cookies, $this->site->token($page) + $form);
        self::assertSame(400, $blocked['status']);
        self::assertSame('3', $this->value('SELECT COUNT(*) FROM {p}groups'));
        $page = $this->site->request('/seed-admin.php', $cookies);
        $preview = ['operation' => 'preview'] + $form;
        $page = $this->site->request('/seed-admin.php', $cookies, $this->site->token($page) + $preview);
        self::assertStringContainsString('Preview only', $page['body']);
        $page = $this->site->request('/seed-admin.php', $cookies, $this->site->token($page) + $form);
        self::assertStringContainsString('Completed', $page['body'], $this->site->serverLog());
        self::assertSame(3, $this->cli($cleanup)['deleted']);
        $settings = str_replace("'test'", "'production'", file_get_contents($this->configFile));
        file_put_contents($this->configFile, $settings);
        self::assertStringContainsString('disabled', $this->cli(['--apply'], false)['error']);
    }

    #[\PHPUnit\Framework\Attributes\Group('benchmark')]
    public function testOptionalHandlerBenchmark(): void
    {
        if (!getenv('XOOPS_SEED_BENCHMARK')) {
            self::markTestSkipped('Enable XOOPS_SEED_BENCHMARK for the live volume benchmark.');
        }
        foreach ([500, 5000] as $count) {
            $start = hrtime(true);
            $result = $this->cli(['--apply', '--seeder=users', "--count=$count"]);
            $elapsed = (hrtime(true) - $start) / 1e9;
            self::assertSame($count * 3 + 3, $result['generated']);
            self::assertSame((string) ($count + 1), $this->value('SELECT COUNT(*) FROM {p}users'));
            $start = hrtime(true);
            $cleanup = $this->cli(['--cleanup', '--seed=27', '--confirm=delete-27']);
            self::assertSame($result['generated'], $cleanup['deleted']);
            fprintf(STDERR, "%d users apply %.2fs cleanup %.2fs\n", $count, $elapsed, (hrtime(true) - $start) / 1e9);
            self::assertSame('1', $this->value('SELECT COUNT(*) FROM {p}users'));
        }
    }

    #[\PHPUnit\Framework\Attributes\TestWith(['stock'])]
    #[\PHPUnit\Framework\Attributes\TestWith(['mixed'])]
    #[\PHPUnit\Framework\Attributes\TestWith(['innodb'])]
    public function testSqlSampleRequiresExplicitFreshDatabase(string $layout): void
    {
        if ($layout !== 'stock') {
            $this->execute('ALTER TABLE {p}users ENGINE=InnoDB');
            $this->execute('ALTER TABLE {p}groups_users_link ENGINE=InnoDB');
        }
        if ($layout === 'innodb') {
            foreach (['groups', 'group_permission', 'config'] as $table) {
                $this->execute("ALTER TABLE {p}$table ENGINE=InnoDB");
            }
        }
        $blocked = $layout === 'mixed' && !str_contains($this->db->server_info, 'MariaDB')
            && $this->value("SELECT @@enforce_gtid_consistency='ON' AND @@log_bin AND @@sql_log_bin") === '1';
        $grants = $this->value('SELECT COUNT(*) FROM {p}group_permission');
        $preferences = "SELECT conf_id, conf_value FROM {$this->prefix}config ORDER BY conf_id";
        $original = $this->db->query($preferences)->fetch_all();
        $sql = str_replace(
            '`xoops_',
            '`' . $this->prefix,
            file_get_contents($this->package . '/sql/sample.sql'),
        );
        $this->execute("UPDATE {p}groups SET name='Sample 27 Editors' WHERE group_type='User'");
        foreach (['collision', 'disabled', 'import', 'repeat'] as $scenario) {
            if ($scenario === 'disabled') {
                $this->execute("UPDATE {p}groups SET name='Registered' WHERE group_type='User'");
            }
            // A previous MyISAM setup write can trigger MySQL 6414 on the first staging statement.
            $import = new \mysqli(
                getenv('XOOPS_2FA_TEST_HOST') ?: '127.0.0.1',
                getenv('XOOPS_2FA_TEST_USER') ?: 'root',
                getenv('XOOPS_2FA_TEST_PASSWORD') ?: '',
                getenv('XOOPS_2FA_TEST_DATABASE'),
                (int) (getenv('XOOPS_2FA_TEST_PORT') ?: 3306),
            );
            if ($scenario !== 'disabled') {
                $import->query("SET @xoops_seed_database=DATABASE(), @xoops_seed_preferences='replace-demo-values'");
            }
            $message = '';
            foreach (preg_split('/;\R/', trim($sql)) as $statement) {
                $result = $import->query($statement);
                if ($result instanceof \mysqli_result) {
                    $message = $result->fetch_row()[0];
                }
                if ($import->warning_count) {
                    $warnings = $import->query('SHOW WARNINGS')->fetch_all();
                    if ($layout === 'mixed') {
                        foreach ($warnings as $warning) {
                            self::assertSame(6414, (int) $warning[1], substr(trim($statement), 0, 80));
                        }
                    } else {
                        self::assertSame([], $warnings, substr(trim($statement), 0, 80));
                    }
                }
                if (str_starts_with(trim($statement), 'INSERT INTO')) {
                    // Some clients issue a query between statements, resetting ROW_COUNT().
                    $import->query('SHOW WARNINGS');
                }
            }
            $import->close();
            if ($blocked && $scenario === 'import') {
                self::assertStringContainsString('GTID consistency', $message);
                self::assertSame('1', $this->value('SELECT COUNT(*) FROM {p}users'));
                self::assertSame('3', $this->value('SELECT COUNT(*) FROM {p}groups'));
                self::assertSame('2', $this->value('SELECT COUNT(*) FROM {p}groups_users_link'));
                self::assertSame($grants, $this->value('SELECT COUNT(*) FROM {p}group_permission'));
                self::assertSame($original, $this->db->query($preferences)->fetch_all());
                return;
            }
            self::assertSame($scenario === 'import', $message === 'Imported 50 sample users', $message);
            $imported = in_array($scenario, ['import', 'repeat'], true);
            self::assertSame($imported ? '51' : '1', $this->value('SELECT COUNT(*) FROM {p}users'));
        }
        $target = new \Xoops\Seeder\Testing\InMemoryTarget();
        $site = new \Xoops\Seeder\Site(42, ['system' => 1], 76);
        (new \Xoops\Seeder\SeedManager())->run(new \Xoops\Seeder\SeedConfiguration(), $site, 'users', $target(...));
        $fields = implode(',', array_keys($target->rows['users:user.1']));
        $users = $this->db->query("SELECT $fields FROM {$this->prefix}users WHERE pass='!disabled'");
        $actual = array_column($users->fetch_all(MYSQLI_ASSOC), null, 'uname');
        foreach ($target->rows as $key => $payload) {
            if (isset($payload['uname'])) {
                self::assertEquals($payload, $actual[$payload['uname']]);
            }
        }
        self::assertSame('3', $this->value("SELECT COUNT(*) FROM {p}groups g
            JOIN {p}group_permission p ON g.groupid=p.gperm_groupid
            WHERE g.group_type='' AND p.gperm_name='module_read' AND p.gperm_itemid=1"));
        self::assertSame('102', $this->value('SELECT COUNT(*) FROM {p}groups_users_link'));
        self::assertSame('6', $this->value('SELECT COUNT(*) FROM {p}groups'));
        self::assertSame('5', $this->value("SELECT COUNT(*) FROM {p}users WHERE level=0"));
        self::assertSame('25', $this->value("SELECT conf_value FROM {p}config WHERE conf_name='users_pager'"));
        $title = $this->value("SELECT conf_value FROM {p}config WHERE conf_name='sitename'");
        self::assertSame('Cedar Grove Community', $title);
    }
}
