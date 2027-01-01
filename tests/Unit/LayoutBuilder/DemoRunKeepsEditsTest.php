<?php

declare(strict_types=1);

use Capell\Core\Actions\CreateSiteAction;
use Capell\Core\Contracts\Pageable;
use Capell\Core\Enums\LayoutEnum;
use Capell\Core\Enums\MediaCollectionEnum;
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
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Storage;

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
    return $record->translations()->oldest('id')->firstOrFail();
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
        demoRunPage($site, 'Projects');
        InstallKitchenSinkDemoPageAction::run($site);
    };
    $run();
    $made = collect([...Layout::query()->get(), ...Widget::query()->get(), ...Page::query()->get()])
        ->filter(static fn (Layout|Page|Widget $record): bool => DemoFingerprint::isMarked($record));
    expect($made->count())->toBeGreaterThan(30);
    $made->each(static fn (Layout|Page|Widget $record): bool => $record->update(['name' => 'Ours ' . $record->id]));

    $run();

    expect($made->map(static fn (Layout|Page|Widget $record): string => (string) $record->refresh()->name)->reject(static fn (string $name): bool => str_starts_with($name, 'Ours '))->values()->all())->toBe([])
        ->and(Page::query()->whereIn('name', ['Services', 'Pricing', 'Contact', 'Projects'])->exists())->toBeFalse();
});

