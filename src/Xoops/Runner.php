<?php

declare(strict_types=1);

namespace Xoops\Seeder\Xoops;

use Closure;
use RuntimeException;
use Throwable;
use Xoops\Seeder\SeedConfiguration;
use Xoops\Seeder\SeedResult;

final class Runner
{
    public SeedResult $result;
    private bool $active = false;

    public function __construct(private readonly Installation $installation)
    {
    }

    /** @param Closure(string):void|null $progress */
    public function run(
        SeedConfiguration $config,
        string $selection = 'all',
        bool $dry = true,
        ?Closure $progress = null,
    ): SeedResult {
        return $this->execute($config, $selection, $dry, $progress);
    }

    public function status(int $seed): SeedResult
    {
        return $this->execute(new SeedConfiguration(seed: $seed), null, true, null, 'status');
    }

    public function cleanup(int $seed, string $confirmation, string $mode = 'strict'): SeedResult
    {
        $action = match ($mode) {
            'strict' => 'delete',
            'release', 'prune', 'release-all' => $mode,
            default => throw new RuntimeException('Unknown cleanup mode.'),
        };
        if ($confirmation !== "$action-$seed") {
            throw new RuntimeException("Confirm cleanup with $action-$seed.");
        }
        return $this->execute(new SeedConfiguration(seed: $seed), null, false, null, $mode);
    }

    /** @param Closure(string):void|null $progress */
    private function execute(
        SeedConfiguration $config,
        ?string $selection,
        bool $dry,
        ?Closure $progress,
        string $mode = 'strict',
    ): SeedResult {
        if ($this->active) {
            throw new RuntimeException('Cannot reenter a running seeder.');
        }
        $db = $this->installation->db;
        $this->result = new SeedResult();
        $this->result->packages = RunHistory::installedPackages();
        $this->result->references = RunHistory::installedReferences();
        $lock = hash('sha256', $db->canonical(XOOPS_DB_NAME) . '/' . $db->prefix . '/xoops-seeder');
        $journal = new Journal($this->installation, $config, $this->result);
        $sql = 'SELECT IF(IS_USED_LOCK(?) IS NULL, GET_LOCK(?, 0), 0) AS acquired';
        if ((int) $db->rows($sql, [$lock, $lock])[0]['acquired'] !== 1) {
            ++$this->result->failed;
            throw new RuntimeException('Another seeder owns this installation.');
        }
        $history = $dry ? null : new RunHistory($db);
        $outcome = 'failed';
        $this->active = true;
        $transaction = false;
        try {
            foreach ($this->installation->missingProviders as $module) {
                if ($mode !== 'status') {
                    throw new RuntimeException("Restore the missing $module provider before running the seeder.");
                }
                $this->result->unresolved["provider:$module"] = 'registration file unavailable';
            }
            if ($selection !== null) {
                if ($selection !== 'all' && !$this->installation->manager->has($selection)) {
                    $selection = 'invalid';
                    throw new RuntimeException('Unknown seeder. Check --list.');
                }
                $site = $this->installation->site();
                $ordered = $this->installation->manager->order($selection, $site, $this->result->unavailable);
                foreach ($ordered as $seeder) {
                    $this->result->versions[$seeder->name] = [$seeder->version];
                }
                if (!$ordered) {
                    $outcome = 'unavailable';
                    return $this->result;
                }
                $atomic = $this->installation->checkPlan($ordered, $site, $config, $journal);
                if (!$dry && $this->result->hasAuthorCollision()) {
                    throw new RuntimeException('New users could inherit existing records. Review missingAuthors.');
                }
            } else {
                $atomic = $journal->open(null, $mode === 'status');
            }
            $history?->start($config, $this->result, $selection, $mode);
            if (!$dry && $selection !== null) {
                $journal->createIfMissing();
            }
            if (!$dry && $atomic) {
                if (!$db->connection->begin_transaction()) {
                    throw new RuntimeException('Could not start the seeding transaction.');
                }
                $transaction = true;
            }
            if ($selection === null) {
                $journal->remove(false, $mode);
            } else {
                $this->installation->manager->run(
                    $config,
                    $site,
                    $selection,
                    static fn ($seeder, $name, $key, $values) => $journal->save($seeder, $name, $key, $values, $dry),
                    $progress,
                    $this->result,
                );
            }
            if ($transaction && !$db->connection->commit()) {
                throw new RuntimeException('Commit failed. Check the journal before retrying.');
            }
            $outcome = 'completed';
            return $this->result;
        } catch (Throwable $error) {
            ++$this->result->failed;
            try {
                if ($transaction) {
                    if (!$db->connection->rollback()) {
                        throw new RuntimeException('Database rollback failed.');
                    }
                    $outcome = 'rolled_back';
                    $this->result->unverified = null;
                    $this->result->rolledBack = $this->result->generated;
                    $this->result->deleted = $this->result->released = 0;
                } elseif ($this->result->unverified !== null) {
                    // Earlier rows may be parents of an insert we cannot safely delete.
                    throw new RuntimeException('Manual recovery required. Inspect the reported row before cleanup.');
                } elseif ($this->result->generated > 0) {
                    $journal->remove(true);
                    $outcome = 'compensated';
                } elseif ($this->result->deleted || $this->result->released) {
                    $outcome = 'partial_cleanup';
                }
            } catch (Throwable $recovery) {
                $outcome = 'recovery_failed';
                throw new RuntimeException(
                    $error->getMessage() . " Recovery failed for run {$this->result->run} after "
                    . $this->result->rolledBack . " records. " . $recovery->getMessage(),
                    previous: $error,
                );
            }
            throw $error;
        } finally {
            try {
                // A reporting failure must never compensate an already committed run.
                $history?->finish($config, $this->result, $selection, $mode, $outcome);
            } catch (Throwable $reporting) {
                $this->result->historyFailed = true;
                if (!$this->result->failed) {
                    throw new RuntimeException(
                        "Run {$this->result->run} ended as $outcome. History failed. Check --status.",
                        previous: $reporting,
                    );
                }
            } finally {
                $this->active = false;
                try {
                    $db->rows('SELECT RELEASE_LOCK(?)', [$lock]);
                } catch (Throwable $unlock) {
                    if (!$this->result->failed && !$this->result->historyFailed) {
                        throw $unlock;
                    }
                }
            }
        }
    }
}
