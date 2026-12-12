<?php

declare(strict_types=1);

namespace Xoops\Seeder;

final class ProfileSeeder extends AbstractSeeder
{
    /** @param array<string,string> $fields Site-approved text fields mapped to Faker formatters. */
    public function __construct(private readonly array $fields = [])
    {
        foreach ($fields as $name => $format) {
            if (
                !preg_match('/^[a-z][a-z0-9_]*$/D', $name) || $name === 'profile_id'
                || !in_array($format, ['city', 'jobTitle', 'word', 'sentence'], true)
            ) {
                throw new \InvalidArgumentException('Unsupported profile text field or formatter.');
            }
        }
        parent::__construct('profile', ['users'], module: 'profile', tables: ['profile_profile']);
    }

    public function seed(Dataset $data): void
    {
        foreach ($data->users as $i => $user) {
            $values = ['profile_id' => $user->id];
            foreach ($this->fields as $name => $format) {
                $values[$name] = $data->faker("profile.$i.$name")->format($format);
            }
            $data->add('profile_profile', "profile.$i", $values);
        }
    }
}
