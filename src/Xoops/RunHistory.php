<?php

declare(strict_types=1);

namespace Xoops\Seeder\Xoops;

use Composer\InstalledVersions;
use RuntimeException;
use Xoops\Seeder\SeedConfiguration;
use Xoops\Seeder\SeedResult;

/** Run summaries outlive both transaction rollback and deletion of the ownership rows. */
final class RunHistory
{
    private const PACKAGES = ['fakerphp/faker', 'xoops/seeder'];
    private readonly string $table;
    /** @var array<string,mixed> */
    private array $details = [];

    public function __construct(private readonly Database $db)
    {
        $this->table = $db->table('seed_runs');
    }

    /** @return array<string,string> */
    public static function installedPackages(): array
    {
        $packages = [];
        foreach (self::PACKAGES as $name) {
            if (InstalledVersions::isInstalled($name)) {
                $version = InstalledVersions::getPrettyVersion($name);
                if ($version !== null) {
                    $packages[$name] = $version;
                }
            }
        }
        return $packages;
    }

    /** @return array<string,string> A path repository can report a configuration hash or no reference. */
    public static function installedReferences(): array
    {
        $references = [];
        foreach (self::PACKAGES as $name) {
            if (InstalledVersions::isInstalled($name)) {
                $reference = InstalledVersions::getReference($name);
                if ($reference !== null && $reference !== '') {
                    $references[$name] = $reference;
                }
            }
        }
        return $references;
    }

    /** @return array<string,mixed>|null Keep invalid summaries separate from legacy empty objects. */
    private static function decodeDetails(string $json): ?array
    {
        $details = json_decode($json, true);
        return is_array($details) && str_starts_with(ltrim($json), '{') ? $details : null;
    }

    /** @param list<string> $runs Look up the actual inserts, even outside the last 100 attempts. */
    public function describeRuns(SeedResult $result, array $runs): void
    {
        try {
            if (!$runs || !$this->exists()) {
                return;
            }
            foreach (array_chunk($runs, 500) as $ids) {
                $marks = implode(',', array_fill(0, count($ids), '?'));
                $sql = "SELECT run_id, details FROM $this->table WHERE run_id IN ($marks)";
                foreach ($this->db->rows($sql, $ids) as $row) {
                    $details = self::decodeDetails($row['details']);
                    foreach (self::PACKAGES as $name) {
                        $recorded = $details['packages'][$name] ?? null;
                        if (is_string($recorded)) {
                            $result->runPackages[$row['run_id']][$name] = $recorded;
                        }
                        $reference = $details['references'][$name] ?? null;
                        if (is_string($reference) && $reference !== '') {
                            $result->runReferences[$row['run_id']][$name] = $reference;
                        }
                    }
                }
            }
        } catch (RuntimeException) {
            // Optional diagnostics must not hide the ownership inventory or original plan error.
            $result->historyFailed = true;
        }
    }

    /** @phpstan-impure */
    private function exists(): bool
    {
        $engine = $this->db->engines()[trim($this->table, '`')] ?? null;
        if ($engine !== null && $engine !== 'InnoDB') {
            throw new RuntimeException('Run history requires InnoDB.');
        }
        return $engine !== null;
    }

    public function start(SeedConfiguration $config, SeedResult $result, ?string $selection, string $mode): void
    {
        if (!$this->exists()) {
            $this->db->write("CREATE TABLE $this->table (
                seq BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                run_id CHAR(24) NOT NULL UNIQUE,
                seed INT UNSIGNED NOT NULL,
                operation VARCHAR(16) NOT NULL,
                selection VARCHAR(32) NOT NULL,
                started_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                finished_at TIMESTAMP NULL DEFAULT NULL,
                outcome VARCHAR(20) NOT NULL,
                details TEXT NOT NULL,
                KEY by_seed (seed, seq)
            ) ENGINE=InnoDB DEFAULT CHARSET=ascii COLLATE=ascii_bin");
            if (!$this->exists()) {
                throw new RuntimeException('Could not create run history.');
            }
        }
        $details = [
            'core' => XOOPS_VERSION,
            'php' => PHP_VERSION,
            'packages' => $result->packages,
            'references' => $result->references,
            'versions' => $result->versions,
        ];
        if ($selection !== null) {
            $details += ['count' => $config->count, 'locale' => $config->locale, 'asOf' => $config->asOf];
            if (isset($result->versions['publisher'])) {
                $details['publisherPublishedPercent'] = $config->publisherPublishedPercent;
            }
        }
        $this->db->write(
            "INSERT INTO $this->table (run_id, seed, operation, selection, outcome, details)
             VALUES (?, ?, ?, ?, 'running', ?)",
            [
                $result->run, $config->seed, $selection === null ? 'cleanup' : 'apply',
                $selection ?? $mode, json_encode($details, JSON_THROW_ON_ERROR),
            ],
        );
        $this->details = $details;
    }

    public function finish(
        SeedConfiguration $config,
        SeedResult $result,
        ?string $selection,
        string $mode,
        string $outcome,
    ): void {
        if (!$this->details) {
            // Record rejected plans only after the read-only checks have ended.
            $this->start($config, $result, $selection, $mode);
        }
        $summary = [
            'warnings' => $result->warnings,
            'generated' => $result->generated,
            'skipped' => $result->skipped,
            'failed' => $result->failed,
            'deleted' => $result->deleted,
            'released' => $result->released,
            'rolledBack' => $result->rolledBack,
            'recovery' => $result->recovery,
            'unavailable' => $result->unavailable,
            'seeders' => $result->seeders,
        ];
        $this->db->write(
            "UPDATE $this->table SET finished_at = CURRENT_TIMESTAMP, outcome = ?, details = ?
             WHERE run_id = ? AND outcome = 'running'",
            [$outcome, json_encode($this->details + $summary, JSON_THROW_ON_ERROR), $result->run],
        );
        if ($this->db->connection->affected_rows !== 1) {
            throw new RuntimeException('Could not finalize run history.');
        }
    }

    /** @return list<array<string,mixed>> */
    public function recent(?int $seed = null): array
    {
        if (!$this->exists()) {
            return [];
        }
        $filter = $seed === null ? '' : ' WHERE seed = ?';
        $rows = $this->db->rows(
            "SELECT run_id, seed, operation, selection, started_at, finished_at, outcome, details
             FROM $this->table$filter ORDER BY seq DESC LIMIT 100",
            $seed === null ? [] : [$seed],
        );
        foreach ($rows as $i => $row) {
            $rows[$i]['details'] = self::decodeDetails($row['details']);
            if ($rows[$i]['details'] === null) {
                $rows[$i]['detailsInvalid'] = true;
            }
        }
        return $rows;
    }
}
