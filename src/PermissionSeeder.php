<?php

declare(strict_types=1);

namespace Xoops\Seeder;

final class PermissionSeeder extends AbstractSeeder
{
    public function __construct()
    {
        parent::__construct('permissions', ['groups'], tables: ['groups', 'group_permission']);
    }

    public function seed(Dataset $data): void
    {
        $system = $data->site->modules['system'];
        foreach (GroupSeeder::ROLES as $role) {
            $grant = ['gperm_groupid' => $data->id("groups:$role"), 'gperm_modid' => $system];
            foreach (array_keys($data->site->policies) as $module) {
                if (isset($data->site->modules[$module])) {
                    $data->add('group_permission', "$role.$module", $grant + [
                        'gperm_itemid' => $data->site->modules[$module],
                        'gperm_name' => 'module_read',
                    ]);
                }
            }
            if ($data->site->menuBlock !== null) {
                $data->add('group_permission', "$role.menu", $grant + [
                    'gperm_itemid' => $data->site->menuBlock,
                    'gperm_name' => 'block_read',
                ]);
            }
        }

        foreach ($data->site->policies as $module => $label) {
            if ($label === null || empty($data->site->admin[$module]) || !isset($data->site->modules[$module])) {
                continue;
            }
            // Demonstrate module administration with a dedicated group that has no members.
            $group = $data->add('groups', "$module.managers", [
                'name' => "Sample {$data->config->seed} $label Managers",
                'description' => "Empty group for reviewing $label administration rights",
                'group_type' => '',
            ]);
            foreach (['module_read', 'module_admin'] as $right) {
                $data->add('group_permission', "$module.managers.$right", [
                    'gperm_groupid' => $group,
                    'gperm_modid' => $system,
                    'gperm_itemid' => $data->site->modules[$module],
                    'gperm_name' => $right,
                ]);
            }
        }
    }
}
