<?php

declare(strict_types=1);

namespace XoopsModules\Publisher;

use Xoops\Seeder\AbstractSeeder;
use Xoops\Seeder\Dataset;

final class PublisherSeeder extends AbstractSeeder
{
    public function __construct()
    {
        parent::__construct(
            name: 'publisher',
            dependencies: ['users'],
            version: 3,
            module: 'publisher',
            tables: ['publisher_categories', 'publisher_items'],
        );
    }

    public function seed(Dataset $data): void
    {
        $seed = $data->config->seed;
        $rank = [];
        foreach ($data->users as $index => $author) {
            if ($author->active) {
                $rank[$index] = hash('sha256', "$seed/publisher.report.$index");
            }
        }
        asort($rank, SORT_STRING);
        $count = intdiv(count($rank) * $data->config->publisherPublishedPercent + 50, 100);
        $published = array_slice($rank, 0, $count, true);
        $slug = "community-garden-$seed";
        $category = $data->add('publisher_categories', 'garden', [
            'parentid' => 0,
            'name' => "Community garden ($seed)",
            'description' => 'Volunteer reports from the community garden.',
            'created' => $data->config->asOf - 94608000,
            'total' => $count,
            'short_url' => $slug,
            'meta_keywords' => 'community, garden',
            'meta_description' => 'News from the allotments.',
        ]);

        foreach ($data->users as $index => $author) {
            if (!$author->active) {
                continue;
            }
            $key = "report.$index";
            $fake = $data->faker("publisher.$key");
            $task = $fake->randomElement(['Building raised beds', 'Saving seeds', 'Planting herbs']);
            $summary = "Our team spent the morning on " . strtolower($task) . '.';
            $helpers = $fake->numberBetween(3, 15);
            $data->add('publisher_items', $key, [
                'categoryid' => $category,
                'uid' => $author->id,
                'title' => "$task — field report $seed/$index",
                'summary' => $summary,
                'body' => "$summary We had $helpers volunteers. Next week we will check the irrigation.",
                'datesub' => $fake->numberBetween($author->registered, $author->login),
                'dateexpire' => 0,
                'status' => isset($published[$index])
                    ? Constants::PUBLISHER_STATUS_PUBLISHED
                    : Constants::PUBLISHER_STATUS_OFFLINE,
                'short_url' => "$slug-$index",
                'meta_keywords' => 'garden, volunteers',
                'meta_description' => $summary,
                'dohtml' => 0,
                'cancomment' => 0,
                'notifypub' => 0,
            ]);
        }
    }
}
