# Core 2.7 assessment and design

Reviewed [XOOPS/XoopsCore27 at 49e70e501](https://github.com/XOOPS/XoopsCore27/tree/49e70e501881de5b9e26909e5998b3247f9970e5), identifying itself in `htdocs/include/version.php` as **2.7.5-Beta2**. Paths below are relative to that checkout. XOOPS Seeder is an optional companion package for Core.

## Storage and identity

The authoritative [installation DDL](https://github.com/XOOPS/XoopsCore27/blob/49e70e501/htdocs/install/sql/mysql.structure.sql) defines bare lowercase table names. Db_manager adds the configured prefix. At runtime use the same connection and its prefix. The accompanying [schema inventory](schema.md) lists every installer column and index. Verify the live metadata before writing. Upgrades, storage engines, custom fields, module versions and collations vary.

| Relation | Constraints that matter to a seeder |
| --- | --- |
| users | Auto-increment uid, uname(25), name/email(60), pass(255), indexed uname and email **allow duplicates**. level 0 is inactive. Dates are Unix seconds. bio is TINYTEXT. user_intrest is the actual spelling. |
| groups | groupid identifies a row. group_type distinguishes Admin, User and Anonymous. Names are localized, nonunique and limited to 50 characters despite the object's larger limit. |
| groups_users_link | linkid identifies a membership. The (groupid, uid) index permits duplicates. Guests use the anonymous group implicitly. |
| group_permission | gperm_id identifies a grant. gperm_groupid references groups. For module_read and module_admin, gperm_itemid references modules.mid. For block_read it references newblocks.bid. system_admin uses category IDs. The owner gperm_modid is System for these rights. |
| modules, newblocks, block_module_link | Resolve active modules by dirname and active blocks by owner and template. A block's page placement and its permission are distinct. |
| config, configcategory, configoption | conf_id identifies a preference. Look up conf_modid, conf_catid and conf_name together. conf_valuetype governs conversion. Module settings use their installed mid. |
| priv_msgs | msg_id identifies a message. Both from_userid and to_userid reference users. The bundled PM handler uses this core table even though an unused pm_messages SQL file exists. |
| xoopscomments, xoopsnotifications | com_uid/not_uid and module, item, category and event belong to a real content model. Generic random item IDs would create dangling references. |

The installer in `htdocs/install/include/makedata.php` creates groups, webmaster memberships, System, menus, blocks, config, module_admin and system_admin rights. Mainfile declares the three built-in group constants. Validate these against group_type. Core permission consumers such as `XoopsUser::isAdmin()` use XoopsGroupPermHandler's default System scope (1). Detect incompatible System scope and stop. Preserve the real administrator. Grant only reads to populated sample groups. Validate that groups receiving `module_admin` or `system_admin` are empty, including on replay. Demonstrate module administration with an empty, dedicated PM Managers group if PM has an admin area. Never attach synthetic users to a matching pre-existing custom group.

## Integration points

* `htdocs/kernel/member.php` delegates new users to XoopsUserHandler, a XoopsPersistableObjectHandler. XoopsObject tracks changed fields. XoopsModelWrite cleans and quotes them, inserts new objects and returns the key. Use createUser, insertUser, createGroup, insertGroup and addUserToGroup. XoopsGroupPermHandler::insert exposes the assigned grant ID. Check each result and read back persisted rows. Broad member deletion has side effects outside this dataset.
* Profile's installer registers core fields including occupation, city, interests and biography. Its profile_profile table starts with profile_id equal to uid. Administrators can add columns through profile_field. Populate standard fields on users. ProfileSeeder uses the active Profile handler for the corresponding profile_id and relies on site defaults for optional columns. Required custom columns without defaults need a site-specific adapter.
* System's `admin/modulesadmin/modulesadmin.php` processes xoops_version.php, sqlfile, tables, config, onInstall and onUpdate. Never seed as an install or upgrade side effect. PM is opt-in through the active module and its message handler. Skip unavailable modules. External News and forum modules need version-specific adapters and valid parent IDs.
* `htdocs/xoops_lib/composer.json` requires PHP ^8.2, iconv, mbstring, Smarty 4, PSR-3, Monolog, xoops/helpers, moduletools and xoops/xmf ^1.3.4@RC. Core's `include/common.php` loads `class/xoopsload.php`, which includes `XOOPS_TRUST_PATH/vendor/autoload.php`. The installer defines `XOOPS_TRUST_PATH` as an alias of `XOOPS_PATH`. Register `xoops/seeder` once in this Composer project so its authoritative class map covers the framework, PM example and Faker. The package requires Composer's runtime API `^2.2` for version metadata and the `vendor/bin/seed.php` proxy, which supplies the same loader before CLI bootstrap. On a shared installation the CLI verifies the real package directory and site autoloader path before opening private settings. Both entry points check the loaded framework and Faker files and Composer candidates against the resolved site paths after configuration, registration and lazy preflight. Unrelated loaders remain usable. [Distinguish metadata repair from an upgrade](../README.md#after-a-core-update) to preserve Core dependency updates. Xmf Module Helper, Request and Database Tables/Migrate exist. Core already supplies the handlers, request token and connection needed here. TableLoad would bypass per-record ownership.
* Release notes specify MySQL 5.7+ and recommend 8.4+. Target mysqli, utf8mb4, MySQL and compatible MariaDB. Core's tests/phpunit.xml.dist uses PHPUnit 11, tests/bootstrap.php and tests/unit. tests/integration/site/InstalledSite.php builds a temporary installation. Use independent unit tests and a separate opt-in suite against that fixture.

## Verified combinations

The disposable installed-site suite passed on PHP 8.2.35 with MariaDB 10.11.18 and PHP 8.4.28 with MySQL 8.4.10 and 26.10.0. A Linux MySQL 8.4 container also passed targeted checks of case-sensitive identifiers, cleanup and both SQL import scenarios. It exercises both the shipped MyISAM tables and InnoDB conversions, the SQL supplement, live handlers, replay, expansion, cleanup and the webmaster page. An optional live benchmark supplements the 5,000-user in-memory test. Other Core branches and third-party module schemas require their own checks.

The shared installation was checked with PHP 8.4 and MariaDB 10.11. The PHP 8.5.13 and MySQL 26.10.0 shared run also exercised real Publisher handlers, mixed-engine refusal under GTID enforcement and late-reference cleanup checks in case mode 1. A Core project linked to the source checkout loaded the framework, PM example and Faker through one Composer loader. A separate demo installed a copy as a regular dependency with `--no-dev` and reproduced the SQL fixture. The stock Core fixture also exercised a web request with the package absent.

### MySQL mixed-engine warnings

MySQL 26.10 can emit warning 6414 when a MyISAM data write is followed by an InnoDB journal write. The CLI and run history count observed numeric warnings without storing server text. Counts cover the last statement of a handler insert and the normal journal and cleanup writes. Internal handler queries may have separate diagnostics. The installed suite rejects unexpected codes. A future server may reject mixed-engine writes, so check the suite before upgrading. Keep the ownership journal transactional.

The SQL sample checks the five target engines before inserting rows. With MySQL GTID consistency enabled and binary logging active, a mixed transaction can fail with error 1785 after a MyISAM write has persisted. The sample refuses this combination, including the optional preferences table in its check. MariaDB skips the MySQL-specific variable lookup. The PHP runner already handles mixed sites with separate writes and compensation.

Each SQL test uses a dedicated session per scenario. Stock MyISAM and converted InnoDB targets must import without warnings. The mixed test checks for unchanged rows and preferences on GTID refusal, or the same final data on compatible servers. It permits only warning 6414. The script checks persisted keys and relationships so a client issuing `SHOW WARNINGS` between statements cannot invalidate the counts.

## Shared installation and optional modules

`XOOPS_TRUST_PATH` can be outside the document root. Resolve the bundled PM callback relative to that constant. Keep the site opt-in in `XOOPS_VAR_PATH/data/seeder.php`. The adapter reads each allowed provider from `XOOPS_ROOT_PATH/modules/<dirname>/include/seeder.php`. Composer resolves framework classes. The module owns its plan and handlers. No provider runs on normal page loads or module installation.

Use a development dependency on test sites, with [explicit demo and migration options](development.md#move-an-existing-site-to-the-shared-installation). Core and ordinary module requests remain usable without the package. Keep the framework's own Composer project for development, offline exports and tests.

## Package layout and execution

| Path | Responsibility |
| --- | --- |
| src/ | Immutable input, seeded Faker, dependency ordering, record plans and result counts |
| src/Xoops/ | Site validation, handler writes, deduplication, ownership journal and reverse cleanup |
| examples/ | PM and Publisher extensions and local configuration |
| src/Testing/ | In-memory plans and reusable PHPUnit module and installed-site tests |
| bin/, admin/ | CLI for automation and a webmaster-only page for bounded interactive runs |
| sql/, tests/, docs/ | Portable sample supplement, isolated and live tests, operator and author guides |

Implement both interfaces now. The CLI owns destructive cleanup with explicit confirmation. The web page only previews and adds data. A private installation-specific opt-in binds both to a development or test database. Use one writer per prefix, deterministic logical keys, fixed UTC dates and locked dependency versions. Separate database identities from generated values. A collision with unowned data must never confer ownership.

Use a dedicated InnoDB journal with run identity, seed, configuration, seeder version, physical keys and persisted fingerprints. Keep DDL outside transactions. Use a transaction for fully transactional targets. The installer declares most tables MyISAM, so compensate completed inserts in reverse order on failure. Power loss between a MyISAM write and journaling can leave an unowned row. Require an offline disposable site and backup for recovery. Protect manually edited rows and check references before deleting. No automatic engine conversion, bulk bypass or cross-version data migrations. Use the benchmark below to evaluate proposals for a second write path.

## Decisions after the feedback review

* The manager owns registration and dependency ordering. Trusted providers add module handlers, collision keys, read policies and references. Core member handlers still need specialized adapters. Keep inactive modules out of execution while preserving reference checks. The engine has no XMF dependency.
* Core ships XMF ^1.3.4@RC. Its Tables helper returns SQL declarations where the runner needs separate length, default and nullability values. The adapter reads structured metadata instead. Module Helper resolves active modules individually. One query supplies active IDs and administration flags together. The temporary webmaster form validates exact selections and uses the Core session and token. A permanent module page would require installation and removal on each test site.
* A Core-owned CLI bootstrap that returns the factory connection and configuration without HTTP side effects would replace the package's small bootstrap. Until then, keep startup isolated and test it against the pinned checkout.
* Emit progress and per-seeder timings without a required logging dependency. SQL exports remain an offline fixture. The PHP path owns repeatable writes and never adopts a colliding account.

## Module integration and testing

The [Publisher walkthrough](TUTORIAL.md) demonstrates the module contract.

| Area | Implementation and verification |
| --- | --- |
| Module references | `ModuleReference` qualifies a local item ID by the installed module ID and optional category or permission name. Review and conditional deletion use the same predicates. Tests cover overlapping IDs, inactive modules, retained ancestors and a notification added during cleanup. |
| Preflight checks | Preview and apply run selected provider checks and resolve declared handlers in a read-only transaction before dependency inserts. Publisher rejects missing handlers and active Tag. Compatibility checks cannot guarantee that a third-party insert is free of side effects. |
| Run history | The separate InnoDB `seed_runs` table records attempts outside the dataset transaction. Tests cover replay, rollback, compensation, failed recovery and cleanup. A reporting failure after commit leaves committed rows intact. CI retains a sanitized sample from the module contract test for seven days. |
| Module tests | [Reusable PHPUnit fixtures](development.md#reproducible-phpunit-fixtures) check deterministic plans, inactive modules and installed-site behavior. PHPStan can analyze explicitly supplied providers. Real Publisher tests require a local module source tree. |

**Dataset limits.** Use `--count=10` for a small dataset. The maximum is 10,000 users. A 50,000-user stress profile, historical activity streams and module-specific discussions need separate workload and content tests. Retain handlers until a measured workload warrants another writer. Seed cleanup cannot restore a whole site or detect a production clone carrying matching private settings. Keep opt-in files out of deployment and use dedicated test databases.

**Compatibility boundary.** Today the public extension path is an `AbstractSeeder`, a trusted registration callback and explicit targets. The planning classes can be tested without XOOPS. Persistence still depends on the 2.7 factory, object handlers and mysqli. Treat XMF 2 and XOOPS 4 as future adapters requiring a tested contract. No runtime compatibility with them is claimed.

## Live handler benchmark

Run the installed-site suite with `XOOPS_SEED_BENCHMARK=1` and PHPUnit's `--filter OptionalHandlerBenchmark`. Two local Windows runs on PHP 8.4.28 and MariaDB 10.11.18 used the stock mixed engines, loopback TCP, and fresh groups and users each time. Timings include the CLI subprocess and journal. These measurements describe this machine, without a throughput guarantee.

| Users | Rows including memberships and groups | Apply | Rows/s | Cleanup |
| ---: | ---: | ---: | ---: | ---: |
| 500 | 1,503 | 4.18 s | 360 | 3.71 s |
| 5,000 | 15,003 | 38.35 s | 391 | 36.07 s |

The table shows the final run with the extra reference checks enabled. An earlier run during concurrent testing took 10.25 s to apply 500 users and 104.68 s for 5,000, with cleanup taking 10.48 s and 114.60 s respectively. The load varied between runs, so these timings cannot establish a speedup. Both runs scaled close to linearly. Use the CLI for these volumes. A future optimized writer needs equivalent handler behavior, collision checks, per-row ownership and recovery.
