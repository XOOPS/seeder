<?php

declare(strict_types=1);

namespace Xoops\Seeder;

use InvalidArgumentException;

final readonly class SeedConfiguration
{
    public const SIZES = ['small' => 50, 'medium' => 500, 'large' => 5000];
    public const AS_OF = 1767225600; // 2026-01-01 UTC

    public function __construct(
        public int $count = 50,
        public int $seed = 27,
        public string $locale = 'en_US',
        public int $asOf = self::AS_OF,
        public int $publisherPublishedPercent = 0,
    ) {
        if (
            $asOf < 94608001 || $asOf > 2147483647 || !preg_match('/^[a-z]{2}_[A-Z]{2}$/D', $locale)
            || !class_exists("Faker\\Provider\\$locale\\Person")
        ) {
            throw new InvalidArgumentException('Unsupported Faker locale or UTC epoch.');
        }
        if ($publisherPublishedPercent < 0 || $publisherPublishedPercent > 100) {
            throw new InvalidArgumentException('Expected a Publisher percentage from 0 to 100.');
        }
        if ($count < 1 || $count > 10000 || $seed < 0 || $seed > 2147483647) {
            throw new InvalidArgumentException('Expected 1–10000 users and a seed in 0–2147483647.');
        }
    }

    /** @param array<string,mixed> $settings */
    public static function parse(string $volume, string $seed, array $settings = []): self
    {
        $volume = (string) (self::SIZES[$volume] ?? $volume);
        if (!ctype_digit($volume) || !ctype_digit($seed)) {
            throw new InvalidArgumentException('Invalid volume or seed.');
        }
        $settings += ['locale' => 'en_US', 'asOf' => self::AS_OF, 'publisherPublishedPercent' => 0];
        if (!is_string($settings['locale']) || !is_int($settings['asOf'])) {
            throw new InvalidArgumentException('Expected a string locale and an integer asOf epoch.');
        }
        $percent = $settings['publisherPublishedPercent'];
        if (!is_int($percent)) {
            throw new InvalidArgumentException('Expected an integer Publisher percentage.');
        }
        return new self((int) $volume, (int) $seed, $settings['locale'], $settings['asOf'], $percent);
    }
}
