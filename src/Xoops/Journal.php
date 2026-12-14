<?php

declare(strict_types=1);

namespace Xoops\Seeder\Xoops;

use RuntimeException;
use Throwable;
use Xoops\Seeder\AbstractSeeder;
use Xoops\Seeder\SeedConfiguration;
use Xoops\Seeder\SeedResult;

final class Journal
{
    private const SUPPORTED_ENGINES = ['InnoDB', 'MyISAM'];
    private readonly Database $db;
    private readonly string $table;
    /** @var array<string,array<string,mixed>> */
    private array $entries = [];
    /** @var array<string,RowSchema> */
    private array $schemas = [];
    /** @var array<string,string> */
    private array $engines;
    /** @var array<string,int> */
    private array $moduleIds = [];

    public function __construct(
        private readonly Installation $installation,
        private readonly SeedConfiguration $config,
        private readonly SeedResult $result,
    ) {
        $this->db = $installation->db;
        $this->table = $this->db->table('seed_records');
    }

    /** @param array<string,AbstractSeeder>|null $ordered Null selects all tracked rows for status or cleanup. */
    public function open(?array $ordered, bool $inspect = false): bool
    {
        $this->engines = $this->db->engines();
        $engine = $this->engines[trim($this->table, '`')] ?? null;
        if ($engine !== null) {
            if ($engine !== 'InnoDB') {
                throw new RuntimeException('The ownership journal requires InnoDB.');
            }
            $sql = "SELECT * FROM $this->table WHERE seed = ? ORDER BY seq DESC";
            $this->entries = array_column($this->db->rows($sql, [$this->config->seed]), null, 'record_key');
            if ($ordered !== null && !$this->db->rows("SHOW COLUMNS FROM $this->table LIKE 'replay_hash'")) {
                throw new RuntimeException('Legacy journal. Review --status and follow the migration guide.');
            }
        }
        $atomic = true;
        if ($ordered === null) {
            $names = array_column($this->entries, 'entity');
            foreach ($this->entries as $entry) {
                $name = $entry['seeder'];
                $version = (int) $entry['version'];
                if (!in_array($version, $this->result->versions[$name] ?? [], true)) {
                    $this->result->versions[$name][] = $version;
                }
            }
        } else {
            $names = [];
            foreach ($ordered as $seeder) {
                if (!$seeder->tables) {
                    throw new RuntimeException("Declare destination tables for $seeder->name before running.");
                }
                $names = array_merge($names, $seeder->tables);
            }
        }
        foreach (array_unique($names) as $name) {
            $table = $this->db->table($name);
            $storage = $this->engines[trim($table, '`')] ?? null;
            if ($inspect) {
                $reason = match (true) {
                    $storage === null => 'table unavailable',
                    !in_array($storage, self::SUPPORTED_ENGINES, true) => 'unsupported storage',
                    !isset($this->installation->targets[$name]) => 'adapter unavailable',
                    default => null,
                };
                if ($reason !== null) {
                    $this->result->unresolved[$name] = $reason;
                    continue;
                }
            }
            if (!in_array($storage, self::SUPPORTED_ENGINES, true)) {
                throw new RuntimeException("Missing table or unsupported engine for $table.");
            }
            $atomic = $atomic && $storage === 'InnoDB';
            $target = $this->installation->targets[$name] ?? throw new RuntimeException("Missing adapter: $name");
            $this->schemas[$name] = new RowSchema($this->db, $table, $target);
        }
        if (isset($ordered['users'])) {
            $this->checkMissingAuthors();
        }
        $this->result->recovery = $atomic ? 'transaction' : 'compensation';
        return $atomic;
    }

    /** @param array<string,mixed> $row */
    private function countStatus(string $name, array $row): void
    {
        $labels = $this->installation->statusLabels[$name] ?? [];
        if (!$labels) {
            return;
        }
        $this->result->itemStatus[$name] ??= array_fill_keys($labels, 0);
        $label = $labels[$row['status'] ?? ''] ?? 'other';
        $counts = &$this->result->itemStatus[$name];
        $counts[$label] = ($counts[$label] ?? 0) + 1;
    }

