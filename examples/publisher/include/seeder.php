<?php

declare(strict_types=1);

use Xoops\Seeder\Site;
use Xoops\Seeder\Xoops\Installation;
use Xoops\Seeder\Xoops\ModuleReference;
use Xoops\Seeder\Xoops\Target;
use XoopsModules\Publisher\Helper;
use XoopsModules\Publisher\PublisherSeeder;

defined('XOOPS_ROOT_PATH') || exit;
require_once dirname(__DIR__) . '/class/PublisherSeeder.php';

return static function (Installation $site): void {
    $site->manager->register(new PublisherSeeder());

    $site->preflight['publisher'][] = static function (Site $plan): void {
        if (isset($plan->modules['tag'])) {
            throw new RuntimeException('Use a test site without active Tag integration.');
        }
        $loader = dirname(__DIR__) . '/preloads/autoloader.php';
        if (!is_file($loader)) {
            throw new RuntimeException('Missing Publisher autoloader.');
        }
        foreach (['Category', 'Item'] as $kind) {
            if (!is_file(dirname(__DIR__) . "/class/{$kind}Handler.php")) {
                throw new RuntimeException("Missing Publisher $kind handler.");
            }
        }
        if (PHP_VERSION_ID < 80300) {
            throw new RuntimeException('These Publisher handlers require PHP 8.3 or newer.');
        }
        require_once $loader;
    };

    $site->targets['publisher_categories'] = Target::handler(
        $site->db,
        'publisher_categories',
        'categoryid',
        [['short_url'], ['name']],
        static fn () => Helper::getInstance()->getHandler('Category'),
        ['parentid', 'description', 'created', 'total', 'meta_description', 'meta_keywords'],
    );
    $site->targets['publisher_items'] = Target::handler(
        $site->db,
        'publisher_items',
        'itemid',
        [['short_url'], ['title']],
        static fn () => Helper::getInstance()->getHandler('Item'),
        [
            'categoryid', 'uid', 'summary', 'body', 'datesub', 'dateexpire', 'status', 'meta_keywords',
            'meta_description', 'dohtml', 'cancomment', 'notifypub',
        ],
    );

    // Status must also work when the module autoloader is inactive.
    $site->statusLabels['publisher_items'] = [2 => 'published', 3 => 'offline'];

    $site->references['users']['publisher_categories'][] = 'moderator';
    $site->references['users']['publisher_items'][] = 'uid';
    $site->references['users']['publisher_files'][] = 'uid';
    $site->references['users']['publisher_rating'][] = 'uid';
    $site->references['publisher_categories']['publisher_categories'][] = 'parentid';
    $site->references['publisher_categories']['publisher_items'][] = 'categoryid';
    $site->references['publisher_items']['publisher_files'][] = 'itemid';
    $site->references['publisher_items']['publisher_rating'][] = 'itemid';

    $site->references['publisher_items']['xoopscomments'][] =
        new ModuleReference('com_itemid', 'publisher', 'com_modid');
    foreach (['item' => 'publisher_items', 'category' => 'publisher_categories'] as $type => $table) {
        $site->references[$table]['xoopsnotifications'][] =
            new ModuleReference('not_itemid', 'publisher', 'not_modid', ['not_category' => $type]);
    }
    $rights = [
        'publisher_categories' => ['category_read', 'category_moderation', 'item_submit'],
        'publisher_items' => ['item_read'],
    ];
    foreach ($rights as $table => $names) {
        foreach ($names as $name) {
            $site->references[$table]['group_permission'][] =
                new ModuleReference('gperm_itemid', 'publisher', 'gperm_modid', ['gperm_name' => $name]);
        }
    }
};
