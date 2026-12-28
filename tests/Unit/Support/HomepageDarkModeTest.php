<?php

declare(strict_types=1);

use Capell\LayoutBuilder\Models\Widget;
use Dom\HTMLDocument;

require_once __DIR__ . '/../../Support/HomepageRender.php';

/**
 * @param  array<string, string>  $tokens
 * @return array{float, float, float}
 */
function homepageColour(string $css, array $tokens): array
{
    if (preg_match('/^color-mix\(in srgb, (.+?\)?) (\d+)%, (.+)\)$/', $css, $mix) === 1) {
        [$first, $second, $share] = [homepageColour($mix[1], $tokens), homepageColour($mix[3], $tokens), (int) $mix[2] / 100];

        return [
            $first[0] * $share + $second[0] * (1 - $share),
            $first[1] * $share + $second[1] * (1 - $share),
            $first[2] * $share + $second[2] * (1 - $share),
        ];
    }

    if (preg_match('/^var\((--[\w-]+), (#\w{6})\)$/', $css, $token) === 1) {
        $css = $tokens[$token[1]] ?? $token[2];
    }

    return [(float) hexdec(substr($css, 1, 2)), (float) hexdec(substr($css, 3, 2)), (float) hexdec(substr($css, 5, 2))];
}

/** @param array{float, float, float} $colour */
function homepageLuminance(array $colour): float
{
    $part = static fn (float $value): float => $value / 255 <= 0.04045 ? $value / 255 / 12.92 : (($value / 255 + 0.055) / 1.055) ** 2.4;

    return 0.2126 * $part($colour[0]) + 0.7152 * $part($colour[1]) + 0.0722 * $part($colour[2]);
}

it('keeps the words in the pills under the hero readable with any main colour', function (string $rule, string $primary): void {
    $html = renderHomepageWidget(new Widget(['key' => 'capell-home-hero-command-center']));
    // A theme gives these for its light side only.
    $tokens = ['--theme-primary' => $primary, '--theme-surface' => '#ffffff', '--theme-foreground' => '#241a2b'];

    expect(preg_match('/\n\s*' . preg_quote($rule, '/') . ' \{([^}]*)\}/', $html, $block))->toBe(1);
    preg_match_all('/^\s*(background|color): (color-mix.*);$/m', $block[1] ?? '', $values);
    $colours = array_combine($values[1], $values[2]);

    $words = homepageLuminance(homepageColour($colours['color'] ?? '', $tokens));
    $plate = homepageLuminance(homepageColour($colours['background'] ?? '', $tokens));

    expect((max($words, $plate) + 0.05) / (min($words, $plate) + 0.05))->toBeGreaterThanOrEqual(4.5);
})->with(['light' => '.capell-home-hero-highlight', 'dark' => '.dark .capell-home-hero-highlight'])
    ->with(['Foundation' => '#241a2b', 'blue' => '#315f8f', 'peach' => '#ffb08a', 'white' => '#ffffff', 'black' => '#000000']);

it('gives every dark word on a dark section a light colour in dark mode', function (string $key): void {
    $html = renderHomepageWidget(new Widget(['key' => $key]));
    $page = HTMLDocument::createFromString($html, LIBXML_NOERROR);
    preg_match_all('/\n\s*(\.dark\s[^{}]*)\{\s*color: rgb\([^}]*\}/', $html, $rules);
    $lit = [];

    foreach ($page->querySelectorAll((string) preg_replace('/\.dark\s+/', '', implode(', ', array_map(trim(...), $rules[1])))) as $element) {
        $lit[] = $element;
    }

    $dark = [];

    foreach ($page->querySelectorAll('p, span, strong, em, h2, h3') as $element) {
        $class = (string) $element->getAttribute('class');

        if (preg_match('/(?<!\S)text-(\[#(315f8f|1a1c1b)\]|slate-(500|600|950))/', $class) === 1
            && ! str_contains($class, 'bg-') && ! in_array($element, $lit, true)) {
            $dark[] = trim((string) $element->textContent);
        }
    }

    expect($lit)->not->toBeEmpty()->and($dark)->toBe([]);
})->with(['capell-home-proof-strip', 'capell-home-demo-showcase', 'capell-home-demo-widgets-carousel', 'capell-extension-marketplace-showcase', 'capell-home-technical-pipeline', 'capell-home-route-split']);
