-- XOOPS 2.7.5-Beta2, prefix xoops, en_US, seed 27, epoch 2026-01-01 UTC.
-- Offline, freshly installed disposable site only. Use a dedicated connection. See README.md.
-- Set @xoops_seed_database to your test database name in this session first.
-- Existing preferences change only with @xoops_seed_preferences = 'replace-demo-values'.
-- Generated with php bin/seed.php --export-sql. No ownership journal. Restore a backup after partial MyISAM writes.
SET NAMES utf8mb4;
CREATE TEMPORARY TABLE seed27_roles AS
SELECT name, description, group_type FROM `xoops_groups` WHERE 1 = 0;
INSERT INTO seed27_roles (name, description, group_type) VALUES
{{roles}};

CREATE TEMPORARY TABLE seed27_people AS
SELECT u.name, u.uname, u.email, u.pass, u.user_avatar, u.user_regdate, u.last_login, u.level, u.user_from, u.user_occ, u.user_intrest, u.bio, CAST(u.timezone_offset AS SIGNED) AS timezone_offset, u.posts, u.umode, u.user_mailok, u.notify_method, g.name AS sample_group FROM `xoops_users` u CROSS JOIN `xoops_groups` g WHERE 1 = 0;
INSERT INTO seed27_people (name, uname, email, pass, user_avatar, user_regdate, last_login, level, user_from, user_occ, user_intrest, bio, timezone_offset, posts, umode, user_mailok, notify_method, sample_group) VALUES
{{people}};

SET @registered = (SELECT groupid FROM `xoops_groups` WHERE group_type = 'User');
SET @webmasters = (SELECT groupid FROM `xoops_groups` WHERE group_type = 'Admin');
SET @guests = (SELECT groupid FROM `xoops_groups` WHERE group_type = 'Anonymous');
SET @system = (SELECT mid FROM `xoops_modules` WHERE dirname = 'system' AND isactive = 1);
SET @menu = (SELECT MIN(bid) FROM `xoops_newblocks`
             WHERE mid = @system AND isactive = 1 AND template = 'system_block_mainmenu.tpl');
SET @people = (SELECT COUNT(*) FROM seed27_people);
-- Default to strict if a client strips executable comments. MariaDB skips the MySQL 50700 check.
SET @strict_gtid = 1
    /*!50700 AND (@@GLOBAL.enforce_gtid_consistency = 'ON' AND @@GLOBAL.log_bin AND @@SESSION.sql_log_bin) */
    /*M! AND 0 */;
-- Keep quoted identifiers here for prefix replacement.
SET @gtid_blocked = @strict_gtid AND NOT (
    SELECT COUNT(*) = 5 AND COUNT(ENGINE) = 5 AND COUNT(DISTINCT ENGINE) = 1
    FROM information_schema.TABLES
    WHERE TABLE_SCHEMA = DATABASE() AND CONCAT('`', TABLE_NAME, '`') IN
        ('`xoops_groups`', '`xoops_users`', '`xoops_groups_users_link`', '`xoops_group_permission`', '`xoops_config`')
);
SET @ready = (
    NOT @gtid_blocked
    AND CAST(@xoops_seed_database AS BINARY) = CAST(DATABASE() AS BINARY)
    AND NOT EXISTS (SELECT 1 FROM `xoops_groups` g JOIN seed27_roles s ON g.name = s.name)
    AND (SELECT COUNT(*) FROM `xoops_modules` WHERE isactive = 1 AND dirname IN ('pm','profile'))
        = (SELECT COUNT(DISTINCT dirname) FROM `xoops_modules` WHERE isactive = 1 AND dirname IN ('pm','profile'))
    AND @system = 1 AND @registered > 0 AND @webmasters > 0 AND @guests > 0
    AND @menu IS NOT NULL
    AND (SELECT COUNT(*) FROM `xoops_groups`) = 3
    AND (SELECT COUNT(*) FROM `xoops_users`) = 1
    AND @people = 50
    AND EXISTS (SELECT 1 FROM `xoops_groups_users_link` l JOIN `xoops_users` u ON u.uid = l.uid
                WHERE l.groupid = @webmasters)
    AND EXISTS (SELECT 1 FROM `xoops_group_permission` WHERE gperm_groupid = @webmasters
                AND gperm_modid = @system AND gperm_itemid = @system AND gperm_name = 'module_admin')
    AND EXISTS (SELECT 1 FROM `xoops_group_permission` WHERE gperm_groupid = @webmasters
                AND gperm_modid = @system AND gperm_name = 'system_admin')
    AND NOT EXISTS (SELECT 1 FROM `xoops_users` u JOIN seed27_people s ON u.uname = s.uname OR u.email = s.email)
);

SET @expected_grants = (SELECT COUNT(*) * 3 FROM `xoops_modules`
                        WHERE isactive = 1 AND dirname IN ('system','pm','profile'));
SET @replace = CAST(@xoops_seed_preferences AS BINARY) <=> CAST('replace-demo-values' AS BINARY);
START TRANSACTION;
INSERT INTO `xoops_groups` (name, description, group_type)
SELECT name, description, group_type FROM seed27_roles WHERE @ready = 1;
SET @ready = @ready AND (SELECT COUNT(*) = 3 AND COUNT(DISTINCT s.name) = 3
    FROM seed27_roles s JOIN `xoops_groups` g ON g.name = s.name AND g.group_type = s.group_type);

