<?php

declare(strict_types=1);

use Capell\Core\Actions\CreateSiteAction;
use Capell\Core\Enums\LayoutEnum;
use Capell\Core\Models\Language;
use Capell\Core\Models\Layout;
use Capell\Core\Models\Page;
use Capell\Core\Models\PageUrl;
use Capell\Core\Models\Site;
use Capell\Core\Models\Translation;
use Capell\Core\Support\Creator\BlueprintCreator;
use Capell\Core\Support\Creator\PageCreator;
use Capell\DemoKit\Actions\InstallKitchenSinkDemoPageAction;
use Capell\DemoKit\Actions\RefreshDemoStitchPagesAction;
use Capell\DemoKit\LayoutBuilder\Actions\CreateLayoutBuilderDemoSiteAction;
use Capell\DemoKit\LayoutBuilder\Data\DemoSitePlanData;
use Capell\DemoKit\Support\Creator\DemoCreator;
use Capell\LayoutBuilder\Actions\InstallPackageAction as LayoutBuilderInstallPackageAction;
use Capell\LayoutBuilder\Models\Widget;
use Capell\LayoutBuilder\Models\WidgetAsset;
use Capell\LayoutBuilder\Support\Creator\DemoFingerprint;
use Capell\LayoutBuilder\Support\Creator\InstalledRecord;
use Capell\LayoutBuilder\Support\Creator\KeptRecords;
use Capell\LayoutBuilder\Support\Creator\TypeCreator;
use Capell\Tests\Fixtures\Models\User;
use Illuminate\Support\Facades\Artisan;

beforeEach(function (): void {
    LayoutBuilderInstallPackageAction::run();
    resolve(BlueprintCreator::class)->createPageTypes();
    resolve(TypeCreator::class)->createWidgetTypes();
    config()->set('capell-demo-kit.kitchen_sink.target_widget_count', 12);
    config()->set('capell-demo-kit.kitchen_sink.eager_widget_limit', 11);
    config()->set('capell-demo-kit.kitchen_sink.context_page_count', 2);
    config()->set('capell-demo-kit.kitchen_sink.context_asset_limit', 2);
});

function demoRunSite(): Site
{
    $language = Language::factory()->english()->create();
    $site = Site::factory()->default()->language($language)->withTranslations($language)->create(['name' => 'Our demo']);
    resolve(PageCreator::class)->createHomePage($site, $site->languages);

    return $site->refresh();
}

function demoRunHomepage(Site $site): void
{
    expect(CreateLayoutBuilderDemoSiteAction::run(new DemoSitePlanData(site: $site, contentTree: ['name' => ['en' => 'Root'], 'children' => []])))->toBeTrue();
}

function demoRunPage(Site $site, string $name = 'Services'): Page
{
    $page = (new DemoCreator)->createPage(['name' => ['en' => $name]], $site, $site->languages, createMedia: false);
    assert($page instanceof Page);

    return $page->refresh();
}

function demoRunWidget(string $key): Widget
{
    return Widget::query()->where('key', $key)->sole();
}

function demoRunLayout(string $key): Layout
{
    return Layout::query()->where('key', $key)->sole();
}

function demoRunWords(Page|Site|Widget $record): Translation
{
    $words = $record->translations()->oldest('id')->firstOrFail();
    assert($words instanceof Translation);

    return $words;
}

it('leaves the changed sections and the rearranged layout of the home page alone', function (): void {
    $site = demoRunSite();
    demoRunHomepage($site);
    $strip = demoRunWidget('capell-home-proof-strip');
    $strip->forceFill(['meta->content' => ['heading' => 'Our own words']])->save();
    $hero = demoRunWidget('capell-home-hero-command-center');
    demoRunWords($hero)->update(['title' => 'Our hero']);
    $home = demoRunLayout(LayoutEnum::Home->value);
    $home->update(['containers' => array_reverse($home->containers ?? [], true)]);
    $arranged = demoRunLayout(LayoutEnum::Home->value)->containers;

    demoRunHomepage($site);

    expect(data_get(demoRunWidget('capell-home-proof-strip')->meta, 'content'))->toBe(['heading' => 'Our own words'])
        ->and(demoRunWords(demoRunWidget('capell-home-hero-command-center'))->title)->toBe('Our hero')
        ->and(array_keys(demoRunLayout(LayoutEnum::Home->value)->containers ?? []))->toBe(array_keys($arranged ?? []));
});

