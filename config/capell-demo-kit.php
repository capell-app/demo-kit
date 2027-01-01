<?php

declare(strict_types=1);

return [
    /*
    |--------------------------------------------------------------------------
    | Tour For Everybody
    |--------------------------------------------------------------------------
    |
    | Opens the welcome tour in each new session, also for people who have seen
    | it. That suits a demo, so it is on in local and testing applications only.
    | A public demo site turns it on with the environment setting.
    |
    */
    'presentation_mode' => env('CAPELL_DEMO_KIT_PRESENTATION_MODE', in_array(env('APP_ENV', 'production'), ['local', 'testing'], true)),

    /*
    |--------------------------------------------------------------------------
    | Result Links
    |--------------------------------------------------------------------------
    |
    | Lets a generation result show edit and public links for the demo site it
    | made. Demo content is never meant for production, so this defaults to
    | local and testing applications only.
    |
    */
    'result_links' => env('CAPELL_DEMO_KIT_RESULT_LINKS', in_array(env('APP_ENV', 'production'), ['local', 'testing'], true)),

    /*
    |--------------------------------------------------------------------------
    | Demo Generation
    |--------------------------------------------------------------------------
    |
    | Leave seed as null for a fresh random demo on each run. Set an integer
    | seed when screenshots, tests, or bug reports need a repeatable demo.
    |
    */
    'seed' => null,

    'counts' => [
        'sites' => 3,
        'languages_per_site' => [1, 4],
        'pages_per_site' => [12, 30],
        'page_depth' => [1, 4],
        'media_per_page' => [0, 2],
    ],

    'kitchen_sink' => [
        'target_widget_count' => 120,
        'eager_widget_limit' => 20,
        'context_page_count' => 24,
        'context_asset_limit' => 12,
    ],

    'health' => [
        'minimum_widget_count' => 5,
        'minimum_media_count' => 3,
        'homepage_opening_widget_keys' => [
            'capell-home-hero-command-center',
        ],
        'showcase_widget_order' => [
            'capell-home-hero-command-center',
            'capell-home-proof-strip',
            'capell-home-demo-showcase',
            'capell-home-technical-pipeline',
            'capell-home-final-cta',
        ],
        'widget_asset_minimums' => [],
        'placeholder_labels' => [
            'AP Card Grid',
            'AP Feature List',
            'Editorial Workflow',
            'Our Work',
            'Meet Our Team',
            'Client Logos',
        ],
    ],

    'archive' => [
        'url' => 'https://capell.app/demo.zip',
        'checksum' => 'cf39f86a46f45bc9246352472dbbc39f70d79ee52de06e3c04f51b58fb436957',
        'max_bytes' => 52428800,
    ],
];
