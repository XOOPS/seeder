-- XOOPS 2.7.5-Beta2, prefix xoops, en_US, seed 27, epoch 2026-01-01 UTC.
-- Offline, freshly installed disposable site only. Use a dedicated connection. See README.md.
-- Set @xoops_seed_database to your test database name in this session first.
-- Existing preferences change only with @xoops_seed_preferences = 'replace-demo-values'.
-- Generated with php bin/seed.php --export-sql. No ownership journal. Restore a backup after partial MyISAM writes.
SET NAMES utf8mb4;
CREATE TEMPORARY TABLE seed27_roles AS
SELECT name, description, group_type FROM `xoops_groups` WHERE 1 = 0;
INSERT INTO seed27_roles (name, description, group_type) VALUES
('Sample 27 Moderators', 'Synthetic community Moderators', ''),
('Sample 27 Editors', 'Synthetic community Editors', ''),
('Sample 27 Subscribers', 'Synthetic community Subscribers', '');

CREATE TEMPORARY TABLE seed27_people AS
SELECT u.name, u.uname, u.email, u.pass, u.user_avatar, u.user_regdate, u.last_login, u.level, u.user_from, u.user_occ, u.user_intrest, u.bio, CAST(u.timezone_offset AS SIGNED) AS timezone_offset, u.posts, u.umode, u.user_mailok, u.notify_method, g.name AS sample_group FROM `xoops_users` u CROSS JOIN `xoops_groups` g WHERE 1 = 0;
INSERT INTO seed27_people (name, uname, email, pass, user_avatar, user_regdate, last_login, level, user_from, user_occ, user_intrest, bio, timezone_offset, posts, umode, user_mailok, notify_method, sample_group) VALUES
('Sienna Monahan', 'siennam_r_1', 'siennam_r_1@example.invalid', '!disabled', 'avatars/blank.gif', 1755152288, 1763156726, 1, 'Port Broderickberg', 'Radiologic Technician', 'gardening', 'I live in Port Broderickberg and enjoy gardening. I help organize our monthly meetup.', -5, 0, 'flat', 0, 0, 'Sample 27 Moderators'),
('Derrick Kassulke', 'derrickk_r_2', 'derrickk_r_2@example.invalid', '!disabled', 'avatars/blank.gif', 1711268972, 1767004871, 1, 'South Rozellafort', 'Public Health Social Worker', 'photography', 'I live in South Rozellafort and enjoy photography. Always looking for a new weekend project.', 2, 0, 'flat', 0, 0, 'Sample 27 Editors'),
('Wilhelm Bahringer', 'wilhelmb_r_3', 'wilhelmb_r_3@example.invalid', '!disabled', 'avatars/blank.gif', 1761130447, 1765660533, 1, 'Lake Elvis', 'CEO', 'design', 'I live in Lake Elvis and enjoy design. Always looking for a new weekend project.', -6, 0, 'flat', 0, 0, 'Sample 27 Editors'),
('Davonte Rosenbaum', 'davonter_r_4', 'davonter_r_4@example.invalid', '!disabled', 'avatars/blank.gif', 1718338351, 1751512898, 1, 'Nolanbury', 'Psychiatrist', 'gardening', 'I live in Nolanbury and enjoy gardening. Always looking for a new weekend project.', -7, 0, 'flat', 0, 0, 'Sample 27 Subscribers'),
('Letitia Luettgen', 'letitial_r_5', 'letitial_r_5@example.invalid', '!disabled', 'avatars/blank.gif', 1740767097, 1766827529, 1, 'South Ozella', 'Pile-Driver Operator', 'design', 'I live in South Ozella and enjoy design. I help organize our monthly meetup.', -6, 0, 'flat', 0, 0, 'Sample 27 Subscribers'),
('Dalton Hegmann', 'daltonh_r_6', 'daltonh_r_6@example.invalid', '!disabled', 'avatars/blank.gif', 1708625194, 1761090557, 1, 'Port Alanna', 'Maintenance Worker', 'music', 'I live in Port Alanna and enjoy music. I help organize our monthly meetup.', -8, 0, 'flat', 0, 0, 'Sample 27 Subscribers'),
('Nellie Mohr', 'nelliem_r_7', 'nelliem_r_7@example.invalid', '!disabled', 'avatars/blank.gif', 1690111170, 1709364009, 1, 'West Camilla', 'Social Science Research Assistant', 'design', 'I live in West Camilla and enjoy design. I write short tutorials for beginners.', -8, 0, 'flat', 0, 0, 'Sample 27 Subscribers'),
('Jamaal Shanahan', 'jamaals_r_8', 'jamaals_r_8@example.invalid', '!disabled', 'avatars/blank.gif', 1692067465, 1762159969, 1, 'Armaniberg', 'Highway Maintenance Worker', 'hiking', 'I live in Armaniberg and enjoy hiking. I write short tutorials for beginners.', -7, 0, 'flat', 0, 0, 'Sample 27 Subscribers'),
('Annie Herman', 'annieh_r_9', 'annieh_r_9@example.invalid', '!disabled', 'avatars/blank.gif', 1707681411, 0, 0, 'New Lionel', 'Personnel Recruiter', 'design', 'I live in New Lionel and enjoy design. I help organize our monthly meetup.', -7, 0, 'flat', 0, 0, 'Sample 27 Subscribers'),
('Rachael Schaden', 'rachaels_r_10', 'rachaels_r_10@example.invalid', '!disabled', 'avatars/blank.gif', 1676340444, 1712063960, 1, 'West Kennyfort', 'Tax Preparer', 'hiking', 'I live in West Kennyfort and enjoy hiking. Always looking for a new weekend project.', -6, 0, 'flat', 0, 0, 'Sample 27 Subscribers'),
('Darryl Emard', 'darryle_r_11', 'darryle_r_11@example.invalid', '!disabled', 'avatars/blank.gif', 1709824190, 1715266629, 1, 'Lake Danykaton', 'Supervisor of Customer Service', 'cycling', 'I live in Lake Danykaton and enjoy cycling. I write short tutorials for beginners.', -7, 0, 'flat', 0, 0, 'Sample 27 Moderators'),
('Tia Bosco', 'tiab_r_12', 'tiab_r_12@example.invalid', '!disabled', 'avatars/blank.gif', 1687878364, 1766839560, 1, 'Elsaview', 'Farm Labor Contractor', 'design', 'I live in Elsaview and enjoy design. I write short tutorials for beginners.', 0, 0, 'flat', 0, 0, 'Sample 27 Editors'),
('Dell Ullrich', 'dellu_r_13', 'dellu_r_13@example.invalid', '!disabled', 'avatars/blank.gif', 1740517287, 1766845975, 1, 'Kobeburgh', 'Answering Service', 'design', 'I live in Kobeburgh and enjoy design. I write short tutorials for beginners.', -5, 0, 'flat', 0, 0, 'Sample 27 Editors'),
('Evangeline Kuhlman', 'evangelin_r_14', 'evangelin_r_14@example.invalid', '!disabled', 'avatars/blank.gif', 1684260732, 1702344181, 1, 'Port Georgettemouth', 'Textile Dyeing Machine Operator', 'cycling', 'I live in Port Georgettemouth and enjoy cycling. I write short tutorials for beginners.', -8, 0, 'flat', 0, 0, 'Sample 27 Subscribers'),
('Timmy Labadie', 'timmyl_r_15', 'timmyl_r_15@example.invalid', '!disabled', 'avatars/blank.gif', 1679459287, 1766629319, 1, 'Wisozkmouth', 'Emergency Medical Technician and Paramedic', 'photography', 'I live in Wisozkmouth and enjoy photography. I joined to share ideas with other volunteers.', -6, 0, 'flat', 0, 0, 'Sample 27 Subscribers'),
('Orie Muller', 'oriem_r_16', 'oriem_r_16@example.invalid', '!disabled', 'avatars/blank.gif', 1675979544, 1750894425, 1, 'Percivalport', 'Forest Fire Fighter', 'hiking', 'I live in Percivalport and enjoy hiking. I help organize our monthly meetup.', -6, 0, 'flat', 0, 0, 'Sample 27 Subscribers'),
('Golden Walter', 'goldenw_r_17', 'goldenw_r_17@example.invalid', '!disabled', 'avatars/blank.gif', 1706487020, 1767050250, 1, 'Cummingsstad', 'Telephone Station Installer and Repairer', 'hiking', 'I live in Cummingsstad and enjoy hiking. I joined to share ideas with other volunteers.', 2, 0, 'flat', 0, 0, 'Sample 27 Subscribers'),
('Kirstin Braun', 'kirstinb_r_18', 'kirstinb_r_18@example.invalid', '!disabled', 'avatars/blank.gif', 1686773297, 0, 0, 'Uptonville', 'Sound Engineering Technician', 'hiking', 'I live in Uptonville and enjoy hiking. Always looking for a new weekend project.', -7, 0, 'flat', 0, 0, 'Sample 27 Subscribers'),
('Damien Corwin', 'damienc_r_19', 'damienc_r_19@example.invalid', '!disabled', 'avatars/blank.gif', 1724373464, 1763499351, 1, 'Babymouth', 'Personal Service Worker', 'design', 'I live in Babymouth and enjoy design. I help organize our monthly meetup.', 2, 0, 'flat', 0, 0, 'Sample 27 Subscribers'),
('Lavada Shanahan', 'lavadas_r_20', 'lavadas_r_20@example.invalid', '!disabled', 'avatars/blank.gif', 1760589221, 1764611142, 1, 'Trompton', 'Historian', 'hiking', 'I live in Trompton and enjoy hiking. Always looking for a new weekend project.', -8, 0, 'flat', 0, 0, 'Sample 27 Subscribers'),
('Sterling Spinka', 'sterlings_r_21', 'sterlings_r_21@example.invalid', '!disabled', 'avatars/blank.gif', 1674815548, 1766796646, 1, 'North Clementton', 'Nuclear Equipment Operation Technician', 'hiking', 'I live in North Clementton and enjoy hiking. I joined to share ideas with other volunteers.', 0, 0, 'flat', 0, 0, 'Sample 27 Moderators'),
('Maya Wolf', 'mayaw_r_22', 'mayaw_r_22@example.invalid', '!disabled', 'avatars/blank.gif', 1761186447, 1764212358, 1, 'Port Elias', 'Child Care', 'design', 'I live in Port Elias and enjoy design. I help organize our monthly meetup.', -5, 0, 'flat', 0, 0, 'Sample 27 Editors'),
('Theresia Aufderhar', 'theresiaa_r_23', 'theresiaa_r_23@example.invalid', '!disabled', 'avatars/blank.gif', 1689451173, 1703475002, 1, 'Herzogborough', 'Chemical Equipment Controller', 'photography', 'I live in Herzogborough and enjoy photography. I write short tutorials for beginners.', 2, 0, 'flat', 0, 0, 'Sample 27 Editors'),
('Murphy O''Reilly', 'murphyo_r_24', 'murphyo_r_24@example.invalid', '!disabled', 'avatars/blank.gif', 1690513437, 1767164932, 1, 'Lake Kaseystad', 'Loading Machine Operator', 'cycling', 'I live in Lake Kaseystad and enjoy cycling. I help organize our monthly meetup.', -5, 0, 'flat', 0, 0, 'Sample 27 Subscribers'),
('Arnulfo Ankunding', 'arnulfoa_r_25', 'arnulfoa_r_25@example.invalid', '!disabled', 'avatars/blank.gif', 1691106472, 1766890419, 1, 'Rippinbury', 'Occupational Therapist', 'design', 'I live in Rippinbury and enjoy design. Always looking for a new weekend project.', -5, 0, 'flat', 0, 0, 'Sample 27 Subscribers'),
('Dannie Mraz', 'danniem_r_26', 'danniem_r_26@example.invalid', '!disabled', 'avatars/blank.gif', 1710662348, 1767209233, 1, 'Rubyeborough', 'Library Science Teacher', 'gardening', 'I live in Rubyeborough and enjoy gardening. I write short tutorials for beginners.', -5, 0, 'flat', 0, 0, 'Sample 27 Subscribers'),
('Carol Olson', 'carolo_r_27', 'carolo_r_27@example.invalid', '!disabled', 'avatars/blank.gif', 1713621843, 0, 0, 'Waelchimouth', 'Marketing Manager', 'design', 'I live in Waelchimouth and enjoy design. I write short tutorials for beginners.', -8, 0, 'flat', 0, 0, 'Sample 27 Subscribers'),
('Merle Schmeler', 'merles_r_28', 'merles_r_28@example.invalid', '!disabled', 'avatars/blank.gif', 1764480598, 1766713138, 1, 'Vandervortfurt', 'Construction Manager', 'gardening', 'I live in Vandervortfurt and enjoy gardening. I joined to share ideas with other volunteers.', -8, 0, 'flat', 0, 0, 'Sample 27 Subscribers'),
('Harley Emard', 'harleye_r_29', 'harleye_r_29@example.invalid', '!disabled', 'avatars/blank.gif', 1711201226, 1767079651, 1, 'Elmirabury', 'Typesetting Machine Operator', 'music', 'I live in Elmirabury and enjoy music. I help organize our monthly meetup.', -7, 0, 'flat', 0, 0, 'Sample 27 Subscribers'),
('Hoyt Boehm', 'hoytb_r_30', 'hoytb_r_30@example.invalid', '!disabled', 'avatars/blank.gif', 1705295435, 1756924483, 1, 'Arturoshire', 'Ceiling Tile Installer', 'photography', 'I live in Arturoshire and enjoy photography. I help organize our monthly meetup.', 1, 0, 'flat', 0, 0, 'Sample 27 Subscribers'),
('Rashad Volkman', 'rashadv_r_31', 'rashadv_r_31@example.invalid', '!disabled', 'avatars/blank.gif', 1695696793, 1766866850, 1, 'Wisozkbury', 'Waiter', 'gardening', 'I live in Wisozkbury and enjoy gardening. I joined to share ideas with other volunteers.', 2, 0, 'flat', 0, 0, 'Sample 27 Moderators'),
('Karianne Cole', 'kariannec_r_32', 'kariannec_r_32@example.invalid', '!disabled', 'avatars/blank.gif', 1754521927, 1766673255, 1, 'Kyramouth', 'Production Planning', 'photography', 'I live in Kyramouth and enjoy photography. I joined to share ideas with other volunteers.', 2, 0, 'flat', 0, 0, 'Sample 27 Editors'),
('Marcellus Streich', 'marcellus_r_33', 'marcellus_r_33@example.invalid', '!disabled', 'avatars/blank.gif', 1766331963, 1767021812, 1, 'Terryberg', 'Rail Transportation Worker', 'hiking', 'I live in Terryberg and enjoy hiking. I help organize our monthly meetup.', -6, 0, 'flat', 0, 0, 'Sample 27 Editors'),
('Connie Watsica', 'conniew_r_34', 'conniew_r_34@example.invalid', '!disabled', 'avatars/blank.gif', 1692811779, 1766678518, 1, 'Willyfurt', 'Industrial Equipment Maintenance', 'design', 'I live in Willyfurt and enjoy design. Always looking for a new weekend project.', 1, 0, 'flat', 0, 0, 'Sample 27 Subscribers'),
('Kavon Balistreri', 'kavonb_r_35', 'kavonb_r_35@example.invalid', '!disabled', 'avatars/blank.gif', 1732630613, 1766899485, 1, 'West Lilian', 'Tailor', 'photography', 'I live in West Lilian and enjoy photography. I joined to share ideas with other volunteers.', -8, 0, 'flat', 0, 0, 'Sample 27 Subscribers'),
('Keon Orn', 'keono_r_36', 'keono_r_36@example.invalid', '!disabled', 'avatars/blank.gif', 1720688471, 0, 0, 'New Lura', 'Industrial Safety Engineer', 'design', 'I live in New Lura and enjoy design. I write short tutorials for beginners.', -8, 0, 'flat', 0, 0, 'Sample 27 Subscribers'),
('Palma Konopelski', 'palmak_r_37', 'palmak_r_37@example.invalid', '!disabled', 'avatars/blank.gif', 1714194345, 1765875135, 1, 'West Jadeville', 'Drywall Installer', 'music', 'I live in West Jadeville and enjoy music. I write short tutorials for beginners.', -8, 0, 'flat', 0, 0, 'Sample 27 Subscribers'),
('Kallie Ondricka', 'kallieo_r_38', 'kallieo_r_38@example.invalid', '!disabled', 'avatars/blank.gif', 1699600159, 1767133739, 1, 'Lake Madisen', 'Fitness Trainer', 'photography', 'I live in Lake Madisen and enjoy photography. Always looking for a new weekend project.', 2, 0, 'flat', 0, 0, 'Sample 27 Subscribers'),
('Tristin Von', 'tristinv_r_39', 'tristinv_r_39@example.invalid', '!disabled', 'avatars/blank.gif', 1761675000, 1763852980, 1, 'Lake Nels', 'Marine Cargo Inspector', 'cycling', 'I live in Lake Nels and enjoy cycling. I help organize our monthly meetup.', -6, 0, 'flat', 0, 0, 'Sample 27 Subscribers'),
('Kelvin Goldner', 'kelving_r_40', 'kelving_r_40@example.invalid', '!disabled', 'avatars/blank.gif', 1694872237, 1760199123, 1, 'Vonstad', 'Precision Etcher and Engraver', 'music', 'I live in Vonstad and enjoy music. I write short tutorials for beginners.', -7, 0, 'flat', 0, 0, 'Sample 27 Subscribers'),
('Kailyn Anderson', 'kailyna_r_41', 'kailyna_r_41@example.invalid', '!disabled', 'avatars/blank.gif', 1708703123, 1758797499, 1, 'Bayleestad', 'Boiler Operator', 'music', 'I live in Bayleestad and enjoy music. I joined to share ideas with other volunteers.', 2, 0, 'flat', 0, 0, 'Sample 27 Moderators'),
('Winifred Bashirian', 'winifredb_r_42', 'winifredb_r_42@example.invalid', '!disabled', 'avatars/blank.gif', 1734515835, 1767070250, 1, 'Marlenebury', 'Medical Transcriptionist', 'design', 'I live in Marlenebury and enjoy design. I help organize our monthly meetup.', 1, 0, 'flat', 0, 0, 'Sample 27 Editors'),
('Edgardo Wilkinson', 'edgardow_r_43', 'edgardow_r_43@example.invalid', '!disabled', 'avatars/blank.gif', 1697276912, 1709750482, 1, 'East Lupe', 'Admin', 'cycling', 'I live in East Lupe and enjoy cycling. Always looking for a new weekend project.', -8, 0, 'flat', 0, 0, 'Sample 27 Editors'),
('Betsy Weimann', 'betsyw_r_44', 'betsyw_r_44@example.invalid', '!disabled', 'avatars/blank.gif', 1726713779, 1758431556, 1, 'South Elliotstad', 'Punching Machine Setters', 'gardening', 'I live in South Elliotstad and enjoy gardening. I help organize our monthly meetup.', -6, 0, 'flat', 0, 0, 'Sample 27 Subscribers'),
('Jena Nader', 'jenan_r_45', 'jenan_r_45@example.invalid', '!disabled', 'avatars/blank.gif', 1755961172, 0, 0, 'Ricoville', 'Surgical Technologist', 'photography', 'I live in Ricoville and enjoy photography. Always looking for a new weekend project.', 9, 0, 'flat', 0, 0, 'Sample 27 Subscribers'),
('Declan Sawayn', 'declans_r_46', 'declans_r_46@example.invalid', '!disabled', 'avatars/blank.gif', 1672853364, 1695221276, 1, 'Lake Keelyfort', 'Business Development Manager', 'gardening', 'I live in Lake Keelyfort and enjoy gardening. Always looking for a new weekend project.', 1, 0, 'flat', 0, 0, 'Sample 27 Subscribers'),
('Laney Howell', 'laneyh_r_47', 'laneyh_r_47@example.invalid', '!disabled', 'avatars/blank.gif', 1753038896, 1766995317, 1, 'Kesslermouth', 'Pile-Driver Operator', 'cycling', 'I live in Kesslermouth and enjoy cycling. Always looking for a new weekend project.', -6, 0, 'flat', 0, 0, 'Sample 27 Subscribers'),
('Selmer Armstrong', 'selmera_r_48', 'selmera_r_48@example.invalid', '!disabled', 'avatars/blank.gif', 1712335687, 1736403103, 1, 'Labadiefurt', 'Manager of Weapons Specialists', 'photography', 'I live in Labadiefurt and enjoy photography. Always looking for a new weekend project.', -8, 0, 'flat', 0, 0, 'Sample 27 Subscribers'),
('Vicente Ebert', 'vicentee_r_49', 'vicentee_r_49@example.invalid', '!disabled', 'avatars/blank.gif', 1710014025, 1733558692, 1, 'Mikemouth', 'Cardiovascular Technologist', 'music', 'I live in Mikemouth and enjoy music. I joined to share ideas with other volunteers.', 1, 0, 'flat', 0, 0, 'Sample 27 Subscribers'),
('Karelle Waelchi', 'karellew_r_50', 'karellew_r_50@example.invalid', '!disabled', 'avatars/blank.gif', 1737280025, 1766944623, 1, 'East Tia', 'Structural Metal Fabricator', 'hiking', 'I live in East Tia and enjoy hiking. I write short tutorials for beginners.', 9, 0, 'flat', 0, 0, 'Sample 27 Subscribers');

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
