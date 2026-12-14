# XOOPS Seeder

XOOPS Seeder 0.5.0-alpha.2 generates reproducible community data for offline development and test sites. The PHP runner has been tested on XOOPS Core 2.7.5 RC1. Start with a completed XOOPS installation, including its administrator, groups, System module and blocks. Choose the PHP runner for repeatable datasets or the standalone SQL sample for a fresh disposable site.

## Install the PHP package

Install **one copy per development or test site** with Composer in the directory identified by `XOOPS_TRUST_PATH` (normally `xoops_lib`). Core loads `vendor/autoload.php` during startup. All modules then share `xoops/seeder` and Faker. Keep the library and private data directories outside the web root. Use Composer 2.2+ and PHP 8.2+ with mysqli, mbstring and Core's required extensions.

Use a separate development site or disposable Core checkout for everyday seeding. Core tracks generated files under `xoops_lib/vendor`. Installing in a Core checkout you commit from can block pulls or accidentally include generated class maps and proxies in a Core change.

Open a shell in the site's actual library directory. Preserve the site's `composer.json` and `composer.lock`. For a fresh distribution with neither file, first copy `composer.dist.json` to `composer.json` and the matching `composer.dist.lock` to `composer.lock` if supplied.

If you already use the Publisher example, [review the dataset upgrade steps](docs/development.md#upgrading-a-dataset) first. Update both provider files together.

### Install from Packagist

To install this alpha, request its exact version. Review the changes to your site's Composer files before running the seeder.

```sh
composer require --dev "xoops/seeder:0.5.0-alpha.2"
php vendor/bin/seed.php --help
```

### Install from this checkout

Keep the local checkout outside the site's library directory. Replace the example path with your trusted checkout.

```sh
composer config repositories.seeder path /path/to/seeder
composer require --dev "xoops/seeder:@dev"
php vendor/bin/seed.php --help
```

On Windows use a path such as `C:/dev/seeder`. Composer normally links the checkout to `vendor/xoops/seeder`. Keep it available. Avoid copying files into `vendor` by hand. Core uses an authoritative Composer class map. After adding, moving or renaming classes in a linked package, run `composer dump-autoload -a` from `XOOPS_TRUST_PATH`.

If you renamed a linked checkout, run `composer config repositories.seeder path /path/to/seeder` with its new location in `XOOPS_TRUST_PATH`. Run `composer update xoops/seeder`, review the lock file changes and verify `php vendor/bin/seed.php --list` on the configured site.

A production `composer install --no-dev` omits development dependencies. For a disposable demo built with `--no-dev`, use `composer require "xoops/seeder:@dev" --update-no-dev` after configuring the local path. This makes the package a regular dependency of that demo only. Keep seeding tools, the private opt-in and the webmaster page out of production.

### Configure the site

1. Back up the test site and stop other writers. Use a dedicated test database. The account needs metadata visibility, SELECT, INSERT and DELETE for tracked data, CREATE for two InnoDB tables (`seed_records` and `seed_runs`), and INSERT and UPDATE on `seed_runs`.
2. Copy [the template](examples/seeder.php) from `vendor/xoops/seeder/examples/seeder.php` to `XOOPS_VAR_PATH/data/seeder.php`. It resolves the bundled PM callback through `XOOPS_TRUST_PATH`. No absolute package path or additional autoloader is needed. Set `environment` to `test` or `development`. Enter the exact host (including port if configured), database and prefix for that site as literal values. Keep this file out of deployments and source control. XOOPS supplies the database connection.
3. Set `XOOPS_ROOT` to the installed directory containing mainfile.php. In PowerShell use `$env:XOOPS_ROOT = 'C:/wamp64/www/demo/htdocs'`. On Unix use `export XOOPS_ROOT=/srv/demo/htdocs`. Check that the CLI can read the private XOOPS directories.

### After a Core update

Core ships generated files in `vendor`. A replacement can leave the seeder directory present while removing the class map entries or CLI proxy. Back up both site Composer files, private profiles and the database before making changes.

**Repairing the same Core release.** If the site's lock already includes the intended Core libraries and XOOPS Seeder, run `composer install` with development dependencies in `XOOPS_TRUST_PATH`. Use the checks below.

**Upgrading to a different release.** Installing from an old site lock can downgrade Core libraries even if the version constraints look unchanged. Work in a separate staging copy of the new release with a disposable database.

1. In the staging library directory, start with the new `composer.dist.json` and `composer.dist.lock` as `composer.json` and `composer.lock`. Preserve any customized files separately. If the release has no matching lock, resolve and review a fresh dependency set in staging.
2. Reapply the site's repositories, settings, requirements and development dependencies, including the [seeder installation](#install-the-php-package). For an existing dataset, use the recorded Faker version if compatible. For example, after configuring the path repository, run `composer require --dev "xoops/seeder:@dev" "fakerphp/faker:1.24.1"` for that version.
3. Compare the resulting lock with **both** the new distribution lock and the previous site lock. Check Core upgrades, local packages and any removals. Stop on unexplained changes. Verify every profile before promoting the reviewed files to a development site. Keep the previous site and database backup together for rollback.

From the matching library directory with `XOOPS_ROOT` set, substitute your seed, profile and original selection.

```sh
php vendor/bin/seed.php --list
php vendor/bin/seed.php --status --seed=27
php vendor/bin/seed.php --dry-run --seed=27 --seeder=all --size=small
```

Review unresolved records and package differences before writing. If the original plan cannot be reproduced, use a fresh seed or clean up with the original environment.

## CLI

Run these commands from `XOOPS_TRUST_PATH`. Start with `--list` and a preview. The apply commands are alternatives. The default operation previews the plan and checks for collisions. Preview and apply both check selected providers and their handler objects before inserting dependencies. Preview never calls insert or creates tracking tables.

```sh
php vendor/bin/seed.php --help
php vendor/bin/seed.php --list
php vendor/bin/seed.php --status --seed=27
php vendor/bin/seed.php --history --seed=27
php vendor/bin/seed.php --config=qa --dry-run
php vendor/bin/seed.php --dry-run --seeder=all --size=small --seed=27
php vendor/bin/seed.php --apply --count=50 --seed=27
php vendor/bin/seed.php --apply --seeder=users --size=medium --seed=27
php vendor/bin/seed.php --apply --seeder=pm --count=500 --seed=27
```

Small, medium and large mean 50, 500 and 5,000 users. The CLI accepts 1–10,000 users and seeds from 0 through 2147483647. Override the default volume and seed in the private configuration. A named configuration such as `--config=qa` selects private `data/seeder-qa.php` with the same site checks. The Composer CLI proxy and the webmaster page use the same site loader. Shared sites reject a direct checkout CLI and conflicting copies of the seeder or Faker. Check every profile and provider for leftover standalone autoloader includes. Module loaders for unrelated libraries can coexist. Use `php vendor/bin/seed.php` from the matching library directory. Progress goes to stderr. stdout returns JSON. A failed run exits with status 1. Counts refer to physical records, including memberships and grants. `generated` counts inserts before any `rolledBack` compensation. `updated` stays zero under the append-only policy.

| Selection | Result |
| --- | --- |
| groups | Three custom groups named Sample, the seed and the role (Moderators, Editors, Subscribers). |
| users | Groups, synthetic accounts, registered memberships and one sample role per user. |
| permissions | Groups and read grants for active System, Profile, PM and the System main menu when present. PM with an admin area also gets an empty PM Managers group with module-level administration. |
| profile | Users and profile rows keyed by uid when Profile is active. Standard biography, location, occupation and interests live on users. |
| pm | The registered [PM example](examples/pm.php) creates private messages between active sample users. It depends on users and permissions. |
| publisher | The [Publisher example](docs/TUTORIAL.md) creates a garden category and one article per active sample user. |
| all | Every registered seeder, once per dependency. Inactive module selections appear in `unavailable`. |

XOOPS supplies anonymous access implicitly and keeps its existing webmaster. Sample users have a non-password marker, reserved `example.invalid` addresses, disabled mail and disabled notifications. The three role names are membership labels with the same read grants. Registered users may already inherit these rights. No sample user receives administrative rights. Posts stay at zero because Core excludes private messages from the post count. The PM example calls the message handler directly so it sends no email.

### Check for missing authors before creating users

Pause other writers. A deleted member's ID can still appear on an article, comment or vote. Reusing that ID would make a new sample account appear to own the record. When a plan adds users, preview reports `missingAuthors` by table and column. `missing` counts rows with positive IDs absent from the users table. `atRisk` counts the subset in the next allocation range. Zero means anonymous and is excluded. A nonstandard auto-increment step can make the range conservative.

Apply repeats the check and stops before inserting sample data if any row is at risk. On a disposable copy, verify the original identities, restore the missing accounts or reserve their IDs by moving the next user ID above the affected range. Preview again. The check never edits content. It covers registered user references and common Publisher, NewBB and XoopsPoll author and vote columns. Inventory other modules and serialized fields separately.

### Publish a share of Publisher articles

The default is **0%** so a seed cannot expose articles to readers by surprise. The [example provider](docs/TUTORIAL.md) requires PHP 8.3+ even when Publisher itself runs on PHP 8.2. With the provider installed, preview a fresh seed from `XOOPS_TRUST_PATH`.

```sh
php vendor/bin/seed.php --seeder=publisher --size=small --seed=27 --publisher-published-percent=10 --dry-run
```

Check `itemStatus.publisher_items` for **5 published and 40 offline** articles. Replace `--dry-run` with `--apply` to write the same plan. Use `--status --seed=27` to inspect the stored counts. The CLI accepts a whole percentage from 0 through 100 and overrides the private integer setting `publisherPublishedPercent`. The webmaster page uses the private setting.

The provider rounds to the nearest article, with halves rounded up, and ranks stable report keys by a hash of the seed and key. Dates fall between registration and last login, with no expiry. Use an `asOf` no later than the test date. Category permissions still govern access. Check with a member who can read the category and a guest who cannot. Use a fresh seed when changing the percentage or the size of a mixed set, since the chosen articles and category total can change. Replay never republishes existing rows.

## Webmaster interface

Copy [the webmaster page](admin/seed-admin.php) from `vendor/xoops/seeder/admin/seed-admin.php` into the installed directory beside mainfile.php. Sign in as a webmaster and open `/seed-admin.php` relative to the site URL. Choose an available seeder and seed. Web runs are limited to the small preset (50 users). Select **Preview**, check the site identity, counts and recovery method, type `apply-27` for seed 27 and choose **Add sample data** within ten minutes. Changing the selection requires another preview. The page reports progress by seeder and a final result. Some servers buffer output. CLI handles longer runs and all cleanup. Remove the page and private opt-in when finished.

## Run history

Use `--history` for the 100 most recent attempts across all seeds, or `--history --seed=27` for that seed. After the installation checks and lock, apply and confirmed cleanup record their outcomes in the prefixed `seed_runs` table. Replays, rejected plans, rollbacks and successful cleanups remain visible. Preview, list, status and history leave no audit rows.

History retains run IDs, dates, seed, selection, versions, generation settings, counts, timing and recovery outcome. It excludes record contents, private connection settings and error messages. The display limit does not expire rows. Archive history according to your test site's retention policy. A stale `running` entry or `historyFailed` means the final outcome is uncertain in the log. Check `--status` and the database before retrying.

The site's lock file determines which Faker and XOOPS Seeder versions run. `--history` records them under `details.packages`. Compare `--status` fields `packages` (current) and `runPackages` (by original insert run ID). When available, Composer references appear separately as `details.references`, `references` and `runReferences`. A reference may be a configuration hash. Older runs may lack either map. A corrupt summary appears with `detailsInvalid: true` and `details: null` while other runs remain readable. If a plan changes, a Faker version difference is a diagnostic clue. Check the locale, epoch and seeder versions too. Restore the matching dependencies or use a fresh seed. See [reproducibility](docs/development.md#faker-and-compatibility).

The result's `warnings` map reports numeric SQL warning codes and counts observed after handler and journal writes. On MySQL 26.10, code 6414 indicates deprecated mixing of MyISAM and InnoDB. The seeder keeps its InnoDB journal and leaves your table engines alone.

## Repeat runs and cleanup

**Clean up before uninstalling modules or removing provider files.** Views and unsupported engines in tracked or referenced tables make status incomplete. Restore the original tables before cleanup. A recovery value of `none` with unresolved entries does not authorize pruning. Deactivation preserves module identity. Uninstalling can strand an entire seed. If `--status` reports `unresolved`, inspect the per-entity reasons and keys. Other entries are marked `unreviewed` because their relationships cannot be verified. Restore the matching provider, module and schema or a consistent backup. Pruning requires a verified missing row in a readable table.

Users, PM and the Publisher example use seeder version 3. Before switching versions, review [dataset upgrades](docs/development.md#upgrading-a-dataset).

A seed identifies one dataset across runs and sizes. Replay reuses unchanged journaled rows. Increasing volume adds the remaining keys. Reducing it leaves the extra records in place. Replay compares the planned fields as persisted, excluding volatile user activity (`last_login`, `posts`). A changed plan, changed stable planned value, missing row or unowned name/email collision stops the run. Use a different seed for another dataset. Database-generated IDs can differ between sites.

```sh
php vendor/bin/seed.php --cleanup --seed=27 --confirm=delete-27
```

This explicitly removes **all tracked records for seed 27**, including extensions. Keep their adapters registered. The prefixed `seed_records` journal stores run ID, seed, volume, seeder version, record ID and hashes. For example, inspect `SELECT run_id, seeder, COUNT(*) FROM xoops_seed_records WHERE seed = 27 GROUP BY run_id, seeder` with your site prefix. Cleanup verifies fingerprints and core references, then removes dependents first. Inspect new third-party relationships before cleanup. Recovery for unknown module references or an interrupted MyISAM write may require restoring the backup. The advisory lock serializes seeder runs only. A failed transactional run rolls back. On mixed engines, the runner compensates inserts from the failed run. If cleanup stops, inspect the reported key and journal before retrying. Keep edited records intact and restore a disposable snapshot when necessary. See [architecture and recovery limits](docs/architecture.md).

### Review exceptions before cleanup

Use `--status --seed=27` to inspect run IDs, counts and affected keys. Default cleanup stops before deletion on any exception. **Every command below cleans the entire seed**, deleting unchanged records and relinquishing the specified exceptions. Stop other writers, take a backup and inspect the report first.

| Additional flags for `php vendor/bin/seed.php --cleanup --seed=27` | Effect |
| --- | --- |
| `--adopt-changed --confirm=release-27` | Keep and untrack modified, volatile, unverified and referenced rows, including parents of retained children. |
| `--prune-missing --confirm=prune-27` | Forget missing rows. Other exceptions still block cleanup. |
| `--adopt-changed --prune-missing --confirm=release-all-27` | Accept both exceptions. |

An `unverified` result gives the table, ID and key for a handler insert whose snapshot or immediate recovery failed. Stop and inspect the database. The runner attempts to record an unverified journal entry if the read failed. It never deletes by ID alone. If the connection or journal failed too, restore the backup or reconcile the reported row manually before retrying. Retained rows become your responsibility. Check memberships before using retained accounts. Use a new seed afterward. Run status again after interrupted cleanup. For an older journal or a generator change, follow the [migration notes](docs/development.md#upgrading-a-dataset).

## Moving test data between sites

Direct seeding on XOOPS 2.7.4.2 is **planned**. To rehearse an upgrade today, generate the data on a supported test site and transfer a reviewed copy. Use two disposable installations with the same module versions. Disable mail, pause writers and back up both databases and uploads outside the web root. Verify you can restore them.

1. **Inventory before seeding.** Record Core, modules, Seeder and Faker versions, prefixes, row counts, upload checksums and missing author or voter IDs. Save `--list`, `--status` and `--history`. Record your seed, size, providers, publication percentage, locale and `asOf`. Run `--dry-run` on the source and resolve any risks before applying. Save the resulting status. Record any manually loaded module samples separately.
2. **Compare schemas and prepare a dry run.** Match columns, types, keys and dependent tables, including attachments, votes, ratings and images. Stop on incompatible layouts. Map prefixes and list all primary and unique key collisions. Rehearse the import on a restored copy before touching the upgrade baseline.
3. **Map identities and rights.** Verify users and groups by identity. If the source author and target tester both have UID 2, allocate a free ID for the author and rewrite every dependent reference, including memberships and serialized moderators. Preserve dangling references only if the ID will stay free. Use 0 only where the module supports anonymous ownership. Hold ambiguous records for review. Map modules by directory and blocks by module and show function. Resolve cloned and custom blocks individually. Remap both the module and item IDs in access grants.
4. **Transfer reviewed rows and files.** Export data with explicit columns. Keep the target schema, configuration, module registry, block definitions and templates. Exclude sessions, tokens and Seeder journals. The target has no Seeder ownership of imported data. Reconcile inserted, skipped and held rows. Copy referenced uploads by relative path and verify sizes and SHA-256 hashes. Resolve missing files and conflicts before proceeding.
5. **Verify and save the baseline.** Test member and guest access, offline articles, private messages, forum attachments and poll totals. Save a filled snapshot and compare the same records and files after upgrading. If counts, identity or permissions diverge unexpectedly, stop and restore the matching database and uploads together.
6. **Prepare a separate copy for sharing.** Restore into an isolated scratch site. Replace real account credentials with disposable test credentials, map mail to unique `example.invalid` addresses and use documentation IP ranges. Clear sessions, tokens, logs, online records and mail settings. Inspect free text, uploads, embedded metadata and configuration for private data. Scan the final export, verify the checksums and keep backups and private mappings out of the archive.

## Import the SQL sample

[sql/sample.sql](sql/sample.sql) is a data-only MySQL/MariaDB supplement with 50 users, 100 memberships, three groups and grants. It targets the standard 2.7.5-Beta2 installer and prefix `xoops`. For another prefix, replace the opening backtick followed by `xoops_` throughout the script, including the quoted names in the engine check, with the opening backtick and your prefix plus underscore. Use a fresh site with one administrator, three built-in groups and its active main menu. Run offline with a backup and permission to create temporary tables.

In the MySQL or MariaDB client, connect to your local disposable database. Use the actual database name in both commands. Start the client in `vendor/xoops/seeder` or the standalone checkout so `sql/sample.sql` resolves.

```sql
USE xoops_sandbox;
SET @xoops_seed_database = 'xoops_sandbox';
SOURCE sql/sample.sql
SELECT COUNT(*) FROM xoops_users;
```

Expect **Imported 50 sample users** and 51 accounts total. To explicitly replace the site title, slogan, default timezone and System users-per-page setting with the demo values, run `SET @xoops_seed_preferences = 'replace-demo-values';` in the same session immediately before SOURCE. Existing webmaster and anonymous permissions come from the installer. The sample verifies the administrator grants and resolves group, module and block IDs at import.

MySQL with GTID consistency and binary logging enabled requires the five target tables (`groups`, `users`, `groups_users_link`, `group_permission` and `config`) to use one engine for this import. The script refuses mixed targets before changing site data. Keep server settings intact and use the PHP runner for mixed sites. If a client strips executable comments, the script conservatively requires one engine on either server.

To export a new copy from the library directory, run `php vendor/bin/seed.php --export-sql > sample.sql` in a UTF-8 shell. To regenerate the repository fixture, see [standalone development](docs/development.md#test-locally). The exporter needs Composer dependencies only. Its shared subset covers users, roles, memberships and read grants. PM administration, messages, custom profile fields and the ownership journal require PHP. Run the SQL in a dedicated connection that stops on SQL errors. A failed final check requests rollback. MyISAM writes survive rollback. Close the session and restore the backup after any error. Never delete rows by matching names or copy journal IDs from another installation.

Repeat imports fail the fresh-site check. A standalone import has no PHP journal. Restore the backup to undo it or retry an interrupted import. Use a different seed when adding PHP data afterward.

## Development

Moving an existing installation? Follow the [shared installation migration](docs/development.md#move-an-existing-site-to-the-shared-installation) before switching loaders. Framework development and unit tests still work in a standalone checkout.

[Installed tests](docs/development.md#installed-site-suite) accept `XOOPS_SEEDER_TEST_*` and Core's original `XOOPS_2FA_TEST_*` settings. Start with [adding a seeder to Publisher](docs/TUTORIAL.md). See the [developer guide](docs/development.md), [Core assessment](docs/architecture.md) and [36-table inventory](docs/schema.md).