INSERT INTO `xoops_users` (name, uname, email, pass, user_avatar, user_regdate, last_login, level, user_from, user_occ, user_intrest, bio, timezone_offset, posts, umode, user_mailok, notify_method)
SELECT name, uname, email, pass, user_avatar, user_regdate, last_login, level, user_from, user_occ, user_intrest, bio, timezone_offset, posts, umode, user_mailok, notify_method FROM seed27_people WHERE @ready = 1;
SET @ready = @ready AND (SELECT COUNT(*) = 50 AND COUNT(DISTINCT s.uname) = 50
    FROM seed27_people s JOIN `xoops_users` u ON u.uname = s.uname AND u.email = s.email);

INSERT INTO `xoops_groups_users_link` (uid, groupid)
SELECT u.uid, g.groupid FROM seed27_people s
JOIN `xoops_users` u ON s.uname = u.uname AND s.email = u.email
JOIN `xoops_groups` g ON g.groupid = @registered OR g.name = s.sample_group
WHERE @ready = 1;
SET @ready = @ready AND (SELECT COUNT(*) = 100 AND COUNT(DISTINCT l.uid, l.groupid) = 100
    FROM seed27_people s JOIN `xoops_users` u ON u.uname = s.uname AND u.email = s.email
    JOIN `xoops_groups` g ON g.groupid = @registered OR g.name = s.sample_group
    JOIN `xoops_groups_users_link` l ON l.uid = u.uid AND l.groupid = g.groupid);

INSERT INTO `xoops_group_permission` (gperm_groupid, gperm_modid, gperm_itemid, gperm_name)
SELECT DISTINCT g.groupid, @system, m.mid, 'module_read'
FROM seed27_people s JOIN `xoops_groups` g ON g.name = s.sample_group
JOIN `xoops_modules` m ON m.isactive = 1 AND m.dirname IN ('system','pm','profile')
WHERE @ready = 1;
SET @ready = @ready AND (SELECT COUNT(*) = @expected_grants
    AND COUNT(DISTINCT p.gperm_groupid, p.gperm_itemid) = @expected_grants
    FROM seed27_roles s JOIN `xoops_groups` g ON g.name = s.name
    JOIN `xoops_group_permission` p ON p.gperm_groupid = g.groupid
    JOIN `xoops_modules` m ON m.mid = p.gperm_itemid AND m.isactive = 1
    WHERE m.dirname IN ('system','pm','profile') AND p.gperm_modid = @system AND p.gperm_name = 'module_read');
INSERT INTO `xoops_group_permission` (gperm_groupid, gperm_modid, gperm_itemid, gperm_name)
SELECT DISTINCT g.groupid, @system, @menu, 'block_read'
FROM seed27_people s JOIN `xoops_groups` g ON g.name = s.sample_group WHERE @ready = 1;
SET @ready = @ready AND (SELECT COUNT(*) = 3 AND COUNT(DISTINCT g.groupid) = 3
    FROM seed27_roles s JOIN `xoops_groups` g ON g.name = s.name
    JOIN `xoops_group_permission` p ON p.gperm_groupid = g.groupid
    WHERE p.gperm_itemid = @menu AND p.gperm_modid = @system AND p.gperm_name = 'block_read');

-- Opt in separately to these three General preferences and one System module preference.
UPDATE `xoops_config` SET conf_value = CASE conf_name
    WHEN 'sitename' THEN 'Cedar Grove Community'
    WHEN 'slogan' THEN 'Local projects and events'
    WHEN 'default_TZ' THEN '0'
    WHEN 'users_pager' THEN '25'
END
WHERE @ready = 1 AND @replace = 1
AND ((conf_modid = 0 AND conf_catid = 1 AND conf_name IN ('sitename','slogan','default_TZ'))
    OR (conf_modid = @system AND conf_catid = 0 AND conf_name = 'users_pager'));
SET @ready = @ready AND (@replace = 0 OR (
    SELECT COUNT(*) = 4 AND COUNT(DISTINCT conf_name) = 4 FROM `xoops_config`
    WHERE (conf_modid = 0 AND conf_catid = 1 AND (
        (conf_name = 'sitename' AND CAST(conf_value AS BINARY) = CAST('Cedar Grove Community' AS BINARY))
        OR (conf_name = 'slogan' AND CAST(conf_value AS BINARY) = CAST('Local projects and events' AS BINARY))
        OR (conf_name = 'default_TZ' AND conf_value = '0')))
    OR (conf_modid = @system AND conf_catid = 0 AND conf_name = 'users_pager' AND conf_value = '25')
));
SET @finish = IF(@ready = 1, 'COMMIT', 'ROLLBACK');
PREPARE seed_finish FROM @finish;
EXECUTE seed_finish;
DEALLOCATE PREPARE seed_finish;
SELECT CASE
    WHEN @gtid_blocked THEN 'Import refused. MySQL GTID consistency requires one target engine. Use the PHP runner.'
    WHEN @ready = 1 THEN 'Imported 50 sample users'
    ELSE 'Import refused or incomplete. Check the prerequisites and backup.'
END AS result;
DROP TEMPORARY TABLE seed27_people, seed27_roles;
SET @xoops_seed_database = NULL, @xoops_seed_preferences = NULL;
