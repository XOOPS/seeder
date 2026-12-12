<?php

declare(strict_types=1);

$core = (getenv('XOOPS_CORE') ?: dirname(__DIR__, 2) . '/XoopsCore27') . '/htdocs';
$files = [
    '../tests/integration/site/InstalledSite.php',
    'class/database/database.php',
    'class/database/mysqldatabase.php',
    'class/database/databasefactory.php',
    'kernel/object.php',
    'kernel/config.php',
    'kernel/configitem.php',
    'class/xoopsload.php',
    'class/xoopskernel.php',
    'class/xoopssecurity.php',
    'class/logger/xoopslogger.php',
    'kernel/member.php',
    'kernel/user.php',
    'kernel/group.php',
    'kernel/groupperm.php',
    'modules/pm/class/message.php',
    'include/functions.php',
    'include/version.php',
    'mainfile.dist.php',
    'xoops_data/data/secure.dist.php',
];

$scan = array_map(static fn ($name) => "$core/$name", $files);
$paths = [];
$modules = [];
$directories = [];
foreach (explode(PATH_SEPARATOR, getenv('XOOPS_SEEDER_MODULES') ?: '') as $directory) {
    if ($directory === '') {
        continue;
    }
    $root = realpath($directory);
    if (!$root || !is_file("$root/include/seeder.php") || !is_dir("$root/class")) {
        throw new RuntimeException("Expected a module with include/seeder.php and class/ in $directory.");
    }
    $modules[basename($root)] = true;
    $directories[] = "$root/class";
    $paths[] = "$root/include/seeder.php";
    foreach (glob("$root/class/*Seeder.php") ?: [] as $file) {
        $paths[] = $file;
    }
}
if (!isset($modules['publisher'])) {
    $scan[] = __DIR__ . '/fixtures/publisher.stub';
}
return ['parameters' => ['scanFiles' => $scan, 'scanDirectories' => $directories, 'paths' => $paths]];
