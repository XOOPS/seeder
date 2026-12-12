<?php

declare(strict_types=1);

namespace Xoops\Seeder;

final class GroupSeeder extends AbstractSeeder
{
    public const ROLES = ['Moderators', 'Editors', 'Subscribers'];

    public function __construct()
    {
        parent::__construct('groups', tables: ['groups']);
    }

    public function seed(Dataset $data): void
    {
        foreach (self::ROLES as $role) {
            $data->add('groups', $role, [
                'name' => "Sample {$data->config->seed} $role",
                'description' => "Synthetic community $role",
                'group_type' => '',
            ]);
        }
    }
}
