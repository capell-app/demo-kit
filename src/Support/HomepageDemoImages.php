<?php

declare(strict_types=1);

namespace Capell\DemoKit\Support;

final class HomepageDemoImages
{
    private const string ASSET_DIRECTORY = 'vendor/capell-demo-kit/images';

    /** @var array<string, string> */
    private const array WIDGET_FILES = [
        'capell-home-hero-command-center' => 'room-a17879f07c57.webp',
        'capell-home-demo-showcase' => 'lounge-a3b5838259fe.webp',
        'capell-extension-marketplace-showcase' => 'desk-6acadb32a49b.webp',
    ];

    /** @return array{type: string, url: string}|null */
    public static function sourceForWidget(string $key): ?array
    {
        $filename = self::WIDGET_FILES[$key] ?? null;

        return is_string($filename) ? self::source($filename) : null;
    }

    /** @return list<array{image: array{type: string, url: string}, alt: string, label: string, value: string, status: string}> */
    public static function heroSlides(): array
    {
        return [
            [
                'image' => self::source(self::WIDGET_FILES['capell-home-hero-command-center']),
                'alt' => 'White chairs round a wooden table by a window',
                'label' => 'Rooms',
                'value' => 'For two to twelve people',
                'status' => 'From £12 an hour',
            ],
            [
                'image' => self::source(self::WIDGET_FILES['capell-extension-marketplace-showcase']),
                'alt' => 'A person writing on loose papers at a wooden table beside a mug',
                'label' => 'Desks',
                'value' => 'Bring your work and pick a seat',
                'status' => '£14 a day',
            ],
        ];
    }

    /** @return array{type: string, url: string} */
    private static function source(string $filename): array
    {
        $assetUrl = config('app.asset_url');
        $assetPrefix = is_string($assetUrl) ? parse_url($assetUrl, PHP_URL_PATH) : null;
        $assetPrefix = is_string($assetPrefix) ? trim($assetPrefix, '/') : '';
        $assetPrefix = $assetPrefix === '' ? '' : '/' . $assetPrefix;

        return [
            'type' => 'url',
            'url' => $assetPrefix . '/' . self::ASSET_DIRECTORY . '/' . $filename,
        ];
    }
}
