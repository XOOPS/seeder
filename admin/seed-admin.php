<?php

declare(strict_types=1);

use Xoops\Seeder\SeedConfiguration;
use Xoops\Seeder\Xoops\Installation;
use Xoops\Seeder\Xoops\Runner;

require __DIR__ . '/mainfile.php';
$path = XOOPS_VAR_PATH . '/data/seeder.php';
if (
    !isset($xoopsSecurity, $xoopsDB) || !is_file($path) || empty($xoopsUser) || !$xoopsUser->isAdmin()
    || !in_array((int) XOOPS_GROUP_ADMIN, array_map('intval', $xoopsUser->getGroups()), true)
) {
    http_response_code(403);
    exit('Webmaster access required.');
}
header('Content-Type: text/html; charset=UTF-8');
header('Cache-Control: no-store');
header("Content-Security-Policy: default-src 'none'; form-action 'self'; frame-ancestors 'none'");
$post = $_SERVER['REQUEST_METHOD'] === 'POST';
if ($post && !$xoopsSecurity->check()) {
    http_response_code(403);
    exit('Invalid form token.');
}
$escape = static fn (string $text): string => htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
try {
    // A standalone development profile supplies its own loader on a stock Core installation.
    $settings = is_dir(XOOPS_TRUST_PATH . '/vendor/xoops/seeder')
        ? Installation::loadSettings($path)
        : require $path;
    $install = new Installation($xoopsDB, $settings);
    if ($install->missingProviders) {
        throw new RuntimeException('Restore missing module providers before seeding.');
    }
    $site = $install->site();
    $names = ['all', ...array_keys($install->manager->order('all', $site))];
    $limit = SeedConfiguration::SIZES['small'];
    $selection = $_POST['seeder'] ?? 'all';
    $volume = $_POST['volume'] ?? 'small';
    $seed = $_POST['seed'] ?? (string) ($settings['seed'] ?? 27);
    $operation = $_POST['operation'] ?? 'preview';
    if (
        !in_array($selection, $names, true) || $volume !== 'small'
        || !is_string($seed) || !in_array($operation, ['preview', 'apply'], true)
    ) {
        throw new InvalidArgumentException('Invalid selection.');
    }
    $config = SeedConfiguration::parse($volume, $seed, $settings);
    $plan = hash('sha256', serialize([
        $config, $selection, $site, $names, $settings['database'], $settings['prefix'], $xoopsUser->getVar('uid'),
    ]));
    $preview = $_SESSION['xoops_seed_preview'] ?? null;
    if ($post) {
        unset($_SESSION['xoops_seed_preview']);
    }
    if (
        $operation === 'apply' && (($preview['plan'] ?? null) !== $plan
        || ($preview['expires'] ?? 0) < time() || ($_POST['confirm'] ?? '') !== "apply-$config->seed")
    ) {
        http_response_code(400);
        exit('Preview this selection first, then type the confirmation.');
    }
} catch (Throwable $error) {
    error_log('XOOPS seeder setup ' . $error::class . ' ' . $error->getCode()
        . ($error::class === RuntimeException::class ? ' ' . $error->getMessage() : ''));
    http_response_code(400);
    exit('Check the seeder configuration and form values.');
}
?>
<!doctype html>
<html lang="en">
<head><meta charset="utf-8"><title>XOOPS sample data</title></head>
<body>
<main>
<h1>XOOPS sample data</h1>
<p><?= $escape($settings['environment'] . ' / ' . $settings['database'] . ' / ' . $settings['prefix']) ?></p>
<p>Web runs are limited to the small dataset. Use the CLI for larger runs and cleanup.</p>
<form method="post">
    <?= $xoopsSecurity->getTokenHTML() ?>
    <label>Seeder <select name="seeder">
    <?php foreach ($names as $name) : ?>
        <option <?= $selection === $name ? 'selected' : '' ?>><?= $escape($name) ?></option>
    <?php endforeach ?>
    </select></label>
    <input type="hidden" name="volume" value="small">
    <span>Small (<?= $limit ?> users)</span>
    <label>Seed <input name="seed" required type="number" min="0" max="2147483647" value="<?= $config->seed ?>"></label>
    <button name="operation" value="preview">Preview</button>

<?php
if ($post) {
    $runner = new Runner($install);
    echo '<h2>Progress</h2><div role="status">';
    try {
        $progress = static function (string $name) use ($escape): void {
            echo '<p>Running ', $escape($name), '</p>';
            if (ob_get_level() && (ob_get_status()['flags'] & PHP_OUTPUT_HANDLER_FLUSHABLE)) {
                ob_flush();
            }
            flush();
        };
        $result = $runner->run($config, $selection, $operation === 'preview', $progress);
        if ($result->hasAuthorCollision()) {
            echo '<p>New users could inherit existing records. Review missingAuthors before seeding.</p>';
        } elseif ($result->planned > 0) {
            $_SESSION['xoops_seed_preview'] = ['plan' => $plan, 'expires' => time() + 600];
            echo '<p>Preview only. Review the counts before applying.</p>';
        } elseif ($result->generated > 0) {
            echo '<p>Completed</p>';
        } else {
            echo '<p>No new records. Check skipped and unavailable seeders.</p>';
        }
    } catch (Throwable $error) {
        error_log('XOOPS seeder ' . $runner->result->run . ': ' . $error->getMessage());
        echo '<p>Run stopped. Check the server log before retrying.</p>';
    }
    echo '</div><h2>Results</h2><pre>', $escape(json_encode($runner->result, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR));
    echo '</pre>';
    if (isset($_SESSION['xoops_seed_preview'])) {
        echo '<label>Type apply-', $config->seed, ' to confirm <input name="confirm" autocomplete="off"></label>';
        echo '<p>Press Enter to preview again. To write these records, choose <strong>Add sample data</strong>.</p>';
        echo '<button type="submit" name="operation" value="apply"><strong>Add sample data</strong></button>';
    }
}
?>
</form>
</main>
</body>
</html>
