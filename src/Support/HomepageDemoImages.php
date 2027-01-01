<?php

declare(strict_types=1);

namespace Capell\DemoKit\Support;

final class HomepageDemoImages
{
    private const string ASSET_DIRECTORY = 'vendor/capell-demo-kit/images';

    /** @var array<string, string> */
    private const array FILES = [
        'room' => 'room-a17879f07c57.webp',
        'lounge' => 'lounge-a3b5838259fe.webp',
        'desk' => 'desk-6acadb32a49b.webp',
    ];

    /** @var array<string, string> */
    private const array ALT = [
        'room' => 'White chairs round a wooden table by a window',
        'lounge' => 'A bright room with bookshelves, a blue sofa and armchairs',
        'desk' => 'A person writing on loose papers at a wooden table beside a mug',
    ];

    /** @var array<string, string> */
    private const array WIDGET_FILES = [
        'capell-home-hero-command-center' => self::FILES['room'],
        'capell-home-demo-showcase' => self::FILES['lounge'],
        'capell-extension-marketplace-showcase' => self::FILES['desk'],
    ];

    /** @return array{url: string, alt: string}|null The photograph with this name, for a page of the demo. */
    public static function picture(string $name): ?array
    {
        return isset(self::FILES[$name]) ? ['url' => self::source(self::FILES[$name])['url'], 'alt' => self::ALT[$name]] : null;
    }

    /** The place of the photograph in the package. */
    public static function path(string $name): ?string
    {
        return isset(self::FILES[$name]) ? dirname(__DIR__, 2) . '/resources/dist/images/' . self::FILES[$name] : null;
    }

    /** What the photograph shows, by the name of its file. */
    public static function altForFile(string $fileName): ?string
    {
        $name = array_search($fileName, self::FILES, true);

        return is_string($name) ? self::ALT[$name] : null;
    }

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
                'alt' => self::ALT['room'],
                'label' => 'Rooms',
                'value' => 'For two to twelve people',
                'status' => 'From £12 an hour',
            ],
            [
                'image' => self::source(self::WIDGET_FILES['capell-extension-marketplace-showcase']),
                'alt' => self::ALT['desk'],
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
