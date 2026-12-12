<?php

declare(strict_types=1);

namespace Xoops\Seeder;

use RuntimeException;

final class SqlSample
{
    public static function render(): string
    {
        $rows = [];
        SeedManager::withCoreSeeders()->run(
            new SeedConfiguration(),
            new Site(0, ['system' => 1], null),
            'users',
            static function ($seeder, $table, $key, $values) use (&$rows): int {
                $id = count($rows[$table] ?? []) + 1;
                $rows[$table][$id] = $values;
                return $id;
            },
        );
        $people = [];
        foreach ($rows['groups_users_link'] as $link) {
            if ($link['groupid'] !== 0) {
                $group = $rows['groups'][$link['groupid']];
                $people[] = self::tuple([...$rows['users'][$link['uid']], $group['name']]);
            }
        }
        $template = file_get_contents(dirname(__DIR__) . '/sql/sample.template.sql');
        if (!$template || count($people) !== 50) {
            throw new RuntimeException('Invalid SQL sample template or population.');
        }
        return strtr(str_replace("\r\n", "\n", $template), [
            '{{roles}}' => implode(",\n", array_map(self::tuple(...), $rows['groups'])),
            '{{people}}' => implode(",\n", $people),
        ]);
    }

    /** @param array<int|string,int|string> $fields */
    private static function tuple(array $fields): string
    {
        $values = [];
        foreach ($fields as $value) {
            if (is_string($value) && str_contains($value, '\\')) {
                throw new RuntimeException('Sample contains an ambiguous SQL escape.');
            }
            $values[] = is_int($value) ? $value : "'" . str_replace("'", "''", $value) . "'";
        }
        return '(' . implode(', ', $values) . ')';
    }
}