    public function createIfMissing(): void
    {
        if (!isset($this->engines[trim($this->table, '`')])) {
            $this->db->write("CREATE TABLE $this->table (
                seq BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                run_id CHAR(24) NOT NULL,
                seed INT UNSIGNED NOT NULL,
                volume INT UNSIGNED NOT NULL,
                seeder VARCHAR(32) NOT NULL,
                version INT UNSIGNED NOT NULL,
                record_key VARCHAR(129) NOT NULL,
                entity VARCHAR(64) NOT NULL,
                row_id BIGINT UNSIGNED NOT NULL,
                plan_hash CHAR(64) NOT NULL,
                row_hash CHAR(64) NOT NULL,
                stable_hash CHAR(64) NOT NULL,
                replay_hash CHAR(64) NOT NULL,
                row_fields TEXT CHARACTER SET utf8mb4 NOT NULL,
                locale CHAR(5) NOT NULL,
                as_of INT UNSIGNED NOT NULL,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                UNIQUE KEY dataset (seed, record_key),
                UNIQUE KEY physical_row (entity, row_id),
                KEY run_id (run_id)
            ) ENGINE=InnoDB DEFAULT CHARSET=ascii COLLATE=ascii_bin");
            if (($this->db->engines()[trim($this->table, '`')] ?? null) !== 'InnoDB') {
                throw new RuntimeException('Could not create an InnoDB ownership journal.');
            }
        }
    }