it('leaves the layout chosen for the home page alone', function (): void {
    $site = demoRunSite();
    demoRunHomepage($site);
    $ours = Layout::factory()->create(['key' => 'our-own-home']);
    $site->getHomePage()?->update(['layout_id' => $ours->id]);

    demoRunHomepage($site->refresh());

    expect($site->refresh()->getHomePage()?->layout_id)->toBe($ours->id);
});

it('leaves the changed layouts and shared sections of the demo pages alone', function (): void {
    $site = demoRunSite();
    demoRunPage($site, 'Pricing');
    demoRunPage($site, 'Contact');
    demoRunLayout('capell-demo-pricing')->update(['name' => 'Our pricing', 'containers' => ['main' => ['widgets' => []]]]);
    demoRunLayout('contact-standalone')->update(['containers' => ['main' => ['widgets' => []]]]);
    $banner = demoRunWidget('page-bottom-banner');
    $banner->forceFill(['meta->title' => 'Our banner'])->save();
    $hero = demoRunWidget('demo-page-hero');
    $hero->update(['name' => 'Our page hero']);

    demoRunPage($site, 'Pricing');
    demoRunPage($site, 'Contact');

    expect(demoRunLayout('capell-demo-pricing')->name)->toBe('Our pricing')
        ->and(data_get(demoRunLayout('capell-demo-pricing')->containers, 'main.widgets'))->toBe([])
        ->and(data_get(demoRunLayout('contact-standalone')->containers, 'main.widgets'))->toBe([])
        ->and(data_get(demoRunWidget('page-bottom-banner')->meta, 'title'))->toBe('Our banner')
        ->and(demoRunWidget('demo-page-hero')->name)->toBe('Our page hero');
});

it('leaves the words of a changed page alone, and makes no second page', function (string $name): void {
    $site = demoRunSite();
    $page = demoRunPage($site, $name);
    demoRunWords($page)->update(['title' => 'Our services', 'content' => '<p>Ours.</p>']);

    $again = demoRunPage($site, $name);
    (new DemoCreator)->refreshDemoPage($again, $site->languages, refreshUrls: false);

    expect($again->is($page))->toBeTrue()
        ->and(demoRunWords($page))->title->toBe('Our services')->content->toBe('<p>Ours.</p>');
})->with(['Services', 'Pricing', 'Contact', 'Good to know']);

it('leaves a changed or removed section of a demo page alone', function (): void {
    $site = demoRunSite();
    $services = demoRunPage($site);
    $pricing = demoRunPage($site, 'Pricing');
    $placed = WidgetAsset::query()->whereMorphedTo('pageable', $services)->sole();
    $placed->forceFill(['meta->title' => 'Our workbench'])->save();
    WidgetAsset::query()->whereMorphedTo('pageable', $pricing)->sole()->delete();

    demoRunPage($site);
    demoRunPage($site, 'Pricing');

    expect(data_get(WidgetAsset::query()->whereMorphedTo('pageable', $services)->sole()->meta, 'title'))->toBe('Our workbench')
        ->and(WidgetAsset::query()->whereMorphedTo('pageable', $pricing)->exists())->toBeFalse();
});

