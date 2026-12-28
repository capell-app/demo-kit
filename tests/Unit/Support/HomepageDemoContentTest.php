<?php

declare(strict_types=1);

use Capell\DemoKit\Data\DemoProfileData;
use Capell\DemoKit\Support\HomepageDemoContent;
use Capell\DemoKit\Support\HomepageDemoImages;
use Capell\LayoutBuilder\Models\Widget;

require_once __DIR__ . '/../../Support/HomepageRender.php';

it('fills the home page with the words of a small organisation and none about the demo', function (): void {
    // Catches: "38 packages installed" and "not placeholder widgets" on the first page somebody trying Capell sees.
    $words = [];

    foreach (DemoProfileData::default()->showcaseWidgetOrder as $key) {
        $content = HomepageDemoContent::forWidget($key);
        expect($content)->not->toBeEmpty();
        array_walk_recursive($content, function (mixed $value) use (&$words): void {
            if (is_string($value) && ! str_starts_with($value, '/')) {
                $words[] = $value;
            }
        });
    }

    expect($words)->not->toBeEmpty();

    foreach ($words as $word) {
        expect($word)->not->toMatch('/\b(capell|laravel|cms|packages?|widgets?|layouts?|demo|cache|install\w*|extensions?)\b/i');
    }
});

it('says once, in the last section, that this is a sample site and where to change it', function (): void {
    $key = 'capell-home-final-cta';
    $note = HomepageDemoContent::forWidget($key)['note'] ?? null;
    throw_unless(is_string($note), RuntimeException::class, 'The last section has no note.');
    expect($note)->toContain('sample site');

    $new = renderHomepageWidget(new Widget(['key' => $key, 'meta' => ['content' => HomepageDemoContent::forWidget($key)]]));
    // Catches: the line showing up on a page whose owner wrote its words before the line existed.
    $older = renderHomepageWidget(new Widget(['key' => $key, 'meta' => ['content' => ['heading' => 'Our own heading']]]));

    expect($new)->toContain(e($note))
        ->and($older)->toContain('Our own heading')->not->toContain('sample site');
});

it('puts the edited list of the opening section in place of the sample list', function (): void {
    $merged = HomepageDemoContent::mergeForWidget('capell-home-hero-command-center', [
        'highlights' => ['Custom proof point'],
    ]);

    expect($merged['highlights'])->toBe(['Custom proof point']);
});

it('renders edited hero proof points as a semantic list without default copy or injected markup', function (): void {
    $highlights = ['An editor-owned proof point', '<script>untrusted()</script>'];
    $html = renderHomepageWidget(new Widget([
        'key' => 'capell-home-hero-command-center',
        'meta' => ['content' => ['highlights' => $highlights]],
    ]));

    expect(domQueryCount($html, '//ul/li[normalize-space(.)="An editor-owned proof point"]'))->toBe(1)
        ->and(domQueryCount($html, '//ul/li[normalize-space(.)="<script>untrusted()</script>"]'))->toBe(1)
        ->and(domQueryCount($html, '//li/script'))->toBe(0)
        ->and($html)->not->toContain('Step-free entrance');

    $empty = renderHomepageWidget(new Widget([
        'key' => 'capell-home-hero-command-center',
        'meta' => ['content' => ['highlights' => []]],
    ]));

    expect(domQueryCount($empty, '//li'))->toBe(0);
});

it('aligns the demo hero background selectors with the hero package', function (): void {
    // Required hooks and values protect the visual contract independently of formatting.
    $view = file_get_contents(dirname(__DIR__, 3) . '/resources/views/components/widget/homepage-section.blade.php');

    expect($view)
        ->toMatch('/\.widget\-capell\-home\-hero\-command\-center\s+\.hero\-background\s*,\s*/')
        ->toMatch('/\.widget\-capell\-home\-hero\-command\-center\s+\.capell\-hero\-background\s*\{\s*/');
});

it('keeps hero proof points token driven and above decorative layers', function (): void {
    // Required hooks and values protect the visual contract independently of formatting.
    $view = file_get_contents(dirname(__DIR__, 3) . '/resources/views/components/widget/homepage-section.blade.php');

    throw_unless(is_string($view), RuntimeException::class, 'Unable to read the Demo Kit homepage section view.');

    $borderFallbackCount = preg_match_all('/border-color:\s*#[0-9a-f]{6};\s*border-color:\s*color-mix\(/i', $view);
    $backgroundFallbackCount = preg_match_all('/background:\s*#[0-9a-f]{6};\s*background:\s*color-mix\(/i', $view);
    $textFallbackCount = preg_match_all('/color:\s*#[0-9a-f]{6};\s*color:\s*color-mix\(/i', $view);

    expect($view)
        ->toMatch('/\.capell\-home\-hero\-highlight\s*\{\s*/')
        ->toMatch('/var\s*\(\s*\-\-theme\-primary\s*,\s*\#315f8f\s*\)\s*/')
        ->toMatch('/var\s*\(\s*\-\-theme\-surface\s*,\s*\#ffffff\s*\)\s*/')
        ->toMatch('/var\s*\(\s*\-\-theme\-foreground\s*,\s*\#1a1c1b\s*\)\s*/')
        ->toMatch('/\.dark\s+\.capell\-home\-hero\-highlight\s*\{\s*/')
        ->toMatch('/class="capell\-home\-hero\-grid\s+relative\s+z\-10"/')
        ->toMatch('/class="capell\-home\-hero\-copy\s+grid\s+gap\-6"/')
        ->toMatch('/class="capell\-home\-hero\-highlight\s+rounded\-full/')
        ->and($borderFallbackCount)->toBe(2)
        ->and($backgroundFallbackCount)->toBe(2)
        ->and($textFallbackCount)->toBe(2);
});

it('puts a dot for each photograph in the strip below it before the slider starts', function (): void {
    // Catches: an empty row under the photograph, for as long as the slider's script has not run.
    $html = renderHomepageWidget(new Widget(['key' => 'capell-home-hero-command-center', 'meta' => []]));

    expect(domQueryCount($html, '//*[contains(@class, "swiper-pagination")]/span[contains(@class, "swiper-pagination-bullet")]'))
        ->toBe(count(HomepageDemoImages::heroSlides()));
});
