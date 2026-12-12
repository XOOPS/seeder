<?php

declare(strict_types=1);

namespace Xoops\Seeder\Example;

use Xoops\Seeder\AbstractSeeder;
use Xoops\Seeder\Dataset;
use Xoops\Seeder\SeedUser;

final class MessageSeeder extends AbstractSeeder
{
    public function __construct()
    {
        parent::__construct('pm', ['users', 'permissions'], version: 3, module: 'pm', tables: ['priv_msgs']);
    }

    public function seed(Dataset $data): void
    {
        $previous = null;
        foreach ($data->users as $i => $user) {
            if (!$user->active) {
                continue;
            }
            if (!($previous instanceof SeedUser)) {
                $previous = $user;
                continue;
            }
            // If the earlier author stopped visiting before signup, only the reverse direction fits.
            [$sender, $recipient] = $previous->login >= $user->registered
                ? [$previous, $user]
                : [$user, $previous];
            $fake = $data->faker("pm.$i");
            $topic = $fake->randomElement(['photo walk', 'design workshop', 'book swap', 'volunteer day']);
            $time = $fake->numberBetween(max($sender->registered, $recipient->registered), $sender->login);
            $data->add('priv_msgs', "pm.$i", [
                'from_userid' => $sender->id,
                'to_userid' => $recipient->id,
                'subject' => "Are you joining the $topic?",
                'msg_text' => "We are planning a $topic this Saturday. Can you help set up?",
                'msg_time' => $time,
                'read_msg' => $time > $recipient->login ? 0 : $fake->numberBetween(0, 1),
                'from_delete' => 0,
            ]);
            $previous = $user;
        }
    }
}
