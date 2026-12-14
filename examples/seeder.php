<?php

declare(strict_types=1);

// Copy to XOOPS_VAR_PATH/data/seeder.php and edit for one disposable site.
defined('XOOPS_ROOT_PATH') || exit;
// Core loads Composer. Only the bundled PM callback needs a file path.
$package = XOOPS_TRUST_PATH . '/vendor/xoops/seeder';
if (!class_exists(\Xoops\Seeder\SeedManager::class) || !is_file($package . '/examples/pm.php')) {
    throw new RuntimeException('Install xoops/seeder with Composer in XOOPS_TRUST_PATH.');
}

return [
    'environment' => 'disabled', // development or test
    'host' => 'localhost',
    'database' => 'xoops_sandbox',
    'prefix' => 'xoops',
    'seed' => 27,
    'volume' => 'small',
    'publisherPublishedPercent' => 0, // Publish only on an isolated test site.
    'locale' => 'en_US',
    'asOf' => 1767225600, // UTC epoch for reproducible activity dates.
    'profileFields' => [], // e.g. ['home_city' => 'city'] for a configured Profile text field
    'providers' => [], // Trusted module directories containing include/seeder.php
    'extensions' => [require $package . '/examples/pm.php'],
];
