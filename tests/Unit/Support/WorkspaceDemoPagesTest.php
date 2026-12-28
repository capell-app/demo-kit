<?php

declare(strict_types=1);

use Capell\Core\Facades\CapellCore;
use Capell\Core\Models\Page;
use Capell\DemoKit\Support\DemoPageContentAssetSections;
use Capell\DemoKit\Support\HomepageDemoContent;
use Capell\DemoKit\Support\WorkspaceDemoPages;
use Illuminate\View\ComponentAttributeBag;
use Livewire\Blaze\Blaze;

require_once __DIR__ . '/../../Support/HomepageRender.php';

dataset('workspace pages', ['Pricing', 'Contact', WorkspaceDemoPages::GOOD_TO_KNOW]);

/** The page as a visitor of a site without stored sections gets it. */
function renderWorkspacePage(string $name): string
{
    $widget = foundationWidgetViewFixture([], count: 0);
    $widget->key = 'demo-page-content';
    view()->addNamespace('capell-demo-kit', dirname(__DIR__, 3) . '/resources/views');
    CapellCore::partialMock()->shouldReceive('hasAsset')->with('Section')->andReturnFalse();
    $wasBlazeEnabled = Blaze::isEnabled();
    Blaze::disable();

    try {
        return view('capell-demo-kit::components.widget.demo-page-content', [
            'pageRecord' => new Page(['name' => $name, 'meta' => ['show_hero' => false]]),
            'widget' => $widget, 'container' => [], 'containerKey' => 'main', 'containerWidth' => null,
            'loop' => (object) ['index' => 0], 'attributes' => new ComponentAttributeBag, 'widgetData' => [],
        ])->render();
    } finally {
        if ($wasBlazeEnabled) {
            Blaze::enable();
        }
    }
}

it('writes the page in the words of the workspace and none about the demo', function (string $page): void {
    $words = [...WorkspaceDemoPages::paragraphs($page), ...array_filter([WorkspaceDemoPages::opening($page)])];
    $section = WorkspaceDemoPages::section($page);
    throw_unless(is_array($section), RuntimeException::class, 'The page has no section.');

    array_walk_recursive($section, function (mixed $value, int|string $key) use (&$words): void {
        if (is_string($value) && ! in_array($key, ['variant', 'layout', 'href'], true)) {
            $words[] = $value;
        }
    });

    foreach ($words as $word) {
        expect($word)->not->toBe('')
            ->not->toMatch('/\b(capell|laravel|cms|packages?|widgets?|layouts?|demo|cache|migration|implementation|GBP)\b/i');
    }
})->with('workspace pages');

it('names the same prices, address and hours as the home page', function (): void {
    // Catches: a price changed on one page and not on the other.
    $home = json_encode(HomepageDemoContent::all(), JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
    $pricing = json_encode(WorkspaceDemoPages::section('Pricing'), JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
    $contact = json_encode(WorkspaceDemoPages::section('Contact'), JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);

    foreach (['£14 a day', '£12 an hour', 'Monday to Friday, 8am to 6pm', 'between 2pm and 4pm'] as $fact) {
        expect($home)->toContain($fact)->and($pricing)->toContain($fact);
    }

    expect($home)->toContain('12 Mill Street, Aldermere')
        ->and($contact)->toContain('12 Mill Street, Aldermere')->toContain('8am to 6pm');
});

it('shows each page once, without fixed text that its owner cannot change', function (string $page): void {
    // Catches: "Capell Studio, London", a form whose button did nothing, and a second set of prices under the first.
    $html = renderWorkspacePage($page);
    $title = WorkspaceDemoPages::section($page)['title'] ?? null;
    throw_unless(is_string($title), RuntimeException::class, 'The section has no title.');

    expect(substr_count($html, e($title)))->toBe(1)
        ->and(substr_count($html, '<h2'))->toBe(1)
        ->and($html)->not->toContain('<form')
        ->not->toContain('How this page is assembled')
        ->not->toMatch('/\b(Capell Studio|London|GBP|rollout|business hours)\b/');
})->with('workspace pages');

it('leads on from the prices and the questions, and lets a phone ring or write', function (): void {
    expect(renderWorkspacePage('Pricing'))->toContain('href="/contact"')
        ->and(renderWorkspacePage(WorkspaceDemoPages::GOOD_TO_KNOW))->toContain('href="/contact"')
        ->and(renderWorkspacePage('Contact'))->toContain('href="tel:01632960144"')->toContain('href="mailto:hello@tanyard.example"');
});

it('does not bring back a section that an owner took off the page', function (): void {
    CapellCore::partialMock()->shouldReceive('hasAsset')->with('Section')->andReturnTrue();

    expect(resolve(DemoPageContentAssetSections::class)->withoutStorage('Pricing'))->toBe([]);
});

it('names every kind of white card in its colours for dark mode', function (): void {
    // Catches: pale words on a card that stayed white in dark mode, because its element was missing from the list.
    $folder = dirname(__DIR__, 3) . '/resources/views/components/widget/';
    $page = (string) file_get_contents($folder . 'demo-page-content.blade.php');
    $sections = (string) file_get_contents($folder . 'demo-page-content-assets.blade.php');
    preg_match("/:where\\(([^)]*)\\)\\[class\\*='bg-white'\\]/", $page, $listed);
    preg_match_all('/<([a-z]+)[^<>]*class="[^"]*\\bbg-white\\b/', $page . $sections, $used);

    expect(array_values(array_diff(array_unique($used[1]), explode(', ', $listed[1] ?? ''))))->toBe([])
        ->and($used[1])->not->toBeEmpty();
});
