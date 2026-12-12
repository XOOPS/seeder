<?php

declare(strict_types=1);

namespace Xoops\Seeder;

final class UserSeeder extends AbstractSeeder
{
    public function __construct()
    {
        parent::__construct('users', ['groups'], version: 3, tables: ['users', 'groups_users_link']);
    }

    public function seed(Dataset $data): void
    {
        for ($i = 1; $i <= $data->config->count; ++$i) {
            $fake = $data->faker("user.$i");
            $first = $fake->firstName();
            $last = $fake->lastName();
            $initial = mb_substr($last, 0, 1, 'UTF-8');
            $stem = strtolower((string) preg_replace('/[^a-zA-Z]/', '', $first . $initial));
            if ($stem === '') {
                $stem = $fake->randomElement(['birch', 'cedar', 'maple', 'oak', 'olive', 'pine', 'willow', 'elm']);
            }
            $username = substr($stem, 0, 9) . '_'
                . base_convert((string) $data->config->seed, 10, 36) . "_$i";
            $registered = $fake->numberBetween($data->config->asOf - 94608000, $data->config->asOf - 86400);
            $active = $i % 9 !== 0;
            $interest = $fake->randomElement(['photography', 'hiking', 'gardening', 'design', 'cycling', 'music']);
            $city = $fake->city();
            $recent = max($registered, $data->config->asOf - 7 * 86400);
            $since = $fake->numberBetween(0, 1) ? $recent : $registered;
            $login = $active ? $fake->numberBetween($since, $data->config->asOf) : 0;
            $uid = $data->add('users', "user.$i", [
                'name' => "$first $last",
                'uname' => $username,
                'email' => $username . '@example.invalid',
                'pass' => '!disabled',
                'user_avatar' => 'avatars/blank.gif',
                'user_regdate' => $registered,
                'last_login' => $login,
                'level' => (int) $active,
                'user_from' => $city,
                'user_occ' => $fake->jobTitle(),
                'user_intrest' => $interest,
                'bio' => "I live in $city and enjoy $interest. " . $fake->randomElement([
                    'I help organize our monthly meetup.',
                    'Always looking for a new weekend project.',
                    'I joined to share ideas with other volunteers.',
                    'I write short tutorials for beginners.',
                ]),
                'timezone_offset' => $fake->randomElement([-8, -7, -6, -5, 0, 1, 2, 8, 9]),
                'posts' => 0,
                'umode' => 'flat',
                'user_mailok' => 0,
                'notify_method' => 0,
            ]);
            $data->users[$i] = new SeedUser($uid, $registered, $login, $active);
            $role = match ($i % 10) {
                1 => 'Moderators',
                2, 3 => 'Editors',
                default => 'Subscribers',
            };
            $data->add('groups_users_link', "registered.$i", ['groupid' => $data->site->registered, 'uid' => $uid]);
            $data->add('groups_users_link', "role.$i", ['groupid' => $data->id("groups:$role"), 'uid' => $uid]);
        }
    }
}
