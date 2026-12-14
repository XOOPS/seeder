<?php

declare(strict_types=1);

namespace Xoops\Seeder\Xoops;

use Closure;
use Composer\Autoload\ClassLoader;
use Faker\Factory;
use ReflectionClass;
use RuntimeException;
use Xoops\Seeder\SeedConfiguration;
use Xoops\Seeder\ModulePolicies;
use Xoops\Seeder\SeedManager;
use Xoops\Seeder\Site;

final class Installation
{
    public readonly Database $db;
    public readonly SeedManager $manager;
    /** @var array<string,string|null> */
    public array $policies = ModulePolicies::DEFAULTS;
    /** @var array<string,Target> */
    public array $targets = [];
    /** @var array<string,array<int,string>> Stored status codes by table, including disabled providers. */
    public array $statusLabels = [];

    /** @var array<string,list<Closure(Site,SeedConfiguration):void>> */
    public array $preflight = [];
    /** @var list<string> */
    public array $missingProviders = [];

    /** @var array<string,array<string,list<string|ModuleReference>>> */
    public array $references = [
        'users' => [
            'groups_users_link' => ['uid'], 'priv_msgs' => ['from_userid', 'to_userid'],
            'avatar_user_link' => ['user_id'], 'xoopscomments' => ['com_uid'],
            'xoopsnotifications' => ['not_uid'], 'online' => ['online_uid'],
            'tokens' => ['uid'], 'user_2fa' => ['uid'], 'profile_profile' => ['profile_id'],
        ],
        'groups' => [
            'groups_users_link' => ['groupid'], 'group_permission' => ['gperm_groupid'],
            'profile_visibility' => ['user_group', 'profile_group'],
        ],
    ];

    /** @return array<string,mixed> */
    public static function loadSettings(string $path): array
    {
        $settings = require $path;
        self::checkPackages();
        return $settings;
    }

    /** A module can register its own loader, but must not supply a different seeder or Faker. */
    private static function checkPackages(): void
    {
        $vendor = XOOPS_TRUST_PATH . '/vendor';
        if (!is_dir($vendor . '/xoops/seeder')) {
            return;
        }
        $sources = [
            self::class => 'xoops/seeder/src/Xoops/Installation.php',
            SeedManager::class => 'xoops/seeder/src/SeedManager.php',
            Factory::class => 'fakerphp/faker/src/Faker/Factory.php',
        ];
        foreach ($sources as $class => $file) {
            $expected = realpath("$vendor/$file");
            $loaded = (new ReflectionClass($class))->getFileName();
            $message = "Conflicting source for $class. Use the site's shared Composer installation.";
            if (!$expected || !$loaded || realpath($loaded) !== $expected) {
                throw new RuntimeException($message);
            }
            // A newly prepended loader can still shadow classes that have not yet loaded.
            foreach (ClassLoader::getRegisteredLoaders() as $loader) {
                $candidate = $loader->findFile($class);
                if ($candidate !== false && realpath($candidate) !== $expected) {
                    throw new RuntimeException($message);
                }
            }
        }
    }

    /** @param array<string,mixed> $settings */
    public function __construct(\XoopsMySQLDatabase $db, array $settings)
    {
        $this->db = new Database($db);
        $this->manager = SeedManager::withCoreSeeders($settings['profileFields'] ?? []);
        $checks = [
            'environment' => in_array($settings['environment'] ?? null, ['development', 'test'], true),
            'configured database' => ($settings['database'] ?? null) === XOOPS_DB_NAME,
            'host' => ($settings['host'] ?? null) === XOOPS_DB_HOST,
            'prefix' => ($settings['prefix'] ?? null) === $db->prefix(),
            'connected database' => $this->db->canonical($this->db->rows('SELECT DATABASE() AS db')[0]['db'])
                === $this->db->canonical(XOOPS_DB_NAME),
            'XOOPS version' => str_starts_with(XOOPS_VERSION, 'XOOPS 2.7.'),
            'factory connection' => $db === \XoopsDatabaseFactory::getDatabaseConnection(),
        ];
        foreach ($checks as $check => $valid) {
            if (!$valid) {
                throw new RuntimeException("Seeder disabled. Check $check.");
            }
        }
        $members = xoops_getHandler('member');
        $permissions = xoops_getHandler('groupperm');
        if (!($members instanceof \XoopsMemberHandler) || !($permissions instanceof \XoopsGroupPermHandler)) {
            throw new RuntimeException('Required core handlers unavailable.');
        }
        $this->targets['groups'] = new Target('groupid', [['name']], static function ($values) use ($members): int {
            $group = $members->createGroup();
            $group->setVars($values);
            return Target::checked($group, $members->insertGroup($group), 'groupid');
        });
        $this->targets['users'] = new Target(
            'uid',
            [['uname'], ['email']],
            static function ($values) use ($members): int {
                $user = $members->createUser();
                $user->setVars($values);
                return Target::checked($user, $members->insertUser($user), 'uid');
            },
            volatile: ['last_login', 'posts'],
        );
        $this->targets['profile_profile'] = Target::module(
            $this->db,
            'profile',
            'profile',
            'profile_profile',
            'profile_id',
            [['profile_id']],
        );
        $this->targets['groups_users_link'] = new Target(
            'linkid',
            [['groupid', 'uid']],
            static function ($values) use ($members): int {
                $link = $members->addUserToGroup($values['groupid'], $values['uid']);
                return $link ? (int) $link->getVar('linkid') : 0;
            },
        );
        $this->targets['group_permission'] = new Target(
            'gperm_id',
            [['gperm_groupid', 'gperm_modid', 'gperm_name', 'gperm_itemid']],
            static function ($values) use ($permissions): int {
                $grant = $permissions->create();
                $grant->setVars($values);
                return Target::checked($grant, $permissions->insert($grant), 'gperm_id');
            },
            validate: function (array $values): void {
                if (
                    in_array($values['gperm_name'] ?? '', ['module_admin', 'system_admin'], true)
                    && $this->db->rows(
                        'SELECT 1 FROM ' . $this->db->table('groups_users_link') . ' WHERE groupid = ? LIMIT 1',
                        [$values['gperm_groupid']],
                    )
                ) {
                    throw new RuntimeException('Administration group must be empty.');
                }
            },
        );
        $extensions = $settings['extensions'] ?? [];
        foreach ($settings['providers'] ?? [] as $module) {
            if (!is_string($module) || !preg_match('/^[a-z][a-z0-9_]*$/D', $module)) {
                throw new RuntimeException('Invalid provider directory.');
            }
            // Register reference metadata even when the module is temporarily disabled.
            $path = XOOPS_ROOT_PATH . "/modules/$module/include/seeder.php";
            if (!is_file($path)) {
                $this->missingProviders[] = $module;
                continue;
            }
            $extensions[] = require $path;
        }
        foreach ($extensions as $register) {
            if (!is_callable($register)) {
                throw new RuntimeException('Invalid seeder registration callback.');
            }
            $existing = $this->targets;
            $register($this);
            foreach ($existing as $name => $target) {
                if (($this->targets[$name] ?? null) !== $target) {
                    throw new RuntimeException("Cannot replace target $name.");
                }
            }
        }
        self::checkPackages();
        foreach ($this->preflight as $name => $checks) {
            if (!$this->manager->has($name)) {
                throw new RuntimeException("Unregistered seeder in preflight: $name.");
            }
        }
        foreach ($this->targets as $name => $target) {
            if (
                in_array($name, ['seed_records', 'seed_runs'], true)
                || !preg_match('/^[a-z][a-z0-9_]*$/D', $name)
            ) {
                throw new RuntimeException('Invalid target registration.');
            }
            $this->db->table($name);
        }
    }

