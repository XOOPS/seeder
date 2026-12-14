#!/usr/bin/env php
<?php

declare(strict_types=1);

use Xoops\Seeder\SeedConfiguration;
use Xoops\Seeder\Xoops\Installation;
use Xoops\Seeder\Xoops\Runner;
use Xoops\Seeder\Xoops\RunHistory;

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit;
}

$autoload = $GLOBALS['_composer_autoload_path'] ?? dirname(__DIR__) . '/vendor/autoload.php';
if (!is_file($autoload)) {
    fwrite(STDERR, "Run composer install first. On XOOPS use php vendor/bin/seed.php in XOOPS_TRUST_PATH.\n");
    exit(1);
}
require_once $autoload;

$command = isset($GLOBALS['_composer_autoload_path']) ? 'vendor/bin/seed.php' : 'bin/seed.php';
$usage = <<<HELP
Set XOOPS_ROOT to the installed htdocs and configure XOOPS_VAR_PATH/data/seeder.php.
php $command [--seeder=all] [--count=50 | --size=small|medium|large] [--seed=27] [--dry-run | --apply]
php $command --cleanup --seed=27 --confirm=delete-27
php $command --list | --status [--seed=27] | --history [--seed=27] | --export-sql
For the Publisher example, add --publisher-published-percent=0..100 (default 0).
Add --config=NAME to use private data/seeder-NAME.php for this site.
After --status use --cleanup with --adopt-changed (--confirm=release-27),
--prune-missing (--confirm=prune-27) or both (--confirm=release-all-27).
Preview is the default. Runs are append-only, updated stays zero.
Cleanup removes the entire tracked seed, across all volumes.
HELP;

try {
    if (!isset($argv)) {
        throw new RuntimeException('CLI arguments are unavailable. Enable register_argc_argv for PHP CLI.');
    }

    $options = [];
    $pattern = '/^--(?:(apply|dry-run|cleanup|list|status|history|export-sql|adopt-changed|prune-missing)'
        . '|(seeder|count|size|seed|confirm|config|publisher-published-percent)=(.+))$/D';
    foreach (array_slice($argv, 1) as $option) {
        if ($option === '--help') {
            echo $usage, PHP_EOL;
            exit(0);
        }
        if (!preg_match($pattern, $option, $match)) {
            throw new InvalidArgumentException($usage);
        }
        $key = $match[1] ?: $match[2];
        if (isset($options[$key])) {
            throw new InvalidArgumentException("Repeated option: $key");
        }
        $options[$key] = $match[3] ?? true;
    }
    if (isset($options['export-sql']) && count($options) === 1) {
        echo \Xoops\Seeder\SqlSample::render();
        exit(0);
    }
    $profile = $options['config'] ?? null;
    unset($options['config']);
    $allowed = match (true) {
        isset($options['cleanup']) => ['cleanup', 'seed', 'confirm', 'adopt-changed', 'prune-missing'],
        isset($options['list']) => ['list'],
        isset($options['history']) => ['history', 'seed'],
        isset($options['status']) => ['status', 'seed'],
        default => ['apply', 'dry-run', 'seeder', 'count', 'size', 'seed', 'publisher-published-percent'],
    };
    if (
        array_diff(array_keys($options), $allowed)
        || ($profile !== null && !preg_match('/^[a-zA-Z0-9_-]{1,40}$/D', $profile))
        || isset($options['dry-run'], $options['apply'])
        || (isset($options['cleanup']) && !isset($options['seed'], $options['confirm']))
    ) {
        throw new InvalidArgumentException($usage);
    }
    if (
        isset($options['count'], $options['size'])
        || (isset($options['count']) && !ctype_digit($options['count']))
        || (isset($options['size']) && !isset(SeedConfiguration::SIZES[$options['size']]))
    ) {
        throw new InvalidArgumentException($usage);
    }

    $percent = $options['publisher-published-percent'] ?? null;
    if ($percent !== null && (!ctype_digit($percent) || (int) $percent > 100)) {
        throw new InvalidArgumentException('Expected a whole Publisher percentage from 0 to 100.');
    }

    $xoopsDB = require __DIR__ . '/bootstrap.php';
    $vendor = XOOPS_TRUST_PATH . '/vendor';
    if (
        is_dir($vendor . '/xoops/seeder') && (
            realpath(dirname(__DIR__)) !== realpath($vendor . '/xoops/seeder')
            || realpath($autoload) !== realpath($vendor . '/autoload.php')
        )
    ) {
        throw new RuntimeException('Shared installation detected. Run php vendor/bin/seed.php in XOOPS_TRUST_PATH.');
    }
    $path = XOOPS_VAR_PATH . '/data/seeder' . ($profile === null ? '' : "-$profile") . '.php';
    if (!is_file($path)) {
        throw new RuntimeException('Seeder disabled. Install the private configuration first.');
    }
    $settings = Installation::loadSettings($path);
    if ($percent !== null) {
        $settings['publisherPublishedPercent'] = (int) $percent;
    }
    $config = SeedConfiguration::parse(
        (string) ($options['count'] ?? $options['size'] ?? $settings['volume'] ?? 'small'),
        (string) ($options['seed'] ?? $settings['seed'] ?? 27),
        $settings,
    );
    $install = new Installation($xoopsDB, $settings);
    $runner = new Runner($install);
    if (isset($options['cleanup'])) {
        $mode = match (true) {
            isset($options['adopt-changed'], $options['prune-missing']) => 'release-all',
            isset($options['adopt-changed']) => 'release',
            isset($options['prune-missing']) => 'prune',
            default => 'strict',
        };
        $result = $runner->cleanup($config->seed, $options['confirm'], $mode);
    } elseif (isset($options['list'])) {
        $unavailable = [];
        $available = array_keys($install->manager->order('all', $install->site(), $unavailable));
        $result = compact('available', 'unavailable');
        if ($install->missingProviders) {
            $result['missingProviders'] = $install->missingProviders;
        }
    } elseif (isset($options['history'])) {
        $result = (new RunHistory($install->db))->recent(isset($options['seed']) ? $config->seed : null);
    } elseif (isset($options['status'])) {
        $result = $runner->status($config->seed);
    } else {
        $result = $runner->run(
            $config,
            $options['seeder'] ?? 'all',
            !isset($options['apply']),
            static function (string $name): void {
                fwrite(STDERR, "Running $name\n");
            },
        );
    }
    echo json_encode($result, JSON_THROW_ON_ERROR), PHP_EOL;
} catch (Throwable $error) {
    if (isset($runner->result)) {
        fwrite(STDERR, json_encode($runner->result) . PHP_EOL);
    }
    $reason = $error instanceof mysqli_sql_exception ? 'Database error ' . $error->getCode() : $error->getMessage();
    fwrite(STDERR, $reason . PHP_EOL);
    exit(1);
}
