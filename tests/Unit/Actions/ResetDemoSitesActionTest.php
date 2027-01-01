<?php

declare(strict_types=1);

use Capell\Core\Models\Blueprint;
use Capell\Core\Models\Language;
use Capell\Core\Models\Site;
use Capell\Core\Models\Theme;
use Capell\DemoKit\Actions\CreateDemoSiteAction;
use Capell\DemoKit\Actions\HasDemoSiteProvenanceAction;
use Capell\DemoKit\Actions\MarkDemoSiteProvenanceAction;
use Capell\DemoKit\Actions\ResetDemoSitesAction;

it('deletes only named sites carrying demo kit provenance during reset', function (): void {
    $demoSite = MarkDemoSiteProvenanceAction::run(
        Site::factory()->create(['name' => 'Harbour Digital']),
        madeByTheDemo: true,
    );
    $unmarkedNamedSite = Site::factory()->create(['name' => 'Summit Works']);
    $unrequestedDemoSite = MarkDemoSiteProvenanceAction::run(
        Site::factory()->create(['name' => 'Demo Reference']),
        madeByTheDemo: true,
    );

    $deleted = ResetDemoSitesAction::run([
        'Summit Works',
        'Harbour Digital',
    ]);

    expect($deleted->deleted)->toBe(1)
        ->and(Site::query()->whereKey($demoSite->getKey())->exists())->toBeFalse()
        ->and(Site::query()->whereKey($unmarkedNamedSite->getKey())->exists())->toBeTrue()
        ->and(Site::query()->whereKey($unrequestedDemoSite->getKey())->exists())->toBeTrue();
});

it('refuses to reuse an unmarked site as a demo site', function (): void {
    $site = Site::factory()->create(['name' => 'Customer Site']);

    expect(fn (): Site => CreateDemoSiteAction::run(
        name: $site->name,
        url: 'https://example.test',
        language: $site->language,
        languages: collect([$site->language]),
    ))->toThrow(
        RuntimeException::class,
        'Refusing to replace site [Customer Site] because it was not provisioned by Demo Kit.',
    );
});

it('explicitly adopts an existing unmarked site without replacing it', function (): void {
    $site = Site::factory()->create(['name' => 'Installed Site']);

    $adoptedSite = CreateDemoSiteAction::run(
        name: $site->name,
        url: 'https://example.test',
        language: $site->language,
        languages: collect([$site->language]),
        adoptExistingSite: true,
    );

    expect($adoptedSite->is($site))->toBeTrue()
        ->and(HasDemoSiteProvenanceAction::run($adoptedSite))->toBeTrue()
        ->and(Site::query()->where('name', 'Installed Site')->count())->toBe(1);
});

it('leaves no half made site behind when the address is taken', function (): void {
    $language = Language::factory()->english()->create();
    Blueprint::factory()->site()->default()->create();
    Theme::factory()->default()->create();
    Site::factory()->language($language)->withTranslations($language, siteDomainData: [
        'domain' => 'taken.example.test', 'scheme' => 'https', 'path' => null, 'status' => true,
    ])->create(['name' => 'Our Own Site']);

    expect(fn (): Site => CreateDemoSiteAction::run(
        name: 'Harbour Digital',
        url: 'https://taken.example.test',
        language: $language,
        languages: collect([$language]),
    ))->toThrow(Exception::class);

    expect(Site::query()->where('name', 'Harbour Digital')->exists())->toBeFalse();
});

it('marks newly created demo sites with durable provenance', function (): void {
    $language = Language::factory()->english()->create();
    Blueprint::factory()->site()->default()->create();
    Theme::factory()->default()->create();

    $site = CreateDemoSiteAction::run(
        name: 'Verified Demo Site',
        url: 'https://demo.example.test',
        language: $language,
        languages: collect([$language]),
    );

    expect(HasDemoSiteProvenanceAction::run($site))->toBeTrue()
        ->and(data_get($site->meta, 'demo_kit.provisioned_at'))->toBeString()->not->toBeEmpty();
});

it('leaves a site whole that the demo did not make, also after later runs', function (string $origin): void {
    // Catches: a reset that puts somebody's own site in the bin, with every page they wrote.
    $site = Site::factory()->create(['name' => 'Customer Site']);
    $run = static fn (): Site => CreateDemoSiteAction::run($site->name, 'https://example.test', $site->language, collect([$site->language]), adoptExistingSite: true);

    match ($origin) {
        'taken over' => $run(),
        // As an older demo marked it: it did not say whether it had made the site.
        'nothing recorded' => $site->update(['meta' => [...(array) $site->meta, 'demo_kit' => ['provisioned' => true]]]),
        // The mark of the site it was copied from came along.
        'a copy' => $site->update(['meta' => MarkDemoSiteProvenanceAction::run(Site::factory()->create(), madeByTheDemo: true)->meta]),
        default => throw new LogicException($origin),
    };
    $run();

    $reset = ResetDemoSitesAction::run(['Customer Site']);

    expect(Site::query()->whereKey($site->getKey())->exists())->toBeTrue()
        ->and($reset->deleted)->toBe(0)
        ->and(implode(' ', $reset->lines()))->toContain('Customer Site');
})->with(['taken over', 'nothing recorded', 'a copy']);

it('still bins a site that the demo made, also after later runs', function (): void {
    $language = Language::factory()->english()->create();
    Blueprint::factory()->site()->default()->create();
    Theme::factory()->default()->create();
    $run = static fn (): Site => CreateDemoSiteAction::run('Made Site', 'https://demo.example.test', $language, collect([$language]), adoptExistingSite: true);
    $site = $run();
    $run();

    expect(ResetDemoSitesAction::run(['Made Site'])->lines())->toBe([])
        ->and(Site::query()->whereKey($site->getKey())->exists())->toBeFalse();
});

it('frees the address of a reset demo site for a fresh one', function (): void {
    $language = Language::factory()->english()->create();
    Blueprint::factory()->site()->default()->create();
    Theme::factory()->default()->create();
    $makeDemoSite = fn (): Site => CreateDemoSiteAction::run(
        name: 'Harbour Digital',
        url: 'https://demo.example.test',
        language: $language,
        languages: collect([$language]),
    );
    $first = $makeDemoSite();

    ResetDemoSitesAction::run(['Harbour Digital']);
    $second = $makeDemoSite();

    expect($second->is($first))->toBeFalse()
        ->and($second->siteDomains()->where('domain', 'demo.example.test')->exists())->toBeTrue();
});
