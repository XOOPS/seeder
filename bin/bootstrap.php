<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit;
}

$root = realpath((string) getenv('XOOPS_ROOT'));
if (!getenv('XOOPS_ROOT') || !$root || !is_file($root . '/mainfile.php')) {
    throw new RuntimeException('Set XOOPS_ROOT to the installed htdocs directory.');
}

// Load the kernel without starting a web session, processing cookies or invoking page controllers.
$xoopsOption['nocommon'] = true;
$_SERVER['REQUEST_METHOD'] = 'CLI';
require __DIR__ . '/constants.php';
require $root . '/mainfile.php';
if (!defined('XOOPS_ROOT_PATH') || realpath(XOOPS_ROOT_PATH) !== $root) {
    throw new RuntimeException('Mainfile points to another site.');
}
require $root . '/include/defines.php';
require $root . '/include/version.php';
require $root . '/class/xoopsload.php';
XoopsLoad::load('xoopskernel');
$xoops = new xos_kernel_Xoops2();
require $root . '/kernel/object.php';
require $root . '/class/criteria.php';
require $root . '/class/module.textsanitizer.php';
require $root . '/include/functions.php';
require $root . '/class/database/databasefactory.php';
require $root . '/language/english/global.php';
XoopsLoad::load('preload');
XoopsLoad::load('xoopslogger');
$xoopsLogger = XoopsLogger::getInstance();
$xoopsDB = XoopsDatabaseFactory::getDatabaseConnection();
$handler = xoops_getHandler('config');
if (!$handler instanceof XoopsConfigHandler) {
    throw new RuntimeException('Configuration handler unavailable.');
}
$xoopsConfig = $handler->getConfigsByCat(XOOPS_CONF);
return $xoopsDB;