it("leaves a page of somebody's own with the name of a demo page alone", function (): void {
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

    $lines = KeptRecords::during(static fn (): Page => demoRunPage($first))->lines();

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

it('puts the team page of an earlier demo under About Us, and leaves it where it is once somebody changed it', function (bool $isChanged): void {
    // Catches: a second Team page beside the first after the demo command runs on a site that has one.
    $site = demoRunSite();
    $team = demoRunPage($site, 'Team');
    $about = demoRunPage($site, 'About Us');
    if ($isChanged) {
        demoRunWords($team)->update(['title' => 'Our people']);
    }

    (new DemoCreator)->createPage(['name' => ['en' => 'Team']], $site, $site->languages, $about, createMedia: false);

    expect(Page::query()->where('name', 'Team')->sole())
        ->id->toBe($team->id)
        ->parent_id->toBe($isChanged ? null : $about->id);
})->with(['changed' => true, 'as the demo made it' => false]);

it('leaves the team page of an earlier demo where somebody works with it', function (string $what): void {
    // Catches: the address of somebody's own page changing because the page above it moves, a page with their own team
    // on it moving, and a command that stops for good at an address that somebody uses.
    $site = demoRunSite();
    $team = demoRunPage($site, 'Team');
    $about = demoRunPage($site, 'About Us');
    $ours = in_array($what, ['their words in its section', 'its section taken off'], true)
        ? $about
        : Page::factory()->site($site)->parent($what === 'their page below it' ? $team : $about)->withTranslations($site->languages)->create(['name' => 'Our history']);

    if ($what === 'their page has the new address') {
        demoRunWords($ours)->update(['meta' => ['slug' => 'team']]);
    }

    if ($what === 'their words in its section') {
        $section = WidgetAsset::query()->whereMorphedTo('pageable', $team)->sole();
        $section->update(['meta' => [...(array) $section->meta, 'title' => 'Our own people']]);
    }

    $address = static fn (): mixed => PageUrl::query()->whereMorphedTo('pageable', $ours)->whereNull('type')->sole()->url;
    if ($what === 'its section taken off') {
        WidgetAsset::query()->whereMorphedTo('pageable', $team)->sole()->delete();
    }

    $before = $address();

    $lines = KeptRecords::during(static function () use ($site, $about): void {
        (new DemoCreator)->createPage(['name' => ['en' => 'Team']], $site, $site->languages, $about, createMedia: false);
        RefreshDemoStitchPagesAction::run($site->name, force: true);
    })->lines();

    expect(Page::query()->where('name', 'Team')->sole())
        ->id->toBe($team->id)
        ->parent_id->toBeNull()
        ->and($address())->toBe($before)
        ->and(implode(' ', $lines))->toContain('Team');
})->with(['their page below it', 'their page has the new address', 'their words in its section', 'its section taken off']);

it('does not make a second team page beside one that somebody has at the top of the site', function (): void {
    // Catches: two Team pages on a site whose demo is older than the marks, or that has a Team page of its own.
    $site = demoRunSite();
    $ours = Page::factory()->site($site)->withTranslations($site->languages)->create(['name' => 'Team']);
    $about = demoRunPage($site, 'About Us');

    (new DemoCreator)->createPage(['name' => ['en' => 'Team']], $site, $site->languages, $about, createMedia: false);

    expect(Page::query()->where('name', 'Team')->sole())
        ->id->toBe($ours->id)
        ->parent_id->toBeNull();
});

it("takes somebody's page that has the address of a new demo page for that page, and changes nothing in it", function (): void {
    // Catches: a demo command that stops at "Page URL already exists" on every run.
    $site = demoRunSite();
    $services = demoRunPage($site);
    $ours = Page::factory()->site($site)->parent($services)->withTranslations($site->languages)->create(['name' => 'Rooms to hire']);
    demoRunWords($ours)->update(['title' => 'Our rooms', 'meta' => ['slug' => 'meeting-rooms']]);

    $page = null;
    $lines = KeptRecords::during(static function () use ($site, $services, &$page): void {
        $page = (new DemoCreator)->createPage(['name' => ['en' => 'Meeting Rooms']], $site, $site->languages, $services, createMedia: false);
    })->lines();
    assert($page instanceof Page);

    expect($page->id)->toBe($ours->id)
        ->and(implode(' ', $lines))->toContain('Meeting Rooms')->toContain('/services/meeting-rooms')
        ->and($ours->refresh()->name)->toBe('Rooms to hire')
        ->and(demoRunWords($ours)->title)->toBe('Our rooms')
        ->and(WidgetAsset::query()->whereMorphedTo('pageable', $ours)->exists())->toBeFalse();
});

it('goes on with the other pages when an address belongs to something that is no page, and says which page it left out', function (): void {
    // Catches: a run that stops half way at an address in use, so that every page after it is missing.
    $site = demoRunSite();
    PageUrl::withoutEvents(static fn (): PageUrl => PageUrl::query()->create([
        'site_id' => $site->id,
        'language_id' => $site->language_id,
        'pageable_type' => 'record_of_another_extension',
        'pageable_id' => 1,
        'url' => '/services',
        'status' => true,
    ]));

    expect(Artisan::call('capell:demo-kit-refresh-stitch-pages', ['--site' => $site->name, '--force' => true]))->toBe(0);

    expect(Artisan::output())->toContain('Services (/services)')
        ->and(Page::query()->whereIn('name', ['Services', 'Desks'])->exists())->toBeFalse()
        ->and(Page::query()->whereIn('name', ['Contact', 'Pricing', 'Team', 'Projects'])->count())->toBe(4);
});

it('runs again to the end when the address of a page of the demo has gone to something else, and names that page', function (): void {
    // Catches: every later run stopping at the first page whose address somebody has given away.
    $site = demoRunSite();
    demoRunPage($site);
    InstallKitchenSinkDemoPageAction::run($site);

    $taken = PageUrl::query()->whereIn('url', ['/services', '/kitchen-sink-showcase'])->where('site_id', $site->id)->get();
    expect($taken)->toHaveCount(2);
    PageUrl::withoutEvents(static fn () => $taken->each->update(['pageable_type' => 'record_of_another_extension', 'pageable_id' => 1]));

    $lines = KeptRecords::during(static function () use ($site): void {
        demoRunPage($site);
        RefreshDemoStitchPagesAction::run($site->name, force: true);
        InstallKitchenSinkDemoPageAction::run($site);
    })->lines();

    expect(implode(' ', $lines))->toContain('(/services)')
        ->and(implode(' ', $lines))->toContain('(/kitchen-sink-showcase)')
        ->and(Page::query()->where('name', 'Services')->count())->toBe(1)
        ->and(Page::query()->where('name', 'Contact')->exists())->toBeTrue()
        ->and(PageUrl::query()->whereKey($taken->modelKeys())->pluck('pageable_type')->unique()->all())->toBe(['record_of_another_extension']);
});

it('leaves a page of the demo as it is once somebody put something of theirs on it or below it', function (string $what): void {
    // Catches: a second run that writes new words over a page somebody builds on, or puts back a picture they took off.
    Storage::fake('public');
    config()->set('media-library.disk_name', 'public');
    config()->set('media-library.conversions_disk', 'public');

    $site = demoRunSite();
    $write = static fn (): Pageable => (new DemoCreator)->createPage(['name' => ['en' => 'Desks']], $site, $site->languages);
    $page = $write();
    assert($page instanceof Page);
    // As an older demo wrote it, so that a new run has something to renew.
    demoRunWords($page)->update(['title' => 'Older title']);
    $layout = InstalledRecord::layout('older-demo-desks', ['name' => 'Desks', 'containers' => ['main' => ['widgets' => []]], 'status' => true]);
    InstalledRecord::record($page->forceFill(['layout_id' => $layout->id]));

    match ($what) {
        'a page below it' => Page::factory()->site($site)->parent($page)->withTranslations($site->languages)->create(['name' => 'Our window desks']),
        'a page below it in the bin' => Page::factory()->site($site)->parent($page)->withTranslations($site->languages)->create(['name' => 'Our window desks'])->delete(),
        'a layout they arranged' => $layout->update(['containers' => ['main' => ['widgets' => []], 'aside' => ['widgets' => []]]]),
        'no picture' => $page->getMedia(MediaCollectionEnum::Image->value)->sole()->delete(),
        'their picture' => $page->addMedia(UploadedFile::fake()->image('our-desks.jpg'))->toMediaCollection(MediaCollectionEnum::Image->value),
        default => null,
    };
    $pictures = static fn (): array => Page::query()->findOrFail($page->id)->getMedia(MediaCollectionEnum::Image->value)->pluck('file_name')->all();
    $before = $pictures();

    $lines = KeptRecords::during(static function () use ($write, $page, $site): void {
        $write();
        (new DemoCreator)->refreshDemoPage($page->fresh() ?? $page, $site->languages, refreshUrls: false);
    })->lines();

    expect(demoRunWords($page)->title)->toBe($what === 'nothing' ? 'Desks' : 'Older title')
        ->and($pictures())->toBe($before)
        ->and(str_contains(implode(' ', $lines), 'Desks'))->toBe($what !== 'nothing');
})->with(['a page below it', 'a page below it in the bin', 'a layout they arranged', 'no picture', 'their picture', 'nothing']);

it('leaves the kitchen sink page of an older demo where somebody put it', function (bool $inTheBin): void {
    // Catches: every run moving the page back to the top, with a new address for it and for somebody's page below it.
    $site = demoRunSite();
    $ours = Page::factory()->site($site)->withTranslations($site->languages)->create(['name' => 'Examples']);
    $page = InstallKitchenSinkDemoPageAction::run($site);
    // As a demo from before the records left it.
    $page->forceFill(['admin' => null, 'parent_id' => $ours->id])->save();
    $below = Page::factory()->site($site)->parent($page)->withTranslations($site->languages)->create(['name' => 'Our notes']);
    $address = static fn (Page $of): mixed => PageUrl::query()->whereMorphedTo('pageable', $of)->whereNull('type')->sole()->url;
    $before = [$address($page), $address($below)];

    if ($inTheBin) {
        $page->delete();
        $before = null;
    }

    $lines = KeptRecords::during(static fn (): Page => InstallKitchenSinkDemoPageAction::run($site))->lines();

    expect(Page::query()->withTrashed()->where('name', $page->name)->sole())
        ->id->toBe($page->id)
        ->parent_id->toBe($ours->id)
        ->trashed()->toBe($inTheBin)
        ->and($before === null ? null : [$address($page), $address($below)])->toBe($before)
        ->and(implode(' ', $lines))->toContain($page->name);
})->with(['on the site' => false, 'in the bin' => true]);

it('goes on when somebody has a page at the address of a showcase page, and says which page it left out', function (): void {
    // Catches: a demo command that stops at "/plan-your-visit" on every run, with no menu and no page after it.
    $site = demoRunSite();
    Layout::query()->firstWhere('key', LayoutEnum::Default) ?? Layout::factory()->create(['key' => LayoutEnum::Default]);
    $ours = Page::factory()->site($site)->withTranslations($site->languages)->create(['name' => 'Come and see us']);
    demoRunWords($ours)->update(['title' => 'Come and see us', 'meta' => ['slug' => 'plan-your-visit']]);

    $lines = KeptRecords::during(static fn () => demoRunHomepage($site->refresh()))->lines();

    expect(implode(' ', $lines))->toContain('Plan your visit (/plan-your-visit)')
        ->and(demoRunWords($ours)->title)->toBe('Come and see us')
        ->and($ours->children()->exists())->toBeFalse()
        ->and(Page::query()->where('name', 'Plan your visit')->exists())->toBeFalse()
        ->and(Page::query()->where('name', 'Knots at the high-tide roost')->count())->toBe(1);
});

it('writes nothing on a page of theirs with the name of a showcase page, and does not put back a picture they took off', function (): void {
    // Catches: somebody's own words lost under the sample's, because their page has the same name.
    Storage::fake('public');
    config()->set('media-library.disk_name', 'public');
    config()->set('media-library.conversions_disk', 'public');

    $site = demoRunSite();
    $layout = Layout::query()->firstWhere('key', LayoutEnum::Default) ?? Layout::factory()->create(['key' => LayoutEnum::Default]);
    $ours = (new PageCreator)->createPage(['name' => 'Plan your visit', 'layout_id' => $layout->id, 'translations' => ['en' => ['title' => 'How to find us', 'content' => '<p>Ring the bell.</p>', 'slug' => 'find-us']]], $site, $site->languages);
    assert($ours instanceof Page);

    $lines = KeptRecords::during(static fn () => demoRunHomepage($site->refresh()))->lines();

    expect(demoRunWords($ours)->only(['title', 'content']))->toBe(['title' => 'How to find us', 'content' => '<p>Ring the bell.</p>'])
        ->and($ours->children()->exists())->toBeFalse()
        ->and(implode(' ', $lines))->toContain('Plan your visit');

    $pictures = static fn (): Collection => Page::query()->where('name', 'Knots at the high-tide roost')->sole()->getMedia(MediaCollectionEnum::Image->value);
    $pictures()->sole()->delete();
    demoRunHomepage($site->refresh());

    expect($pictures())->toBeEmpty();
});

it('runs the whole demo command when somebody has a page at the address of the error page', function (): void {
    // Catches: a command that stops at "/not-found" before it has made one page of the demo.
    $site = demoRunSite();
    $ours = Page::factory()->site($site)->withTranslations($site->languages)->create(['name' => 'Lost property']);
    demoRunWords($ours)->update(['title' => 'Lost property', 'meta' => ['slug' => 'not-found']]);
    $user = User::factory()->create();

    $exit = Artisan::call('capell:admin-demo', ['--url' => 'https://example.test', '--user' => $user->email, '--languages' => 'en', '--sites' => $site->name, '--adopt-existing-site' => true]);

    expect($exit)->toBe(0)
        ->and(Artisan::output())->toContain('(/not-found)')
        ->and(demoRunWords($ours)->title)->toBe('Lost property')
        ->and(Page::query()->where('name', 'Contact')->exists())->toBeTrue();
});

it('keeps a site whole that the demo took over when the command runs with a reset, and says so', function (): void {
    // Catches: --reset putting somebody's own site and all its pages in the bin.
    $site = demoRunSite();
    $ours = Page::factory()->site($site)->withTranslations($site->languages)->create(['name' => 'Our history']);
    $user = User::factory()->create();
    $run = static fn (array $options): int => Artisan::call('capell:admin-demo', ['--url' => 'https://example.test', '--user' => $user->email, '--languages' => 'en', '--sites' => $site->name, ...$options]);
    $run(['--adopt-existing-site' => true]);

    expect($run(['--reset' => true]))->toBe(0)
        ->and(Artisan::output())->toContain((string) __('capell-demo-kit::actions.reset_left_adopted', ['name' => $site->name]))
        ->and(Site::query()->pluck('id')->all())->toBe([$site->id])
        ->and($ours->refresh()->trashed())->toBeFalse();
});

it('does not make a showcase page again that somebody put in the bin', function (): void {
    $site = demoRunSite();
    Layout::query()->firstWhere('key', LayoutEnum::Default) ?? Layout::factory()->create(['key' => LayoutEnum::Default]);
    demoRunHomepage($site);
    $names = ['The estuary at first light', 'Plan your visit', 'Knots at the high-tide roost'];
    $made = Page::query()->whereIn('name', $names)->get();
    expect($made)->toHaveCount(3);
    $made->each(static fn (Page $page): ?bool => $page->delete());

    demoRunHomepage($site->refresh());

    expect(Page::query()->whereIn('name', [...$names, 'Getting here', 'Tide times'])->exists())->toBeFalse();
});

it("leaves the place and the address of somebody's own page alone when the demo pages are refreshed", function (): void {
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
