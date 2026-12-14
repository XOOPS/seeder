# Add XOOPS Seeder to a module using Publisher

Build a module-owned seeder that creates **one community garden category and one article per active sample author, offline by default**. With ten generated accounts, expect nine articles. The example registers with XOOPS Seeder through two files in Publisher. It leaves the module's installer, normal page requests, permissions and existing articles alone.

## 1. Check the module you have

This walkthrough targets **Publisher 2.0.0** in `htdocs/modules/publisher` and XOOPS Core 2.7.5-Beta2. The tested build identifies itself as 2.0.0 Alpha.1. Use PHP 8.3+ for this Publisher build. Its manifest lists 8.2, but its handlers use typed class constants such as `private const string TABLE`. The standalone seeder supports PHP 8.2. Check older Publisher releases and renamed clones separately.

Start with a backed-up, **offline test site**. Install and activate Publisher normally. Use a build without active Tag integration. Publisher's item handler can update Tag records after inserting the article, even when you supply no tags. Those writes would bypass the journal.

Follow the [shared Composer setup](../README.md#install-the-php-package) once per site. Run the site commands in the actual `XOOPS_TRUST_PATH` directory, even if you renamed or moved `xoops_lib`. Set `XOOPS_ROOT` to the directory containing `mainfile.php`. After configuring the private opt-in, check the installation.

```sh
composer show xoops/seeder
php vendor/bin/seed.php --list
```

Use the site's `vendor/bin/seed.php` proxy throughout. After a Core upgrade, [restore the shared installation](../README.md#after-a-core-update) before running Publisher again. Core loads `XOOPS_TRUST_PATH/vendor/autoload.php`. Publisher can import `Xoops\Seeder\AbstractSeeder` and `Xoops\Seeder\Dataset` directly. Keep the two Publisher files below in the module. They are loaded only when the private configuration selects the provider. Normal module pages need no Composer setup and should work with the package absent.

If your module displays an optional tool link, check `class_exists(\Xoops\Seeder\SeedManager::class)` after XOOPS startup before referencing a seeder class. This check only detects availability. Retain the webmaster, environment and confirmation checks for execution.

Inspect the installed `sql/mysql.sql`, `class/CategoryHandler.php`, `class/ItemHandler.php` and `class/Constants.php` before copying code. Check these names against the live schema.

| Entity | Bare table | Primary key | Relationships |
| --- | --- | --- | --- |
| Category | `publisher_categories` | `categoryid` | `parentid` points to a category, with 0 for a root. `moderator` can identify a user. |
| Article | `publisher_items` | `itemid` | `categoryid` points to its category and `uid` to its author. |
| Attachments and ratings | `publisher_files`, `publisher_rating` | `fileid`, `ratingid` | Both can refer to items and users. This example creates neither. |

## 2. Describe the records

Start in `XOOPS_TRUST_PATH/vendor/xoops/seeder/examples/publisher`. Copy [class/PublisherSeeder.php](../examples/publisher/class/PublisherSeeder.php) to **`modules/publisher/class/PublisherSeeder.php`**. Publisher's autoloader maps the namespace to its `class/` directory. Review existing files before copying. Keep the generation logic independent of the CMS.

The constructor tells the manager which module must be active, which dependencies to run and which tables to validate.

```php
parent::__construct(
    name: 'publisher',
    dependencies: ['users'],
    version: 3,
    module: 'publisher',
    tables: ['publisher_categories', 'publisher_items'],
);
```

In the [generation loop](../examples/publisher/class/PublisherSeeder.php), follow the category ID from `$data->add('publisher_categories', 'garden', ...)` into each article's `categoryid`. The author ID comes from `$data->users`. The loop skips inactive accounts and draws each report date between registration and last login.

- The framework calls `seed(Dataset $data): void`. The runner collects counts. There is no per-seeder `run(): SeedResult` method to implement.
- `users` already depends on `groups`. The roster includes newly inserted and reused IDs. Always use the ID returned by `add()`, even during preview, when it can be a negative placeholder.
- The seeder name qualifies each local key. An extension depending on `publisher` can resolve `$data->id('publisher:garden')`. The roster index stays stable as the volume grows. Excluding IDs and the current time from Faker keys keeps the same report reproducible.
- Use the module's **item** status constant. Offline reports do not count as published articles. `asOf` supplies a fixed UTC reference time. The category uses the start of the current user generator's three-year window.

## 3. Register the handlers and references

From that same example directory, copy [include/seeder.php](../examples/publisher/include/seeder.php) to **`modules/publisher/include/seeder.php`**. The private provider loader invokes the returned callback. Register the seeder, checks, targets and references without writing data. Keep handler resolution lazy so cleanup can still inspect records while the module is disabled.

The callback adds a check to `$site->preflight['publisher'][]`. Registration requires the plan class directly. The callback checks Tag, the module loader, handler files and PHP before opening the journal. Only a selected Publisher plan loads the module autoloader. Preview and apply then check the schema and create blank handler objects in the same read-only transaction. For example, the category target declares the key, collision checks, loader and additional required fields.

```php
$site->targets['publisher_categories'] = Target::handler(
    $site->db,
    'publisher_categories',
    'categoryid',
    [['short_url'], ['name']],
    static fn () => Helper::getInstance()->getHandler('Category'),
    ['parentid', 'description', 'created', 'total', 'meta_description', 'meta_keywords'],
);
```

The [PM example](../examples/pm.php) uses `Target::module()`, which delegates to Core's legacy `xoops_getModuleHandler()`. This Publisher build resolves namespaced handlers through its XMF-based `Helper`. Its item handler returns a success flag. `Target::checked()` checks object errors and reads the assigned key. Casting the success flag to an integer would give the wrong item ID.

Publisher can regenerate the category slug from its name. The example supplies the same slug this build persists (`community-garden-712` for seed 712), so the collision check tests the right value. Verify that mapping when changing the category name or Publisher version.

Each target inserts exactly one new row. The two inner arrays for items mean **either** a matching slug **or** a matching title blocks an unowned insert. Use one inner array with several fields for a composite collision check. The supported primary key is a single integer column.

References run from **parent table → child table → child column**. Include tables the seeder never writes. Otherwise, for example, a later attachment could lose its article during cleanup. Keep registrations available until all tracked datasets are retired.

Shared tables need extra context. Add the module discriminator and, for notifications or permissions, the category or right name. These lines from the provider illustrate both cases.

```php
$site->references['publisher_items']['xoopscomments'][] =
    new ModuleReference('com_itemid', 'publisher', 'com_modid');
$site->references['publisher_items']['xoopsnotifications'][] =
    new ModuleReference('not_itemid', 'publisher', 'not_modid', ['not_category' => 'item']);
```

A comment on Publisher item 7 protects that article, its author and its category during cleanup. A comment on item 7 in another module has no effect on that article. The full example also distinguishes category notifications and the four Publisher permission names.

## 4. Enable the provider on one test site

In the existing private `XOOPS_VAR_PATH/data/seeder.php`, replace the empty providers setting or append `publisher` to the list. Preserve the PM callback and the exact host, database, prefix and environment settings in [the private template](../examples/seeder.php). Keep the shared loader provided by Core. A Publisher loader for module classes is fine. Conflicting copies of Faker or the seeder in a profile, provider or lazy handler stop execution. Do not require a second `vendor/autoload.php` inside Publisher or the private file.

```php
'providers' => ['publisher'],
```

Use only trusted module directories. The PHP file is loaded even when its module is disabled. The `module: 'publisher'` declaration controls whether generation runs. Do not register the same callback again through `extensions`, or call the seeder from an installation hook.

## 5. Preview, apply and replay

Run from `XOOPS_TRUST_PATH`. Pick an unused seed for the exercise. If 712 is already in use, replace it throughout, including the confirmation string.

```sh
php vendor/bin/seed.php --list
php vendor/bin/seed.php --status --seed=712
php vendor/bin/seed.php --seeder=publisher --count=10 --seed=712 --dry-run
php vendor/bin/seed.php --seeder=publisher --count=10 --seed=712 --apply
php vendor/bin/seed.php --seeder=publisher --count=10 --seed=712 --apply
php vendor/bin/seed.php --status --seed=712
```

Check that `publisher` is available and the initial status shows no tracked rows. If replay reports a changed plan, compare `packages` and `runPackages` in `--status`, inspect optional `references` and `runReferences`, review locale and epoch and check the [Faker and provider versions](development.md#faker-and-compatibility). Stop on an unexpected plan. Preview checks target tables, column constraints and existing collisions. It does **not** invoke insertion handlers. Run a small real apply on the disposable site to verify their dependencies.

| Phase | Expected result for a fresh seed |
| --- | --- |
| Preview | `planned = 43`, with no inserts |
| First apply | `generated = 43` across 3 groups, 10 users, 20 memberships, 1 category and 9 articles |
| Repeat apply | `skipped = 43`, `generated = 0` |
| Status | `states.unchanged = 43` |

In Publisher administration, look for **Community garden (712)** and offline reports. For a mixed set, choose a fresh seed and [set the published percentage](../README.md#publish-a-share-of-publisher-articles) for preview, apply and replay. With ten users and 50%, expect five published reports and four offline. This example grants no category access. Check the results below with the default percentage. To verify relationships in SQL, substitute your actual prefix for `xoops_`. The query should return 9.

```sql
SELECT COUNT(*) AS valid_reports
FROM xoops_seed_records r
JOIN xoops_publisher_items i ON i.itemid = r.row_id
JOIN xoops_publisher_categories c ON c.categoryid = i.categoryid
JOIN xoops_users u ON u.uid = i.uid
WHERE r.seed = 712 AND r.entity = 'publisher_items'
  AND c.short_url = 'community-garden-712'
  AND i.datesub BETWEEN u.user_regdate AND u.last_login
  AND i.notifypub = 0 AND u.level = 1;
```

For a browser preview, use the [webmaster page](../README.md#webmaster-interface) and select `publisher`. Its small preset generates 50 accounts, so the ten-account counts above apply only to the CLI exercise.

## 6. Test the plan without a database

Save the following as `check-publisher.php` in a temporary development directory. Run `php /path/to/check-publisher.php` from `XOOPS_TRUST_PATH` with `XOOPS_ROOT` set. This isolated script runs outside the XOOPS bootstrap, so it explicitly loads the site's Composer autoloader and Publisher's own class loader. These IDs are simulated inputs to the test.

```php
<?php

declare(strict_types=1);

use Xoops\Seeder\SeedConfiguration;
use Xoops\Seeder\SeedManager;
use Xoops\Seeder\Site;
use Xoops\Seeder\Testing\InMemoryTarget;
use XoopsModules\Publisher\Constants;
use XoopsModules\Publisher\PublisherSeeder;

require getcwd() . '/vendor/autoload.php';
require getenv('XOOPS_ROOT') . '/modules/publisher/preloads/autoloader.php';

$manager = SeedManager::withCoreSeeders();
$manager->register(new PublisherSeeder());
$site = new Site(42, ['system' => 1, 'publisher' => 18], null);
$target = new InMemoryTarget(501);
$manager->run(new SeedConfiguration(10, 712), $site, 'publisher', $target(...));

$article = $target->rows['publisher:report.1'];
if (
    count($target->rows) !== 43
    || $article['uid'] !== $target->ids['users:user.1']
    || $article['categoryid'] !== $target->ids['publisher:garden']
    || $article['status'] !== Constants::PUBLISHER_STATUS_OFFLINE
    || isset($target->rows['publisher:report.9'])
) {
    throw new RuntimeException('Unexpected Publisher plan.');
}
echo "Publisher plan OK\n";
```

For PHPUnit, extend [ModuleSeederTestCase](../src/Testing/ModuleSeederTestCase.php) and use `$this->assertModulePlan($manager, $site, 'publisher', new SeedConfiguration(10, 712))` to get a target after checking disabled-module behavior and deterministic plans.

### Verify real handlers on a disposable database

Switch to the standalone XOOPS Seeder source checkout for PHPUnit and PHPStan. Follow the [installed-site setup](development.md#installed-site-suite) first. Point `XOOPS_PUBLISHER` at a trusted Publisher 2.0.0 source tree. The [integration test](../tests/Integration/PublisherTest.php) copies module files and the bundled provider into Core's temporary site, loads four prefixed tables and checks replay, relationships, comment protection and cleanup. The source module stays untouched.

```powershell
$env:XOOPS_PUBLISHER = "$env:XOOPS_ROOT/modules/publisher"
php vendor/bin/phpunit --testsuite integration --filter PublisherTest
```

The real handler test skips without the module source or PHP 8.3+. The missing-handler and active-Tag cases run with the standard Core fixture. To analyze your own installed provider after copying both example files, set `$env:XOOPS_SEEDER_MODULES = $env:XOOPS_PUBLISHER` and run `composer analyse`.

## 7. Clean up safely

**Clean up before uninstalling Publisher.** Keep the plan class, callback, module registration and tables available. Deactivating Publisher preserves its ID. If `--status` reports unresolved entries, restore the provider and matching schema or a consistent backup. A renamed table may still contain the records.

Return to `XOOPS_TRUST_PATH` and use the same private configuration. Stop other writers and inspect `--status` again. **Cleanup covers the entire seed**, including dependencies and other modules that used it.

```sh
php vendor/bin/seed.php --status --seed=712
php vendor/bin/seed.php --cleanup --seed=712 --confirm=delete-712
php vendor/bin/seed.php --status --seed=712
php vendor/bin/seed.php --history --seed=712
```

Expect 43 deletions for the unchanged exercise and no remaining tracked records for that seed. History retains the two applies and cleanup. Only then remove the provider setting and the two files, if no other dataset uses them.

- If a report was edited or acquired an attachment, inspect the [recovery options](../README.md#review-exceptions-before-cleanup). Never remove records by title or slug.
- Review any links your installation adds beyond the registered scopes. If a comment, notification or grant protects a row, inspect it before proceeding. Keep the module registered through cleanup, even when inactive.
- Publisher's sample schema uses MyISAM. Compensation can undo verified inserts after ordinary errors, but a process interruption may require restoring the backup. Cleanup uses exact SQL deletes and does not run Publisher's file or tag deletion hooks.
- When changing record meaning, update the seeder version and use a fresh seed. Read the [migration notes](development.md#upgrading-a-dataset) before changing handlers or schemas.
