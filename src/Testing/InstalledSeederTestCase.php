<?php

declare(strict_types=1);

namespace Xoops\Seeder\Testing;

use InstalledSite;
use mysqli;
use PHPUnit\Framework\TestCase;

/** Requires PHPUnit and Core's source checkout with its InstalledSite integration fixture. */
abstract class InstalledSeederTestCase extends TestCase
{
    /** @var list<string> Bare module tables created by this test under the disposable prefix. */
    protected array $fixtureTables = [];
    protected InstalledSite $site;
    protected mysqli $db;
    protected string $prefix;
    protected string $package;
    protected string $configFile;
    protected string $cliPath;

    /** @var array<string,string|false> */
    private array $originalEnvironment = [];

    protected function setUp(): void
    {
        $core = getenv('XOOPS_CORE');
        $database = getenv('XOOPS_SEEDER_TEST_DATABASE');
        if ($database === false) {
            $database = getenv('XOOPS_2FA_TEST_DATABASE');
        }
        if (!$core || !$database) {
            self::markTestSkipped('Set XOOPS_CORE and XOOPS_SEEDER_TEST_DATABASE (or XOOPS_2FA_TEST_DATABASE).');
        }
        self::assertMatchesRegularExpression('/^[a-z0-9_]+_test$/D', $database);
        require_once $core . '/tests/integration/site/InstalledSite.php';
        $this->package = dirname(__DIR__, 2);
        $vendor = $core . '/htdocs/xoops_lib/vendor';
        $shared = is_dir($vendor . '/xoops/seeder');
        if ($shared) {
            self::assertSame(
                realpath($this->package),
                realpath($vendor . '/xoops/seeder'),
                'Link the checkout under test.',
            );
        }
        $this->cliPath = $shared ? $vendor . '/bin/seed.php' : $this->package . '/bin/seed.php';
        self::assertFileExists($this->cliPath);
        $this->site = new InstalledSite('auth');
        try {
            foreach (['HOST', 'PORT', 'USER', 'PASSWORD', 'DATABASE'] as $key) {
                $value = getenv("XOOPS_SEEDER_TEST_$key");
                if ($value !== false) {
                    $name = "XOOPS_2FA_TEST_$key";
                    $this->originalEnvironment[$name] = getenv($name);
                    putenv("$name=$value");
                }
            }
            $this->site->start();
        } catch (\Throwable $error) {
            $this->restoreEnvironment();
            $this->site->stop();
            throw $error;
        }
        $this->db = $this->site->db();
        $this->prefix = $this->site->prefix . '_';
        $this->configFile = $this->site->temp . '/data/data/seeder.php';
        $host = (getenv('XOOPS_2FA_TEST_HOST') ?: '127.0.0.1') . ':' . (getenv('XOOPS_2FA_TEST_PORT') ?: '3306');
        $template = file_get_contents($this->package . '/examples/seeder.php');
        if (!$shared) {
            // A stock Core fixture has no package installed. Supply the checkout for its web process.
            $template = str_replace(
                "XOOPS_TRUST_PATH . '/vendor/xoops/seeder';",
                var_export($this->package, true) . ";\nrequire_once \$package . '/vendor/autoload.php';",
                $template,
            );
        }
        $settings = str_replace(
            ["'disabled'", "'localhost'", "'xoops_sandbox'", "'xoops'"],
            [
                "'test'",
                var_export($host, true),
                var_export($database, true),
                var_export($this->site->prefix, true),
            ],
            $template,
        );
        file_put_contents($this->configFile, $settings);
    }

    private function restoreEnvironment(): void
    {
        foreach ($this->originalEnvironment as $key => $value) {
            putenv($value === false ? $key : "$key=$value");
        }
    }

    protected function tearDown(): void
    {
        $this->restoreEnvironment();
        if (isset($this->db)) {
            try {
                foreach (['seed_runs', 'seed_records', ...$this->fixtureTables] as $table) {
                    if (!preg_match('/^[a-z][a-z0-9_]*$/D', $table)) {
                        throw new \LogicException('Invalid fixture table.');
                    }
                    $this->db->query("DROP TABLE IF EXISTS {$this->prefix}$table");
                }
            } finally {
                $this->site->stop();
            }
        }
    }

    /**
     * @param list<string> $options
     * @return array<mixed>
     */
    protected function cli(array $options, bool $success = true): array
    {
        $process = proc_open(
            [PHP_BINARY, $this->cliPath, ...$options],
            [['pipe', 'r'], ['pipe', 'w'], ['pipe', 'w']],
            $pipes,
            $this->package,
            ['XOOPS_ROOT' => $this->site->docroot] + getenv(),
            ['create_no_window' => true],
        );
        self::assertIsResource($process);
        fclose($pipes[0]);
        $output = stream_get_contents($pipes[1]);
        $errors = stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        self::assertSame($success ? 0 : 1, proc_close($process), $errors . $output);
        if (!$success) {
            return ['error' => $errors];
        }
        $result = json_decode($output, true, flags: JSON_THROW_ON_ERROR);
        $warnings = $result['warnings'] ?? [];
        self::assertSame([], array_diff_key($warnings, [6414 => true]), 'Unexpected database warning codes');
        return $result;
    }

    protected function value(string $sql): string
    {
        return (string) $this->db->query(str_replace('{p}', $this->prefix, $sql))->fetch_row()[0];
    }

    protected function execute(string $sql): void
    {
        self::assertTrue($this->db->query(str_replace('{p}', $this->prefix, $sql)));
    }

    /** @param list<string> $options */
    protected function assertRejectedBeforeWrites(array $options, string $reason): void
    {
        $before = $this->value('SELECT COUNT(*) FROM {p}groups') . '/' . $this->value('SELECT COUNT(*) FROM {p}users');
        foreach (['--dry-run', '--apply'] as $operation) {
            $error = $this->cli([$operation, ...$options], false)['error'];
            self::assertStringContainsString($reason, $error);
            self::assertStringContainsString('"generated":0', $error);
            self::assertSame(
                $before,
                $this->value('SELECT COUNT(*) FROM {p}groups') . '/' . $this->value('SELECT COUNT(*) FROM {p}users'),
            );
        }
    }

    protected function assertFreshReplay(string $name, int $count, int $seed, int $expected): void
    {
        $options = ["--seeder=$name", "--count=$count", "--seed=$seed"];
        self::assertSame($expected, $this->cli(['--dry-run', ...$options])['planned']);
        self::assertSame($expected, $this->cli(['--apply', ...$options])['generated']);
        $replay = $this->cli(['--apply', ...$options]);
        self::assertSame(0, $replay['generated']);
        self::assertSame($expected, $replay['skipped']);
    }

    protected function assertSeedRemoved(int $seed, int $expected): void
    {
        $result = $this->cli(['--cleanup', "--seed=$seed", "--confirm=delete-$seed"]);
        self::assertSame($expected, $result['deleted']);
        self::assertSame([], $this->cli(['--status', "--seed=$seed"])['states']);
    }
}
