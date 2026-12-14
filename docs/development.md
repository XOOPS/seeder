# Developing seeders

## Test locally

Run these commands from a standalone XOOPS Seeder source checkout. Install the locked dependencies with `composer install`. Run `php bin/seed.php --export-sql > sql/sample.sql` in a UTF-8 shell to regenerate the tracked fixture. Neither SQL export nor `--help` requires Core. The in-memory suite uses no XOOPS installation or database. It checks the dependency graph, roles, grants, optional modules, replay, invalid arguments and a 5,000-user population.

```sh
composer unit
composer lint
composer analyse
composer test
```

The last command combines PHPUnit, PHPStan level 6 and PSR-12. Module developers using the optional test base classes should install PHPUnit `^11.5` in their own development project. The installed-site base also needs a Core Git checkout containing `tests/integration/site/InstalledSite.php`. PHPStan scans actual Core symbols under the sibling `../XoopsCore27` or the directory named by `XOOPS_CORE`. The integration suite is separate because it creates a test site. Rector and PHPArkitect are optional external review tools. This package uses explicit constructor arguments and tests its dependency graph at runtime.

To analyze installed providers, set `XOOPS_SEEDER_MODULES` to trusted module directories separated by `;` on Windows or `:` on Unix. For example, run `$env:XOOPS_SEEDER_MODULES = "$env:XOOPS_ROOT/modules/publisher"` before `composer analyse`. PHPStan checks each `include/seeder.php` and `class/*Seeder.php` and scans `class/` for supporting declarations. Without an installed Publisher provider, the example uses a minimal analysis stub. Exercise real handlers separately.

## Optional quality checks

The [SonarCloud](../.github/workflows/sonar.yml) and [Qodana](../.github/workflows/qodana.yml) workflows run on pull requests and pushes to the main branches. You can also start either workflow from GitHub Actions. Each skips its scan when its token is unavailable, including on pull requests from forks. The existing test workflow runs independently.

- **SonarCloud** — Import the repository into SonarQube Cloud and select CI-based analysis. Disable automatic analysis to avoid duplicate scans. Set the GitHub Actions repository variables `SONAR_ORGANIZATION` and `SONAR_PROJECT_KEY` to the keys shown in the project settings. Add `SONAR_TOKEN` as an Actions secret. The workflow measures unit test coverage for `src/` with PCOV. It does not require a Core checkout or a database.
- **Qodana** — Create a PHP project in Qodana Cloud and save its project token as the Actions secret `QODANA_TOKEN`. The [PHP configuration](../qodana.yaml) installs locked dependencies and uses the recommended profile for PHP 8.2. Review the report in the workflow artifacts. The scan runs without a Core installation, so check unresolved Core symbols against the installed-site tests.
- **Scrutinizer** — Add the repository to Scrutinizer and enable repository builds. The [build](../.scrutinizer.yml) runs the project's PHPStan check on PHP 8.2 against the same pinned Core revision as GitHub Actions. PHPStan reports findings in the test log and fails the build on errors. Scrutinizer's built-in PHP analyzer is disabled because its parser rejects PHP 8.2 readonly classes.

## Move an existing site to the shared installation

