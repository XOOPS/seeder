<?php

declare(strict_types=1);

namespace Xoops\Seeder;

final readonly class Site
{
    /** @var array<string,bool> Active module admin areas. */
    public array $admin;
    /** @deprecated Use $admin['pm'] instead. */
    public bool $pmAdmin;

    /**
     * @param array<string,int> $modules Active module IDs by directory.
     * @param array<string,bool>|bool $pmAdmin Legacy boolean or per-module administration flags.
     * @param array<string,string|null> $policies Readable modules and optional empty manager groups.
     */
    public function __construct(
        public int $registered,
        public array $modules,
        public ?int $menuBlock,
        array|bool $pmAdmin = false,
        public array $policies = ModulePolicies::DEFAULTS,
    ) {
        $this->admin = is_array($pmAdmin) ? $pmAdmin : ['pm' => $pmAdmin];
        $this->pmAdmin = $this->admin['pm'] ?? false;
    }
}
