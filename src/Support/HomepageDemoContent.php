<?php

declare(strict_types=1);

namespace Capell\DemoKit\Support;

final class HomepageDemoContent
{
    /**
     * @return array<string, mixed>
     */
    public static function forWidget(string $key): array
    {
        return self::all()[$key] ?? [];
    }

    /**
     * @param  array<array-key, mixed>|null  $content
     * @return array<string, mixed>
     */
    public static function mergeForWidget(string $key, ?array $content): array
    {
        return self::merge(self::forWidget($key), is_array($content) ? $content : []);
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    public static function all(): array
    {
        return [
            'capell-home-hero-command-center' => [
                'eyebrow' => 'Tanyard, Aldermere',
                'heading' => 'Desks and meeting rooms in the middle of town',
                'copy' => 'Rent a desk for the day or a room for the hour. You will find us at 12 Mill Street, five minutes’ walk from the station.',
                'highlights' => [
                    'Step-free entrance',
                    'Free tea and coffee',
                    'Covered bike racks',
                ],
                'primary_label' => 'See prices',
                'primary_url' => '/pricing',
                'secondary_label' => 'Book a visit',
                'secondary_url' => '/contact',
                'system_board_label' => 'Photographs of Tanyard',
                'pagination_label' => 'Choose a photograph',
                'slides' => HomepageDemoImages::heroSlides(),
            ],
            'capell-home-proof-strip' => [
                'label' => 'Tanyard at a glance',
                'metrics' => [
                    ['value' => '24', 'label' => 'desks'],
                    ['value' => '5', 'label' => 'meeting rooms'],
                    ['value' => '£14', 'label' => 'for a day at a desk'],
                    ['value' => '8 to 6', 'label' => 'Monday to Friday'],
                ],
            ],
            'capell-home-demo-showcase' => [
                'eyebrow' => 'What you can book',
                'heading' => 'A desk, a room or an hour of help',
                'copy' => 'Come once or come every week. You pay for the time you use, and there is no contract.',
                'image_alt' => 'A bright room with bookshelves, a blue sofa and armchairs',
                'cards' => [
                    [
                        'eyebrow' => 'Desks',
                        'title' => '£14 a day',
                        'copy' => 'Take any free desk when you arrive. Wi-Fi, a locker and the printer are included.',
                    ],
                    [
                        'eyebrow' => 'Meeting rooms',
                        'title' => 'From £12 an hour',
                        'copy' => 'Five rooms, for two to twelve people. Each has a table, a screen and a whiteboard.',
                    ],
                    [
                        'eyebrow' => 'Computer help',
                        'title' => 'Free on Thursdays',
                        'copy' => 'Bring your laptop between 2pm and 4pm, and one of us will sit down with you.',
                    ],
                ],
            ],
            'capell-home-demo-widgets-carousel' => [
                'eyebrow' => 'Demo widgets',
                'heading' => 'Small interactive widgets that feel like a real CMS',
                'copy' => 'These package-owned widgets fill out the homepage with concrete CMS behaviours while keeping the public frontend static, inspectable, and safe.',
                'state_label' => 'Demo state',
                'previous_label' => 'Previous demo widgets',
                'next_label' => 'Next demo widgets',
                'pages_label' => 'Demo widget carousel pages',
                'page_button_label' => 'Show demo widget set',
                'items' => [
                    ['code' => 'WF', 'label' => 'Workflow', 'title' => 'Editorial workflow', 'description' => 'Draft, review, preview, approve, and publish from one traceable content queue.', 'metric' => '5 states'],
                    ['code' => 'TH', 'label' => 'Theme', 'title' => 'Theme controls', 'description' => 'Expose colors, spacing, navigation, and footer settings without leaking admin data.', 'metric' => '12 tokens'],
                    ['code' => 'CL', 'label' => 'Library', 'title' => 'Content library', 'description' => 'Reusable sections and typed widgets keep page building consistent across sites.', 'metric' => '34 widgets'],
                    ['code' => 'SI', 'label' => 'Insights', 'title' => 'Search insights', 'description' => 'Show what visitors search for and which pages need better content coverage.', 'metric' => '8 queries'],
                    ['code' => 'NL', 'label' => 'Newsletter', 'title' => 'Newsletter capture', 'description' => 'Place package-owned signup widgets into layouts with clear consent copy.', 'metric' => '3 lists'],
                    ['code' => 'RC', 'label' => 'Release', 'title' => 'Release checklist', 'description' => 'Verify cache, sitemap, assets, forms, and public output before handover.', 'metric' => '9 checks'],
                    ['code' => 'MA', 'label' => 'Media', 'title' => 'Media automation', 'description' => 'Generated conversions and alt text prompts keep image-heavy pages maintainable.', 'metric' => '4 sizes'],
                    ['code' => 'TR', 'label' => 'Locales', 'title' => 'Translation queue', 'description' => 'Track localized content coverage without changing the public rendering contract.', 'metric' => '6 locales'],
                ],
            ],
            'capell-extension-marketplace-showcase' => [
                'eyebrow' => 'Marketplace extensions',
                'heading' => 'Extension pages that help teams decide',
                'copy' => 'Extension detail pages show the contract behind each package: install eligibility, licence state, surfaces, dependencies, frontend budget, health status, documentation, feedback controls, and screenshot galleries.',
                'image_alt' => 'Capell marketplace screenshot preview',
                'cards' => [
                    ['title' => 'See the product before installing', 'copy' => 'Large screenshots make admin pages, frontend components, settings screens, and workflows visible without leaving Capell.'],
                    ['title' => 'Keep extension boundaries explicit', 'copy' => 'Surfaces, dependencies, contribution counts, and performance budgets tell developers what the extension adds.'],
                    ['title' => 'Connect docs to the buying decision', 'copy' => 'Public and entitled documentation sit beside licence status, access checks, version history, and Marketplace actions.'],
                ],
            ],
            'capell-home-technical-pipeline' => [
                'eyebrow' => 'Your first day',
                'heading' => 'How it works',
                'copy' => 'Most people book the day before. If you are passing, come in and ask at the front desk.',
                'steps' => [
                    ['number' => '1', 'title' => 'Pick a day', 'copy' => 'Send us a message, or ring the front desk.'],
                    ['number' => '2', 'title' => 'Hear from us', 'copy' => 'We reply the same day and tell you what is free.'],
                    ['number' => '3', 'title' => 'Come in', 'copy' => 'We show you round and find you a seat.'],
                    ['number' => '4', 'title' => 'Pay as you leave', 'copy' => 'Pay by card. We email you the receipt.'],
                ],
            ],
            'capell-home-route-split' => [
                'items' => [
                    ['eyebrow' => 'Resources hub', 'title' => 'Technical guides and launch checklists', 'cta' => 'Read the CMS playbook', 'url' => '/resources'],
                    ['eyebrow' => 'Pricing', 'title' => 'Licensing and support for production teams', 'cta' => 'Plan the rollout', 'url' => '/pricing'],
                    ['eyebrow' => 'Contact', 'title' => 'Architecture, migration, and package support', 'cta' => 'Start scoping', 'url' => '/contact#scoping'],
                ],
            ],
            'capell-home-final-cta' => [
                'eyebrow' => 'Visit us',
                'heading' => 'Come and see it first',
                'copy' => '12 Mill Street, Aldermere. Open Monday to Friday, 8am to 6pm.',
                'action_label' => 'Book a visit',
                'action_url' => '/contact',
                'note' => 'This is a sample site. To put your own words here, open Pages in the admin and edit the home page.',
            ],
        ];
    }

    /**
     * @param  array<string, mixed>  $defaults
     * @param  array<array-key, mixed>  $content
     * @return array<string, mixed>
     */
    private static function merge(array $defaults, array $content): array
    {
        foreach ($content as $key => $value) {
            if (! is_string($key)) {
                continue;
            }

            if (is_array($value) && array_is_list($value)) {
                $defaults[$key] = $value;

                continue;
            }

            if (is_array($value) && isset($defaults[$key]) && is_array($defaults[$key]) && ! array_is_list($defaults[$key])) {
                $defaults[$key] = self::merge($defaults[$key], $value);

                continue;
            }

            $defaults[$key] = $value;
        }

        return $defaults;
    }
}
