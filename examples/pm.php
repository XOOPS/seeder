<?php

declare(strict_types=1);

use Xoops\Seeder\Example\MessageSeeder;
use Xoops\Seeder\Xoops\Installation;
use Xoops\Seeder\Xoops\Target;

return static function (Installation $installation): void {
    $installation->manager->register(new MessageSeeder());
    $installation->targets['priv_msgs'] = Target::module(
        $installation->db,
        'pm',
        'message',
        'priv_msgs',
        'msg_id',
        [['from_userid', 'to_userid', 'subject', 'msg_time']],
    );
};
