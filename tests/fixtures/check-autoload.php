<?php

declare(strict_types=1);

use Composer\Autoload\ClassLoader;
use Xoops\Seeder\Example\MessageSeeder;
use Xoops\Seeder\SeedManager;

// Copied beside the temporary site's mainfile. Exercise a normal module request before loading private settings.
require __DIR__ . '/mainfile.php';
if (!is_dir(XOOPS_TRUST_PATH . '/vendor/xoops/seeder')) {
    echo class_exists(SeedManager::class) ? 'unexpected seeder' : 'optional';
    return;
}

if (!class_exists(SeedManager::class) || !class_exists(MessageSeeder::class) || !class_exists(Faker\Factory::class)) {
    throw new RuntimeException('Core did not autoload the seeder, bundled example and Faker.');
}
$loaders = ClassLoader::getRegisteredLoaders();
$settings = require XOOPS_VAR_PATH . '/data/seeder.php';
if (!is_callable($settings['extensions'][0] ?? null)) {
    throw new RuntimeException('Expected the PM registration callback.');
}
if (ClassLoader::getRegisteredLoaders() !== $loaders) {
    throw new RuntimeException('The shared configuration must reuse the existing Composer loader.');
}
echo 'shared';