it('leaves the words of the site alone', function (): void {
    $site = demoRunSite();
    (new DemoCreator)->setupSite($site);
    $site->refresh()->forceFill(['meta->phone' => '0800 OURS', 'meta->social_links' => []])->save();
    $words = demoRunWords($site);
    $words->forceFill(['title' => 'Our name', 'meta->footer_copy' => 'Our footer', 'meta->phone' => null])->save();

    (new DemoCreator)->setupSite($site->refresh());

    $site->refresh();
    $words->refresh();

    expect($site->meta)->toMatchArray(['phone' => '0800 OURS', 'social_links' => []]);
    expect($words->title)->toBe('Our name');
    expect($words->meta)->toMatchArray(['footer_copy' => 'Our footer', 'phone' => null]);

    // The plain name of the site, and Core's own line, are words as well once somebody chose them.
    $words->forceFill(['title' => $site->name, 'meta->footer_copy' => CreateSiteAction::FOOTER_LINE])->save();

    (new DemoCreator)->setupSite($site->refresh());

    $words->refresh();

    expect($words->title)->toBe($site->name)
        ->and(data_get($words->meta, 'footer_copy'))->toBe(CreateSiteAction::FOOTER_LINE);
});

it('leaves what somebody changed on the kitchen sink page alone and says so', function (): void {
    $site = demoRunSite();
    $page = InstallKitchenSinkDemoPageAction::run($site);
    $source = demoRunWidget('kitchen-sink-hero-top');
    demoRunWords($source)->update(['title' => 'Our opening']);
    $forms = demoRunWidget('kitchen-sink-forms');
    $forms->forceFill(['meta->family' => 'Ours'])->save();
    $latest = demoRunWidget('latest-pages');
    $latest->forceFill(['meta->limit' => 9])->save();
    demoRunLayout('kitchen-sink-demo')->update(['name' => 'Our sink', 'containers' => ['main' => ['widgets' => []]]]);
    $child = $page->children()->firstOrFail();
    demoRunWords($child)->update(['title' => 'Our child']);
    WidgetAsset::query()->whereMorphedTo('pageable', $page)->firstOrFail()->update(['order' => 777]);

    expect(Artisan::call('capell:demo-kit-kitchen-sink'))->toBe(0);
    $output = Artisan::output();

    expect(demoRunWords(demoRunWidget('kitchen-sink-hero-top'))->title)->toBe('Our opening')
        ->and(data_get(demoRunWidget('kitchen-sink-forms')->meta, 'family'))->toBe('Ours')
        ->and(data_get(demoRunWidget('latest-pages')->meta, 'limit'))->toBe(9)
        ->and(demoRunLayout('kitchen-sink-demo')->name)->toBe('Our sink')
        ->and(demoRunWords($child)->title)->toBe('Our child')
        ->and(WidgetAsset::query()->whereMorphedTo('pageable', $page)->where('order', 777)->exists())->toBeTrue()
        ->and($output)->toContain('Left 1 layout as it is')
        ->toContain('Our sink')
        ->toContain('Left 2 sections as they are')
        ->toContain('Left 2 pages as they are');
});

it('does not put back the items somebody took off the kitchen sink page', function (): void {
    $page = InstallKitchenSinkDemoPageAction::run(demoRunSite());
    WidgetAsset::query()->whereMorphedTo('pageable', $page)->delete();

    expect(Artisan::call('capell:demo-kit-kitchen-sink'))->toBe(0)
        ->and(WidgetAsset::query()->whereMorphedTo('pageable', $page)->exists())->toBeFalse()
        ->and(Artisan::output())->toContain('Left 1 page as it is');
});

it('writes again what nobody changed, and has nothing to say then', function (): void {
    $site = demoRunSite();
    $run = static function () use ($site): void {
        demoRunHomepage($site->refresh());
        demoRunPage($site);
        demoRunPage($site, 'Contact');
        InstallKitchenSinkDemoPageAction::run($site);
    };
    $run();
    $page = Page::query()->where('name', 'Services')->sole();
    $sample = WidgetAsset::query()->whereMorphedTo('pageable', $page)->sole()->meta;
    // As an older version of the demo wrote them.
    $home = demoRunLayout(LayoutEnum::Home->value);
    $areas = array_keys($home->containers ?? []);
    InstalledRecord::record($home->forceFill(['containers' => ['hero' => ['widgets' => []]]]));
    InstalledRecord::record(demoRunWidget('page-bottom-banner')->forceFill(['name' => 'Older banner']));
    demoRunWords($page)->update(['title' => 'Older title']);
    InstalledRecord::record($page);
    $counts = static fn (): array => [Page::query()->count(), Widget::query()->count(), Layout::query()->count(), WidgetAsset::query()->count()];
    $before = $counts();

    $lines = KeptRecords::during($run)->lines();

    expect($lines)->toBe([])
        ->and($counts())->toBe($before)
        ->and(array_keys(demoRunLayout(LayoutEnum::Home->value)->containers ?? []))->toBe(array_slice($areas, 0, 3))
        ->and(demoRunWidget('page-bottom-banner')->name)->toBe('Page bottom banner')
        ->and(demoRunWords($page)->title)->toBe('Services')
        ->and(WidgetAsset::query()->whereMorphedTo('pageable', $page)->sole()->meta)->toBe($sample);
});