    /** @param array<string,int|string> $values */
    public function save(AbstractSeeder $seeder, string $name, string $key, array $values, bool $dry): int
    {
        if (!in_array($name, $seeder->tables, true)) {
            throw new RuntimeException("Undeclared destination for $key.");
        }
        $schema = $this->schemas[$name];
        $schema->validate($values);
        $this->countStatus($name, $values);
        $hash = hash('sha256', serialize([
            $seeder->name, $seeder->version, $name, $values, $this->config->locale, $this->config->asOf,
        ]));
        if (isset($this->entries[$key])) {
            $entry = $this->entries[$key];
            if ($hash !== $entry['plan_hash'] || $entry['entity'] !== $name) {
                $run = $entry['run_id'];
                (new RunHistory($this->db))->describeRuns($this->result, [$run]);
                $then = $this->result->runPackages[$run]['fakerphp/faker'] ?? null;
                $now = $this->result->packages['fakerphp/faker'] ?? null;
                $hint = '';
                if (isset($entry['locale']) && $entry['locale'] !== $this->config->locale) {
                    $hint .= ' Locale changed.';
                }
                if (isset($entry['as_of']) && (int) $entry['as_of'] !== $this->config->asOf) {
                    $hint .= ' Epoch changed.';
                }
                if ($then !== null && $now !== null && $then !== $now) {
                    $hint .= " Faker version changed since run $run. Compare --status.";
                }
                throw new RuntimeException("Plan changed at $key.$hint Use another seed or review cleanup.");
            }
            $id = (int) $entry['row_id'];
            $row = $schema->snapshot($id) ?? throw new RuntimeException("Missing tracked row $key. Review --status.");
            if ($schema->target->stable(array_intersect_key($row, $values)) !== $entry['replay_hash']) {
                throw new RuntimeException("Tracked row changed: $key. Review --status.");
            }
            ++$this->result->skipped;
            return $id;
        }
        $schema->target->checkCollision($this->db, $this->db->table($name), $values);
        if ($dry) {
            return -(++$this->result->planned);
        }
        try {
            $id = ($schema->target->insert)($values);
        } catch (\mysqli_sql_exception $error) {
            throw new RuntimeException("Handler failed at $key, database code " . $error->getCode(), previous: $error);
        }
        if ($id < 1) {
            throw new RuntimeException("Handler failed at $key, database code " . $this->db->connection->errno);
        }
        $this->collectWarnings();
        $sql = "INSERT INTO $this->table
            (run_id,seed,volume,seeder,version,record_key,entity,row_id,plan_hash,row_hash,
             stable_hash,replay_hash,row_fields,locale,as_of)
            VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)";
        $identity = [
            $this->result->run, $this->config->seed, $this->config->count, $seeder->name,
            $seeder->version, $key, $name, $id, $hash,
        ];
        $row = null;
        try {
            $row = $schema->snapshot($id) ?? throw new RuntimeException("Handler did not persist $key at $name/$id.");
            $this->db->write($sql, [
                ...$identity, RowSchema::fingerprint($row),
                $schema->target->stable($row), $schema->target->stable(array_intersect_key($row, $values)),
                json_encode(array_keys($row), JSON_THROW_ON_ERROR), $this->config->locale, $this->config->asOf,
            ]);
        } catch (Throwable $error) {
            try {
                if ($row === null) {
                    // Record the physical ID without ever treating it as proof of ownership.
                    $this->result->unverified = ['table' => $name, 'id' => $id, 'key' => $key];
                    $this->db->write($sql, [
                        ...$identity, '', '', '', '[]', $this->config->locale, $this->config->asOf,
                    ]);
                } else {
                    $schema->deleteExact($row);
                }
            } catch (Throwable $secondary) {
                $this->result->unverified = ['table' => $name, 'id' => $id, 'key' => $key];
                throw new RuntimeException(
                    $error->getMessage() . " Unable to undo $name/$id. " . $secondary->getMessage(),
                    previous: $error,
                );
            }
            throw $error;
        }
        $this->collectWarnings();
        ++$this->result->generated;
        return $id;
    }

    /**
     * @param array<string,mixed> $entry
     * @param array<string,mixed>|null $row
     */
    private function classify(array $entry, ?array $row): string
    {
        if ($row === null) {
            return 'missing';
        }
        if (!isset($entry['row_fields'])) {
            return hash('sha256', serialize($row)) === $entry['row_hash'] ? 'unchanged' : 'modified';
        }
        if ($entry['row_hash'] === '') {
            return 'unverified';
        }
        $fields = array_flip(json_decode($entry['row_fields'], true, flags: JSON_THROW_ON_ERROR));
        foreach (array_diff_key($row, $fields) as $value) {
            if ($value !== null) {
                return 'modified';
            }
        }
        $original = array_intersect_key($row, $fields);
        if (RowSchema::fingerprint($original) === $entry['row_hash']) {
            return 'unchanged';
        }
        $stable = $this->schemas[$entry['entity']]->target->stable($original);
        return $stable === $entry['stable_hash'] ? 'volatile' : 'modified';
    }

    public function remove(bool $compensate = false, string $mode = 'strict'): void
    {
        $entries = $compensate ? array_column($this->db->rows(
            "SELECT * FROM $this->table WHERE run_id = ? ORDER BY seq DESC",
            [$this->result->run],
        ), null, 'record_key') : $this->entries;
        if (!$entries) {
            if ($mode === 'status' && $this->result->unresolved) {
                $this->result->recovery = 'none';
            }
            return;
        }
        $states = [];
        foreach ($entries as $key => $entry) {
            $run = $entry['run_id'];
            $this->result->runs[$run] = ($this->result->runs[$run] ?? 0) + 1;
            if (!isset($this->schemas[$entry['entity']])) {
                $states[$key] = 'unresolved';
                continue;
            }
            $row = $this->schemas[$entry['entity']]->snapshot((int) $entry['row_id']);
            $states[$key] = $this->classify($entry, $row);
            if ($mode === 'status' && $row !== null) {
                $this->countStatus($entry['entity'], $row);
            }
        }
        $this->protectParents($states, $compensate, $mode === 'status');
        if ($mode === 'status' && $this->result->unresolved) {
            // An incomplete reference graph cannot certify any row as safe to delete.
            foreach ($entries as $key => $entry) {
                $states[$key] = isset($this->result->unresolved[$entry['entity']]) ? 'unresolved' : 'unreviewed';
            }
            $this->result->recovery = 'none';
        }
        $this->result->states = array_count_values($states);
        $this->result->review = array_filter($states, static fn ($state) => $state !== 'unchanged');
        if ($mode === 'status') {
            (new RunHistory($this->db))->describeRuns($this->result, array_keys($this->result->runs));
            return;
        }
        foreach ($this->result->review as $key => $state) {
            if ($state === 'missing' && !in_array($mode, ['prune', 'release-all'], true)) {
                throw new RuntimeException("Missing tracked row $key. Review --status.");
            }
            if ($state !== 'missing' && !in_array($mode, ['release', 'release-all'], true)) {
                $reason = $state === 'referenced' ? 'Unowned reference' : 'Tracked row changed';
                throw new RuntimeException("$reason at $key. Review --status.");
            }
        }
        foreach ($entries as $key => $entry) {
            $schema = $this->schemas[$entry['entity']];
            $row = $schema->snapshot((int) $entry['row_id']);
            if ($this->classify($entry, $row) !== ($states[$key] === 'referenced' ? 'unchanged' : $states[$key])) {
                throw new RuntimeException("Concurrent change at $key. Cleanup stopped.");
            }
            if ($states[$key] === 'unchanged' && $row !== null) {
                $schema->deleteExact($row);
                $this->collectWarnings();
                if ($compensate) {
                    ++$this->result->rolledBack;
                } else {
                    ++$this->result->deleted;
                }
            } else {
                ++$this->result->released;
            }
            $this->db->write("DELETE FROM $this->table WHERE seq = ?", [$entry['seq']]);
            $this->collectWarnings();
        }
    }

    /** Read warnings only after capturing insert IDs and affected rows. mysqli resets both. */
    private function collectWarnings(): void
    {
        $connection = $this->db->connection;
        if ($connection->warning_count === 0) {
            return;
        }
        try {
            $warning = $connection->get_warnings();
            if ($warning) {
                do {
                    $code = $warning->errno;
                    $this->result->warnings[$code] = ($this->result->warnings[$code] ?? 0) + 1;
                } while ($warning->next());
                return;
            }
        } catch (\mysqli_sql_exception) {
            // Diagnostics must never interrupt ownership recording after a successful insert.
        }
        $this->result->warnings[0] = ($this->result->warnings[0] ?? 0) + 1;
    }

    /** @return array{string,string,list<int|string>}|null */
    private function referenceCondition(string|ModuleReference $reference): ?array
    {
        if (is_string($reference)) {
            if (!preg_match('/^[a-zA-Z0-9_]+$/D', $reference)) {
                throw new RuntimeException('Invalid reference column.');
            }
            return [$reference, '', []];
        }
        $id = $this->moduleIds[$reference->module] ??= $this->installation->moduleId($reference->module);
        if ($id < 1) {
            return null;
        }
        $where = [$reference->moduleColumn => $id] + $reference->where;
        $filter = '';
        foreach ($where as $column => $expected) {
            $filter .= " AND c.`$column` = ?";
        }
        return [$reference->field, $filter, array_values($where)];
    }

    private function checkMissingAuthors(): void
    {
        $new = 0;
        for ($i = 1; $i <= $this->config->count; ++$i) {
            if (!isset($this->entries["users:user.$i"])) {
                ++$new;
            }
        }
        if (!$new) {
            return;
        }
        [$first, $limit] = $this->db->userIdRange($new);
        $users = $this->db->table('users');
        // Also check common content tables without a generation provider.
        $sources = $this->installation->references['users'] + [
            'publisher_items' => ['uid'], 'publisher_rating' => ['uid'], 'publisher_files' => ['uid'],
            'publisher_categories' => ['moderator'], 'newbb_posts' => ['uid'], 'newbb_topics' => ['topic_poster'],
            'newbb_votedata' => ['ratinguser'], 'xoopspoll_desc' => ['user_id'], 'xoopspoll_log' => ['user_id'],
        ];
        foreach ($sources as $child => $fields) {
            $table = $this->db->table($child);
            $storage = $this->engines[trim($table, '`')] ?? null;
            if ($storage === null) {
                continue;
            }
            if (!in_array($storage, self::SUPPORTED_ENGINES, true)) {
                throw new RuntimeException("Unsupported storage for reference table $table.");
            }
            foreach ($fields as $reference) {
                [$field, $filter, $bindings] = $this->referenceCondition($reference)
                    ?? throw new RuntimeException("Cannot resolve module scope for $child.");
                $uid = "c.`$field`";
                $row = $this->db->rows(
                    "SELECT COUNT(*) AS missing, SUM($uid >= ? AND $uid < ?) AS at_risk
                     FROM $table c LEFT JOIN $users u ON u.uid = $uid
                     WHERE $uid > 0 AND u.uid IS NULL$filter",
                    [$first, $limit, ...$bindings],
                )[0];
                if ($row['missing']) {
                    $key = "$child.$field";
                    $this->result->missingAuthors[$key] ??= ['missing' => 0, 'atRisk' => 0];
                    $this->result->missingAuthors[$key]['missing'] += (int) $row['missing'];
                    $this->result->missingAuthors[$key]['atRisk'] += (int) $row['at_risk'];
                }
            }
        }
    }

    /** @param array<string,string> $states */
    private function protectParents(array &$states, bool $compensate, bool $inspect): void
    {
        $scope = $compensate ? 'run_id' : 'seed';
        $value = $compensate ? $this->result->run : $this->config->seed;
        $parents = [];
        foreach ($this->installation->references as $parent => $children) {
            if (!isset($this->schemas[$parent])) {
                continue;
            }
            $parentTable = $this->db->table($parent);
            $primary = $this->schemas[$parent]->target->primary;
            foreach ($children as $child => $fields) {
                $table = $this->db->table($child);
                $storage = $this->engines[trim($table, '`')] ?? null;
                if ($storage !== null && !in_array($storage, self::SUPPORTED_ENGINES, true)) {
                    if (!$inspect) {
                        throw new RuntimeException("Unsupported storage for reference table $table.");
                    }
                    $this->result->unresolved[$parent] = "reference table $child has unsupported storage";
                    continue;
                }
                if ($storage === null) {
                    foreach ($fields as $reference) {
                        if ($reference instanceof ModuleReference) {
                            if (!$inspect) {
                                throw new RuntimeException("Missing scoped reference table $table.");
                            }
                            $this->result->unresolved[$parent] = "reference table $child unavailable";
                        }
                    }
                    continue;
                }
                $target = $this->installation->targets[$child] ?? null;
                $key = $target === null ? 'NULL' : 'r.record_key';
                $join = $target === null ? '' : "LEFT JOIN $this->table r ON r.$scope = p.$scope
                    AND r.entity = ? AND r.row_id = c.`$target->primary`";
                foreach ($fields as $reference) {
                    $condition = $this->referenceCondition($reference);
                    if ($condition === null) {
                        if (!$inspect) {
                            throw new RuntimeException("Cannot resolve a unique module ID for $reference->module.");
                        }
                        $this->result->unresolved[$parent] = "module ID unavailable for $reference->module";
                        continue;
                    }
                    [$field, $filter, $bindings] = $condition;
                    $source = $table;
                    if ($parent === $child) {
                        // DISTINCT forces materialization so MySQL permits reading the DELETE target.
                        $columns = [$field];
                        if ($reference instanceof ModuleReference) {
                            $columns = [...$columns, $reference->moduleColumn, ...array_keys($reference->where)];
                        }
                        $source = '(SELECT DISTINCT `' . implode('`,`', $columns) . "` FROM $table)";
                    }
                    $this->schemas[$parent]->guardDeletion(
                        "NOT EXISTS (SELECT 1 FROM $source c WHERE c.`$field` = $parentTable.`$primary`$filter)",
                        $bindings,
                    );
                    $sql = "SELECT p.record_key AS parent_key, $key AS child_key
                        FROM $this->table p JOIN $table c ON c.`$field` = p.row_id $join
                        WHERE p.$scope = ? AND p.entity = ?$filter";
                    $params = [$value, $parent, ...$bindings];
                    if ($target !== null) {
                        array_unshift($params, $child);
                    }
                    foreach ($this->db->rows($sql, $params) as $edge) {
                        $parents[$edge['child_key'] ?? ''][] = $edge['parent_key'];
                    }
                }
            }
        }
        // An external row or a retained descendant protects every ancestor, including across modules.
        $queue = [''];
        foreach ($states as $key => $state) {
            if ($state !== 'unchanged') {
                $queue[] = $key;
            }
        }
        while ($queue) {
            $child = array_pop($queue);
            foreach ($parents[$child] ?? [] as $parent) {
                if ($states[$parent] === 'unchanged') {
                    $states[$parent] = 'referenced';
                    $queue[] = $parent;
                }
            }
        }
    }
}