    /** @param array<string,\Xoops\Seeder\AbstractSeeder> $ordered */
    public function checkPlan(array $ordered, Site $site, SeedConfiguration $config, Journal $journal): bool
    {
        $connection = $this->db->connection;
        if (!$connection->begin_transaction(MYSQLI_TRANS_START_READ_ONLY)) {
            throw new RuntimeException('Could not start read-only compatibility checks.');
        }
        try {
            foreach ($ordered as $seeder) {
                foreach ($this->preflight[$seeder->name] ?? [] as $check) {
                    $check($site, $config);
                }
            }
            self::checkPackages();
            $atomic = $journal->open($ordered);
            $checked = [];
            foreach ($ordered as $seeder) {
                foreach ($seeder->tables as $name) {
                    $target = $this->targets[$name] ?? throw new RuntimeException("Missing adapter: $name");
                    if (!isset($checked[$name]) && $target->preflight !== null) {
                        ($target->preflight)();
                        $checked[$name] = true;
                    }
                }
            }
            self::checkPackages();
            return $atomic;
        } finally {
            if (!$connection->rollback()) {
                throw new RuntimeException('Could not close the preflight transaction.');
            }
        }
    }

    /** Include disabled modules. Zero means no unique match. */
    public function moduleId(string $dirname): int
    {
        $rows = $this->db->rows(
            'SELECT mid FROM ' . $this->db->table('modules') . ' WHERE dirname = ?',
            [$dirname],
        );
        return count($rows) === 1 ? (int) $rows[0]['mid'] : 0;
    }

    public function site(): Site
    {
        $groups = $this->db->table('groups');
        $roles = ['Admin' => XOOPS_GROUP_ADMIN, 'User' => XOOPS_GROUP_USERS, 'Anonymous' => XOOPS_GROUP_ANONYMOUS];
        foreach ($roles as $type => $id) {
            $rows = $this->db->rows("SELECT group_type FROM $groups WHERE groupid = ?", [$id]);
            if (($rows[0]['group_type'] ?? null) !== $type) {
                throw new RuntimeException("Unexpected built-in group: $type");
            }
        }
        $modules = [];
        $admin = [];
        $sql = 'SELECT dirname, mid, hasadmin FROM ' . $this->db->table('modules') . ' WHERE isactive = 1';
        foreach ($this->db->rows($sql) as $row) {
            if (isset($modules[$row['dirname']])) {
                throw new RuntimeException('Ambiguous module directory.');
            }
            $modules[$row['dirname']] = (int) $row['mid'];
            $admin[$row['dirname']] = (bool) $row['hasadmin'];
        }
        if (($modules['system'] ?? null) !== 1) {
            throw new RuntimeException('System scope differs from the 2.7 permission API.');
        }
        $sql = 'SELECT bid FROM ' . $this->db->table('newblocks')
            . ' WHERE mid = ? AND isactive = 1 AND template = ? ORDER BY bid LIMIT 1';
        $block = $this->db->rows($sql, [$modules['system'], 'system_block_mainmenu.tpl']);
        return new Site(
            (int) XOOPS_GROUP_USERS,
            $modules,
            isset($block[0]) ? (int) $block[0]['bid'] : null,
            $admin,
            $this->policies,
        );
    }
}