it('keeps the new name of every layout, section and page that the demo made', function (): void {
    $site = demoRunSite();
    $run = static function () use ($site): void {
        demoRunHomepage($site->refresh());
        demoRunPage($site);
        demoRunPage($site, 'Pricing');
        demoRunPage($site, 'Contact');
        demoRunPage($site, 'FAQ');
        InstallKitchenSinkDemoPageAction::run($site);
    };
    $run();
    $made = collect([...Layout::query()->get(), ...Widget::query()->get(), ...Page::query()->get()])
        ->filter(static fn (Layout|Page|Widget $record): bool => DemoFingerprint::isMarked($record));
    expect($made->count())->toBeGreaterThan(30);
    $made->each(static fn (Layout|Page|Widget $record): bool => $record->update(['name' => 'Ours ' . $record->id]));

    $run();

    expect($made->map(static fn (Layout|Page|Widget $record): string => (string) $record->refresh()->name)->reject(static fn (string $name): bool => str_starts_with($name, 'Ours '))->values()->all())->toBe([])
        ->and(Page::query()->whereIn('name', ['Services', 'Pricing', 'Contact', 'FAQ'])->exists())->toBeFalse();
});

it('leaves a page of somebody\'s own with the name of a demo page alone', function (): void {
    $site = demoRunSite();
    $ours = Page::factory()->site($site)->withTranslations($site->languages, ['title' => 'Call us'])->create(['name' => 'Contact']);

    $lines = KeptRecords::during(static function () use ($site, $ours): void {
        demoRunPage($site, 'Contact');
        (new DemoCreator)->refreshDemoPage($ours, $site->languages);
    })->lines();

    expect(demoRunWords($ours)->title)->toBe('Call us')
        ->and(Page::query()->where('name', 'Contact')->count())->toBe(1)
        ->and(WidgetAsset::query()->whereMorphedTo('pageable', $ours)->exists())->toBeFalse()
        ->and($lines)->toHaveCount(1)
        ->and($lines[0])->toStartWith('Left 1 page as it is')->toContain('Contact');
});

it('keeps the sections of two sites with the same demo page apart', function (): void {
    $first = demoRunSite();
    $second = Site::factory()->language($first->language)->withTranslations($first->language)->create();
    $page = demoRunPage($first);
    $other = demoRunPage($second->refresh());
    $section = static fn (Page $of): mixed => WidgetAsset::query()->whereMorphedTo('pageable', $of)->sole()->asset_id;

    expect($section($page))->not->toBe($section($other));

    $lines = KeptRecords::during(static fn () => demoRunPage($first))->lines();

    expect($lines)->toBe([])
        ->and(data_get(WidgetAsset::query()->whereMorphedTo('pageable', $page)->sole(), 'asset.site_id'))->toBe($first->id);
});

it('does not rearrange the home layout of a site that exists, and says so', function (string $by): void {
    $site = demoRunSite();
    $home = demoRunLayout(LayoutEnum::Home->value);
    $home->forceFill($by === 'arranged'
        ? ['containers' => ['main' => ['widgets' => [['widget_key' => 'page-content', 'occurrence' => 1], ['widget_key' => 'latest-pages', 'occurrence' => 1]]]]]
        : ['containers' => ['main' => ['widgets' => [['widget_key' => 'page-content', 'occurrence' => 1]]]], 'updated_by' => User::factory()->create()->id])->saveQuietly();
    $arranged = $home->refresh()->containers;

    $lines = KeptRecords::during(static fn () => demoRunHomepage($site))->lines();
    demoRunHomepage($site);

    expect($home->refresh()->containers)->toBe($arranged)
        ->and($lines)->toHaveCount(1)
        ->and($lines[0])->toStartWith('Left 1 layout as it is')->toContain((string) $home->name);
})->with(['arranged', 'saved by somebody']);

