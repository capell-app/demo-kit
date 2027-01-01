<?php

declare(strict_types=1);

use Capell\Core\Facades\CapellCore;
use Capell\DemoKit\Actions\BuildDemoGenerationPlanAction;

it('builds repeatable demo plans when a seed is supplied', function (): void {
    $first = BuildDemoGenerationPlanAction::run([
        'site_count' => 2,
        'pages' => 8,
        'languages' => ['all'],
        'seed' => 1234,
    ]);

    $second = BuildDemoGenerationPlanAction::run([
        'site_count' => 2,
        'pages' => 8,
        'languages' => ['all'],
        'seed' => 1234,
    ]);

    expect($second->toArray())->toBe($first->toArray());
});

it('exposes a stable fingerprint for idempotent demo generation', function (): void {
    $first = BuildDemoGenerationPlanAction::run([
        'site_count' => 2,
        'pages' => 8,
        'languages' => ['all'],
        'seed' => 4321,
    ]);

    $second = BuildDemoGenerationPlanAction::run([
        'site_count' => 2,
        'pages' => 8,
        'languages' => ['all'],
        'seed' => 4321,
    ]);

    expect($first->fingerprint())->toBe($second->fingerprint())
        ->and($first->fingerprint())->toHaveLength(64);
});

it('changes demo generation fingerprints when meaningful plan inputs change', function (): void {
    $baseline = BuildDemoGenerationPlanAction::run([
        'site_count' => 2,
        'pages' => 8,
        'languages' => ['all'],
        'seed' => 4321,
    ]);

    $differentPageCount = BuildDemoGenerationPlanAction::run([
        'site_count' => 2,
        'pages' => 9,
        'languages' => ['all'],
        'seed' => 4321,
    ]);

    $differentLanguages = BuildDemoGenerationPlanAction::run([
        'site_count' => 2,
        'pages' => 8,
        'languages' => ['en'],
        'seed' => 4321,
    ]);

    expect($differentPageCount->fingerprint())->not->toBe($baseline->fingerprint())
        ->and($differentLanguages->fingerprint())->not->toBe($baseline->fingerprint());
});

it('builds generated plans within requested scale controls', function (): void {
    $plan = BuildDemoGenerationPlanAction::run([
        'site_count' => 4,
        'pages' => 6,
        'languages' => ['random:2'],
        'seed' => 456,
    ]);

    expect($plan->sites)->toHaveCount(4)
        ->and($plan->languageCodes)->toHaveCount(2);

    foreach ($plan->sites as $site) {
        expect($site->pageCount())->toBe(6)
            ->and($site->languageCodes)->not()->toBeEmpty();
    }
});

it('includes curated rtl languages in generated demo plans', function (): void {
    $plan = BuildDemoGenerationPlanAction::run([
        'site_count' => 1,
        'pages' => 3,
        'languages' => ['ar'],
        'seed' => 246,
    ]);

    expect($plan->languageCodes)->toBe(['ar'])
        ->and($plan->sites[0]->languageCodes)->toBe(['ar']);
});

it('honours page counts larger than the base page name pool', function (): void {
    $plan = BuildDemoGenerationPlanAction::run([
        'site_count' => 1,
        'pages' => 50,
        'languages' => ['en'],
        'seed' => 789,
    ]);

    expect($plan->sites[0]->pageCount())->toBe(50);
});

it('reserves special pages first when page counts are small', function (): void {
    $plan = BuildDemoGenerationPlanAction::run([
        'site_count' => 1,
        'pages' => 3,
        'languages' => ['en'],
        'seed' => 246,
    ]);

    expect(demoPlanPageNames($plan->sites[0]->pages))->toBe([
        'Contact',
        'Pricing',
        'Good to know',
    ]);
});

it('names every page of a large demo once, and none for developers', function (): void {
    $plan = BuildDemoGenerationPlanAction::run([
        'site_count' => 1,
        'pages' => 50,
        'languages' => ['en'],
        'seed' => 789,
    ]);

    $pageNames = demoPlanPageNames($plan->sites[0]->pages);

    // Catches: a second Pricing further down, and a name for developers among the pages that fill up a large demo.
    expect(collect($pageNames)->duplicates()->all())->toBe([])
        ->and($pageNames)->toContain('Contact', 'Pricing', 'Good to know', 'Team', 'Meeting Rooms')
        ->not->toContain('FAQ')
        ->not->toContain('Homepage 2')
        ->not->toContain('Integrations')
        ->not->toContain('Implementation');
});

it('does not reserve a generic blog page when the blog package owns the blog route', function (): void {
    CapellCore::forcePackageInstalled('capell-app/blog');

    $plan = BuildDemoGenerationPlanAction::run([
        'site_count' => 1,
        'pages' => 20,
        'languages' => ['en'],
        'seed' => 789,
    ]);

    expect(demoPlanPageNames($plan->sites[0]->pages))->not()->toContain('Blog');
});

it('keeps generated demo page trees out of publishable config', function (): void {
    expect(config('capell-demo-kit.pages'))->toBeNull()
        ->and(config('capell-demo-kit.counts.pages_per_site'))->toBe([12, 30]);
});

/**
 * @param  array<array-key, mixed>  $pages
 * @return array<array-key, mixed>
 */
function demoPlanPageNames(array $pages): array
{
    return collect($pages)
        ->flatMap(fn (mixed $page): array => [
            $page->name['en'],
            ...demoPlanPageNames($page->children),
        ])
        ->values()
        ->all();
}
