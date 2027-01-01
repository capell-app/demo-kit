<?php

declare(strict_types=1);

use Symfony\Component\Finder\Finder;

it('gives out only pictures with a recorded maker, source page and free licence', function (): void {
    $package = dirname(__DIR__, 3);
    $manifest = json_decode((string) file_get_contents($package . '/demo-assets.json'), true, flags: JSON_THROW_ON_ERROR);
    $assets = data_get($manifest, 'assets');
    $records = collect(is_array($assets) ? $assets : [])->keyBy('file');
    $pictures = [];

    foreach (Finder::create()->files()->in([$package . '/demo', $package . '/resources'])->name('/\.(jpe?g|png|webp|avif|gif)$/i') as $file) {
        $pictures[substr($file->getPathname(), strlen($package) + 1)] = $file->getPathname();
    }

    $problems = [];

    foreach ($pictures as $name => $path) {
        $record = $records->get($name);
        $source = data_get($record, 'provenance.source');

        $missing = array_keys(array_filter([
            'free licence' => ! in_array(data_get($record, 'licence'), ['CC0 1.0', 'Public domain'], true),
            'maker' => blank(data_get($record, 'provenance.maker')),
            'source page' => ! is_string($source) || ! str_starts_with($source, 'https://'),
            'matching sha256' => data_get($record, 'sha256') !== hash_file('sha256', $path),
        ]));

        if ($missing !== []) {
            $problems[$name] = $missing;
        }
    }

    expect($pictures)->not->toBeEmpty()
        ->and($problems)->toBe([])
        ->and($records->keys()->diff(array_keys($pictures))->values()->all())->toBe([]);
});

it('gives the makers of the sample film the credit their licence asks for', function (): void {
    $credits = (string) file_get_contents(dirname(__DIR__, 3) . '/docs/credits-and-acknowledgements.md');

    expect($credits)->toContain('Big Buck Bunny')
        ->toContain('(c) copyright 2008, Blender Foundation / www.bigbuckbunny.org')
        ->toContain('Janus Bager Kristensen')
        ->toContain('https://creativecommons.org/licenses/by/3.0/');
});
