<?php

declare(strict_types=1);

use Capell\Core\Models\Language;
use Capell\Core\Models\Page;
use Capell\Core\Models\Site;
use Capell\Core\Support\Creator\BlueprintCreator;
use Capell\Core\Support\Creator\PageCreator;
use Capell\DemoKit\Actions\BuildDemoGenerationPlanAction;
use Capell\DemoKit\Data\DemoPagePlanData;
use Capell\DemoKit\LayoutBuilder\Actions\CreateLayoutBuilderDemoSiteAction;
use Capell\DemoKit\LayoutBuilder\Data\DemoSitePlanData;
use Capell\DemoKit\Support\Creator\DemoCreator;
use Capell\LayoutBuilder\Actions\InstallPackageAction as LayoutBuilderInstallPackageAction;
use Capell\LayoutBuilder\Support\Creator\TypeCreator;

/**
 * The firm's whole site as the demo makes it, home page included, under an address of its own such as example.com/tanyard.
 *
 * @param  Closure(string): string  $open  opens an address and gives back the page
 * @return array{0: Site, 1: array<string, string>} the site, and the HTML of each page by its name
 */
function walkTheFirmsSite(Closure $open, int $pages): array
{
    LayoutBuilderInstallPackageAction::run();
    resolve(BlueprintCreator::class)->createPageTypes();
    resolve(TypeCreator::class)->createWidgetTypes();

    $language = Language::factory()->english()->create();
    $site = Site::factory()->default()->language($language)->withTranslations($language, ['title' => 'Tanyard'])->create(['name' => 'Tanyard']);
    $site->siteDomains()->update(['path' => '/tanyard']);
    $site = Site::query()->whereKey($site->id)->sole();
    resolve(PageCreator::class)->createHomePage($site, $site->languages);
    $creator = new DemoCreator;
    $creator->setupSite($site);
    // Foundation's own showcase of a nature reserve, which a first site gets as well, is not the firm's.
    $firms = [$site->getHomePage()?->getKey()];

    $create = static function (DemoPagePlanData $plan, ?Page $parent = null) use (&$create, &$firms, $creator, $site): void {
        $page = $creator->createPage($plan->toContentTreeNode(), $site, $site->languages, $parent, createMedia: false);
        assert($page instanceof Page);
        $firms[] = $page->getKey();

        foreach ($plan->children as $child) {
            $create($child, $page);
        }
    };

    foreach (BuildDemoGenerationPlanAction::run(['sites' => ['Tanyard'], 'pages' => $pages, 'languages' => ['en'], 'seed' => 7])->sites[0]->pages as $plan) {
        $create($plan);
    }

    CreateLayoutBuilderDemoSiteAction::run(new DemoSitePlanData(site: $site->refresh(), contentTree: ['name' => ['en' => 'Root'], 'children' => []]));
    $html = [];

    foreach (Page::query()->whereKey($firms)->with('pageUrl')->get() as $page) {
        $html[$page->name] = $open((string) $page->pageUrl?->full_url);
    }

    // For somebody who wants to look at the pages: they are written to this folder.
    if (is_string($folder = getenv('WORKSPACE_PAGES_FOLDER') ?: null)) {
        foreach ($html as $name => $page) {
            file_put_contents($folder . '/' . str($name)->slug() . '.html', $page);
        }
    }

    return [$site, $html];
}

/** @return list<string> The sentences and labels that somebody sees in one part of a page. */
function wordsTheFirmSays(string $html, string $part): array
{
    $document = new DOMDocument;
    @$document->loadHTML('<?xml encoding="utf-8"?>' . $html, LIBXML_NONET);
    $texts = new DOMXPath($document)->query($part . '//text()[normalize-space() and not(ancestor::script or ancestor::style or ancestor::template or ancestor::noscript)]');
    assert($texts instanceof DOMNodeList);
    $words = [];

    foreach ($texts as $text) {
        array_push($words, ...(preg_split('/(?<=[.!?])\s+/', trim((string) preg_replace('/\s+/u', ' ', (string) $text->nodeValue))) ?: []));
    }

    return $words;
}

/** Words that a firm renting out desks has no reason to use, and somebody building websites has. */
function isForDevelopers(string $words): bool
{
    return preg_match('/\b(capell|laravel|filament|blade|tailwind|cms|packages?|widgets?|layouts?|markup|metadata|admin|render\w*|editorial|editors?|publish\w*|implementation|migrations?|cache\w*|routes?|templates?|governed|governance|handover|demo|placeholder|database|reusable|rollouts?|content model\w*|page shapes?|portable)\b/i', $words) === 1;
}

it('reads like the site of a firm that rents out desks, on every page', function (int $pages): void {
    // Catches: "0 admin metadata leaks" on the page with the services, "Book a visit" leading to "Page not found", and
    // the same three cards twice on one page.
    [$site, $visited] = walkTheFirmsSite(fn (string $address): string => (string) $this->get($address)->assertOk()->getContent(), $pages);
    $host = parse_url((string) $site->siteDomains()->firstOrFail()->full_url, PHP_URL_HOST);
    $faults = ['words for developers' => [], 'links that lead to no page' => [], 'shown twice' => []];
    $answers = [];

    expect(count($visited))->toBe($pages + 1);

    foreach ($visited as $name => $html) {
        foreach (array_filter(wordsTheFirmSays($html, '//main'), isForDevelopers(...)) as $words) {
            $faults['words for developers'][] = $name . ': ' . $words;
        }

        // One line at the foot of the page may say what made it.
        foreach (array_slice(array_filter([...wordsTheFirmSays($html, '//header'), ...wordsTheFirmSays($html, '//footer')], isForDevelopers(...)), 1) as $words) {
            $faults['words for developers'][] = $name . ', around the page: ' . $words;
        }

        $long = array_filter(wordsTheFirmSays($html, '//main'), static fn (string $words): bool => mb_strlen($words) > 24);

        foreach (array_keys(array_filter(array_count_values($long), static fn (int $times): bool => $times > 1)) as $words) {
            $faults['shown twice'][] = $name . ': ' . $words;
        }

        preg_match_all('/<a\b[^>]*\bhref="([^"#]+)/', $html, $links);

        foreach (array_unique($links[1]) as $link) {
            $link = html_entity_decode($link);
            $isElsewhere = preg_match('/^(mailto|tel):/', $link) === 1 || ! in_array(parse_url($link, PHP_URL_HOST), [null, $host], true);
            $answers[$link] ??= $isElsewhere ? 200 : $this->get($link)->getStatusCode();

            if ($answers[$link] !== 200) {
                $faults['links that lead to no page'][] = $name . ': ' . $link;
            }
        }
    }

    expect(array_map(static fn (array $found): array => array_values(array_unique($found)), $faults))->toBe(array_map(static fn (): array => [], $faults));
})->with(['the pages of the public demo' => 12, 'a demo with more pages than the firm has' => 20]);