1. Back up the test database, private configuration profiles and library Composer files. Check each seed with the existing CLI. [Clean up first](#upgrading-a-dataset) if you will also change generator versions, provider behavior or schemas.
2. [Install the same framework revision](../README.md#install-the-php-package) in `XOOPS_TRUST_PATH`. Verify the site's `composer.lock` resolves the expected Faker version. A consumer uses its own lock file. Run `composer dump-autoload -a` in the library directory after adding classes to a linked checkout.
3. Compare each `XOOPS_VAR_PATH/data/seeder*.php` with [the template](../examples/seeder.php). Replace the absolute package assignment with `$package = XOOPS_TRUST_PATH . '/vendor/xoops/seeder';`. Remove the standalone autoloader include. Preserve site bindings, seed, epoch, locale, provider list and extension callbacks. Refresh any copied webmaster page from the shared package.
4. From `XOOPS_TRUST_PATH`, set `XOOPS_ROOT` and run `php vendor/bin/seed.php --list`, `--status --seed=27` and a dry run with your actual selection and seed. Include `--config=NAME` for other profiles. Verify the same records and permissions before resuming writes. Switching loaders alone needs no database migration.

Keep the linked source available for as long as Composer references it. Clean up all tracked datasets before removing providers or running `composer remove --dev xoops/seeder`. Remove the temporary webmaster page and private profiles as well. A normal production install should omit development packages.

## Installed-site suite

Use a dedicated empty database whose name ends in `_test`, a local test account with DDL and DML rights including CREATE VIEW on that database, and a complete checkout of Core revision `49e70e501` with its Composer dependencies. Core's InstalledSite fixture also needs sodium, DOM, proc_open and local loopback HTTP. Supply the password in `XOOPS_SEEDER_TEST_PASSWORD`. Each `XOOPS_SEEDER_TEST_*` value overrides its `XOOPS_2FA_TEST_*` counterpart for the fixture. The harness restores the original environment after each test.

```powershell
$env:XOOPS_CORE = (Resolve-Path ../XoopsCore27).Path
$env:XOOPS_SEEDER_TEST_DATABASE = 'xoops_seeder_test'
$env:XOOPS_SEEDER_TEST_HOST = '127.0.0.1'
$env:XOOPS_SEEDER_TEST_PORT = '3306'
$env:XOOPS_SEEDER_TEST_USER = 'fixture_user'
composer integration
```

For everyday seeding and shared installation tests, use a disposable Core checkout alongside the seeder source. Core tracks generated vendor files, so keep this separate from your Core contribution branch. [Restore site dependencies after Core updates](../README.md#after-a-core-update). Follow the [local path installation](../README.md#install-from-this-checkout) in that checkout's `htdocs/xoops_lib`. Link the same source tree that runs PHPUnit. The harness checks the link, runs Core's `vendor/bin/seed.php` and uses the private template without changing the package path. The HTTP test checks framework classes before reading configuration and verifies that the template keeps the existing loaders. The CLI and webmaster page reject conflicting framework or Faker sources after reading profiles, registering providers and loading lazy handlers. Check named profiles too.

A stock Core checkout also works. In that case the harness supplies the standalone loader only to the private test configuration and runs the checkout CLI. The HTTP test verifies that ordinary requests can run without the package. CI exercises the shared installation on PHP 8.2 through 8.6 and the stock layout in a separate PHP 8.2 job. Shared jobs use `XOOPS_SEEDER_TEST_*` and pin Faker to the checkout lock for SQL comparison. The standalone job uses the older `XOOPS_2FA_TEST_*` names. The readiness loop fails after 60 attempts. Shared-site tests exercise direct CLI rejection, stale profiles, provider conflicts and unrelated loaders. Apply failures during preflight can leave a failed history entry even when no domain rows changed.

Without the checkout and database variables PHPUnit skips the installed-site suite. Each test builds a temporary copy with a random prefix. Setup uses the shipped installer and dedicated CLI subprocesses. Teardown drops the fixture tables including both tracking tables and removes the temporary site. Tests exercise the webmaster form over HTTP, PM and Profile handlers, MyISAM compensation, InnoDB rollback, collision handling, changes made outside the seeder and SQL import.

For a required run, use `php vendor/bin/phpunit --testsuite integration --exclude-group benchmark --exclude-group publisher --fail-on-skipped --fail-on-empty-test-suite`. Exclude only `benchmark` when supplying [Publisher](TUTORIAL.md#verify-real-handlers-on-a-disposable-database). The workflow verifies the expected value of `@@lower_case_table_names` and checks the SQL supplement in fresh sessions on stock, mixed and all-InnoDB targets. On MySQL with GTID consistency and binary logging, the mixed case must refuse the import and leave all five targets unchanged.

To include real Publisher in both the PHP 8.4 / MySQL 8.4 case-sensitive job and the PHP 8.5 / MySQL 26.10 case-folding job, set both repository variables `PUBLISHER_REPOSITORY` (a trusted, accessible `owner/repo` with the module at its root) and `PUBLISHER_SHA` (full 40-character commit for the compatible 2.0.0 build). With neither set, CI warns and runs the compatibility cases only. A partial pin or skipped required test fails the job.

CI sets `XOOPS_SEED_HISTORY_FILE` to a temporary JSON path. The shared-reference test exports its checked `--history` response for a successful apply, replay, rejected cleanup and completed cleanup. The workflow keeps this sample for seven days. It excludes private settings and raw diagnostic output.

## Write a module extension

Follow [MessageSeeder](../examples/MessageSeeder.php) and its [registration callback](../examples/pm.php). The class generates data independently of the CMS. The callback connects it to a real module handler. For your own provider, keep the module's plan and callback in its directory. Load only module classes with the module loader or a trusted include. Core already autoloads `Xoops\Seeder` classes from its shared Composer project. Add the registration callback to the private configuration's `extensions` array. Alternatively, set `'providers' => ['mynews']` to load a trusted module's `include/seeder.php` returning that callback. Register reference metadata even for disabled modules. Only active module seeders execute. Never invoke seeding in an installer or upgrade hook.

1. Extend `Xoops\Seeder\AbstractSeeder`. Pass a unique lowercase name, prerequisite names, an integer version and the installed module directory to its constructor. Declare `users` when referencing generated accounts. Pass every destination in `tables: ['articles']`. Live runs reject undeclared tables. Use `new SeedManager(false)` for an empty registry or `SeedManager::withCoreSeeders()` for the defaults. The manager skips disabled modules and detects unknown or cyclic dependencies.
2. In `seed(Dataset $data)`, iterate to `$data->config->count`. Use `$data->users` for typed IDs, activity and registration dates. Resolve prior keys through `$data->id("users:user.$i")`. Keys passed to `add` are local to the seeder. Legacy unqualified lookups resolve only when unambiguous. Use stable keys independent of database IDs. Each `$data->add($table, $key, $values)` returns the generated ID, a tracked ID on replay, or a placeholder in preview. Never branch on the numeric value of that placeholder.
3. Register the seeder through `$installation->manager->register(...)`. Add a `Target` keyed by the bare table name. Supply a single primary column, a list of alternative uniqueness checks (each inner list represents one composite key), and a callback that inserts exactly one new object and returns its ID. For a persistable module handler, `Target::module` checks its physical table, primary key and object errors. Declare explicit duplicate checks, even if the database has no unique index. A policy such as `$installation->policies['mynews'] = null` adds module read grants to the three sample groups. Use the shared XOOPS factory connection. Throw on failure. Do not send email, commit transactions, modify existing rows or insert untracked children.
4. Write parents before children and test cleanup with local relationships. The built-in reference checker covers Core, Profile and PM. For a module whose article rows have an author column, declare the reference in its registration callback with `$installation->references['users']['news_articles'][] = 'author_uid';`. A matching article outside the cleanup scope then blocks removal of its author. Use bare table and column names. Third-party news, forum and notification APIs depend on the installed module version, its categories and its event model.

### Check provider compatibility

For a namespaced handler, pass the factory closure and additional required object fields to [Target::handler](../src/Xoops/Target.php). The runner checks the table, primary key, collision fields and declared object fields before inserting dependencies. Use `$installation->preflight['mynews'][]` for module-specific checks. Each callback receives a `Site` and `SeedConfiguration`. Throw on incompatibility. Register it under the exact seeder name.

For per-row checks, the `Target` constructor accepts `validate: function (array $values): void`. It runs on preview, apply and replay before a tracked row can be skipped. The permission target uses this to refuse administration grants when a manager group gains members. Keep this check read-only.

A target may specify `volatile: ['views']` for an activity counter. Primary and collision keys must remain stable. Changing only a volatile field allows replay and still stops strict cleanup. Releasing ownership keeps the row. Version changes to this policy just like changes to generated fields.

Provider callbacks run before journal inspection. Target handler checks follow schema checks. Checks run for the selected dependency graph during preview and apply, inside a read-only transaction on the shared connection. Keep registration, handlers' constructors and checks side-effect free. Other connections, external services and filesystem writes are outside that transaction. Payload validation and the actual insert can still fail. Never start an enclosing transaction.

### Protect shared-table relationships

For a comment on an article, declare the article ID and the column containing the installed module ID. The optional fourth argument adds equality checks for discriminators such as notification category.

```php
use Xoops\Seeder\Xoops\ModuleReference;

$installation->references['news_articles']['xoopscomments'][] =
    new ModuleReference('com_itemid', 'mynews', 'com_modid');
$installation->references['news_articles']['xoopsnotifications'][] =
    new ModuleReference('not_itemid', 'mynews', 'not_modid', ['not_category' => 'article']);
```

Use the actual labels from your module. Status and cleanup resolve a unique module ID even for an inactive module. An unresolved module ID or missing scoped table stops cleanup. Conditional deletes recheck cross-table and self-references. A materialized list of parent keys avoids MySQL's restriction on reading the delete target directly. Stop other writers throughout the run. See the [Publisher provider](../examples/publisher/include/seeder.php) for permission scopes.

## Reproducible PHPUnit fixtures

```php
use Xoops\Seeder\SeedConfiguration;
use Xoops\Seeder\SeedManager;
use Xoops\Seeder\Site;
use Xoops\Seeder\Testing\InMemoryTarget;

$target = new InMemoryTarget();
$manager = new SeedManager();
$manager->run(
    new SeedConfiguration(count: 8, seed: 123),
    new Site(registered: 42, modules: ['system' => 1], menuBlock: null),
    'users',
    $target(...),
);
self::assertSame(42, $target->rows['users:registered.1']['groupid']);
```

For a module plan, extend [ModuleSeederTestCase](../src/Testing/ModuleSeederTestCase.php). Its `assertModulePlan($manager, $site, $name, $config)` checks the inactive module and compares two plans with the same starting IDs. Assert your own relationships on the returned target, as in the [PM test](../tests/Unit/ModuleContractTest.php).

For real writes extend [InstalledSeederTestCase](../src/Testing/InstalledSeederTestCase.php). Declare additional bare table names in `protected array $fixtureTables`. Use `$this->execute()` with `{p}` for the random prefix. Preserve parent setup and teardown. The [Publisher test](../tests/Integration/PublisherTest.php) demonstrates these assertions.

- `assertRejectedBeforeWrites($options, $reason)` checks preview and apply, zero generated records and unchanged user and group counts.
- `assertFreshReplay('publisher', 10, 712, 43)` checks the fresh preview, first apply and duplicate-free replay.
- `assertSeedRemoved(712, 43)` checks the deletion count and empty status. Verify module-specific rows and external references separately.

## Faker and compatibility

The source lock pins `fakerphp/faker` 1.24.1. The shared package accepts `^1.24.1`, so keep the site's lock file with the fixture and use `composer install` to reproduce it. Compare `composer show fakerphp/faker` with the fixture version before refreshing SQL or a golden digest. A linked checkout can change without changing its Composer version. Record its Git revision separately when sharing a dataset.

Each new `seed_runs.details` JSON object includes `packages` alongside `php`, `core` and the per-seeder `versions`. No schema change is needed. `--status` reports current versions and looks up `runPackages` for the runs still owning records, even beyond the latest 100 attempts. Expanding a dataset can add multiple owning runs. Missing metadata for an older run means its dependency versions are unknown. A plan mismatch compares locale and epoch against the ownership row and Faker against the run that inserted it. `details.references` stores Composer's optional reference strings separately from versions. Compare `references` and `runReferences` on status. A path repository may report a configuration hash, a commit or no reference. Later edits to a linked tree are invisible until Composer refreshes its metadata. The reference is informational and never determines replay eligibility. A version difference alone never authorizes a rewrite or blocks an otherwise identical replay.

`Dataset::faker($key)` seeds the configured Faker locale with the numeric seed and logical key. Call it once per record and consume the provider immediately. Use `$data->config->asOf` for every date. Faker shares PHP's global random state. Isolate parallel fixtures in separate processes. Pin composer.lock, locale, UTC epoch and seeder versions. Explicit MT19937 keeps the golden population identical across PHP 8.2–8.6. CRC32 collisions can repeat cosmetic details. Usernames also carry the seed and index. Configure `locale` (default `en_US`) and `asOf` (default 1767225600) in private settings. Verify handler byte limits for multilingual data. For an installed Profile text field, set `'profileFields' => ['home_city' => 'city']`. Supported formatters are city, word, jobTitle and sentence. A stock profile table has only profile_id. Use a new seed when changing providers, and increment the affected seeder version.

## Upgrading a dataset

**Clean up before uninstalling a module.** If a table, adapter or module ID disappears, use `--status --seed=N` to inventory unresolved keys. The remaining keys are unreviewed. Restore the original dependencies or a matching backup before cleanup. Neither `--prune-missing` nor `--adopt-changed` bypasses an incomplete reference graph.

User and PM version 3 spread logins over time and preserve message chronology by choosing which participant can send. Names without an ASCII stem now use a deterministic alias. Publisher version 3 retains the author-based dates introduced in version 2 and adds the optional published share, explicit expiry and published category total. Update both example files together. The SQL supplement and golden fixture have been regenerated. Clean existing datasets with the original providers before upgrading or choose a fresh seed. Existing data is never rewritten to match a new plan.

The new `seed_runs` history table is created automatically on the first locked write attempt. No ownership table migration is needed for this addition. Reserve both table names and grant the permissions in [the installation guide](../README.md#install-the-php-package). History starts at upgrade and cannot reconstruct earlier attempts. Back up both tables.

Older releases used bare keys, PHP-dependent random modes, different activity dates and synthetic post counts. Preserve the original journal with the database. This version allows status and strict cleanup of legacy entries using their original whole-row fingerprints. Legacy FLOAT precision or character set conversion can cause a conservative modified status. Review these records manually. The runner blocks new writes against a legacy journal. Back up the site, inspect every seed with `SELECT DISTINCT seed FROM xoops_seed_records` (substitute the actual prefix), then review and clean each dataset. If the legacy journal is empty, archive it under an unused table name before applying again. Never rename a populated journal to bypass checks. No ownership is automatically transferred. PHP 8.2 datasets from the previous release can also differ in names.

The current journal stores plan, stable-field, replay and full-row fingerprints plus the original column names. Added NULL columns are harmless. Any populated new field, even a non-NULL default, requires review. A conditional delete compares all current fields. Keep module providers available through cleanup and prevent concurrent site writes and schema changes.

For another Core release, compare its installer DDL and upgrade SQL with [the inventory](schema.md), inspect handler signatures and compare live group constants, permission scope and module schemas. Test in a clone before migrating. Clean old fixtures with their original adapters before changing a table layout. Preserve `seed_records` alongside site backups. A future repository or service container can replace the XOOPS target callbacks while retaining the pure seed classes.