it('leaves the layout somebody chose for the home page before the first run', function (): void {
    $site = demoRunSite();
    $ours = Layout::factory()->create(['key' => 'our-own-home']);
    $site->getHomePage()?->update(['layout_id' => $ours->id]);

    demoRunHomepage($site->refresh());

    expect($site->refresh()->getHomePage()?->layout_id)->toBe($ours->id);
});

it('does not make a demo page again that somebody moved or put in the bin', function (string $what): void {
    $site = demoRunSite();
    $page = demoRunPage($site);
    $what === 'moved' ? $page->update(['parent_id' => demoRunPage($site, 'Pricing')->id]) : $page->delete();
    $parentId = $page->parent_id;

    $lines = KeptRecords::during(static function () use ($site): void {
        demoRunPage($site);
        RefreshDemoStitchPagesAction::run($site->name, force: true);
    })->lines();

    $services = Page::query()->withTrashed()->where('name', 'Services')->sole();
    expect($services->is($page))->toBeTrue()
        ->and($services->trashed())->toBe($what !== 'moved')
        ->and($services->parent_id)->toBe($parentId)
        ->and($lines[0])->toContain('Services');
})->with(['moved', 'in the bin']);

it('leaves the place and the address of somebody\'s own page alone when the demo pages are refreshed', function (): void {
    $site = demoRunSite();
    $parent = Page::factory()->site($site)->withTranslations($site->languages)->create(['name' => 'Company']);
    $team = Page::factory()->site($site)->parent($parent)->withTranslations($site->languages)->create(['name' => 'Team']);
    $own = Page::factory()->site($site)->withTranslations($site->languages)->create(['name' => 'Plans']);
    $address = PageUrl::query()->whereMorphedTo('pageable', $own)->firstOrFail();
    $pricing = demoRunPage($site, 'Pricing');
    // Somebody's page has the address of a demo page.
    PageUrl::withoutEvents(static fn (): bool => $address->update(['url' => PageUrl::query()->whereMorphedTo('pageable', $pricing)->firstOrFail()->url]));

    expect(Artisan::call('capell:demo-kit-refresh-stitch-pages', ['--site' => $site->name, '--force' => true]))->toBe(0);

    expect($address->refresh()->getAttribute('status'))->toBeTrue()
        ->and($team->refresh()->parent_id)->toBe($parent->id)
        ->and(PageUrl::query()->whereMorphedTo('pageable', $pricing)->firstOrFail()->getAttribute('status'))->toBeFalse()
        ->and(Artisan::output())->toContain('Team');
});

it('writes a section whole again after a run that stopped halfway', function (): void {
    $site = demoRunSite();
    Translation::creating(function (Translation $words): void {
        throw_if($words->title === 'Kitchen Sink Deep Hero', RuntimeException::class, 'Stopped.');
    });
    expect(fn (): Page => InstallKitchenSinkDemoPageAction::run($site))->toThrow(RuntimeException::class, 'Stopped.');
    Translation::flushEventListeners();
    Translation::clearBootedModels();

    $lines = KeptRecords::during(static fn (): Page => InstallKitchenSinkDemoPageAction::run($site))->lines();

    expect(demoRunWidget('kitchen-sink-hero-deep')->translations()->count())->toBe(1)
        ->and($lines)->toBe([]);
});

it('hears in one run what another run inside it kept', function (): void {
    $page = Page::factory()->create(['name' => 'Ours']);

    $lines = KeptRecords::during(static fn (): KeptRecords => KeptRecords::during(static fn () => KeptRecords::note($page)))->lines();

    expect($lines)->toHaveCount(1)->and($lines[0])->toContain('Ours');
});
