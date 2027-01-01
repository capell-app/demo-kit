<?php

declare(strict_types=1);

use Capell\Core\Facades\CapellCore;
use Capell\Core\Models\Blueprint;
use Capell\Core\Models\Language;
use Capell\Core\Models\Layout;
use Capell\Core\Models\Page;
use Capell\Core\Models\Site;
use Capell\Core\Support\Creator\BlueprintCreator;
use Capell\DemoKit\Actions\MarkDemoSiteProvenanceAction;
use Capell\DemoKit\Support\Creator\DemoCreator;
use Capell\DemoKit\Support\WorkspaceDemoPages;
use Capell\LayoutBuilder\Actions\InstallPackageAction as LayoutBuilderInstallPackageAction;
use Capell\LayoutBuilder\Enums\LayoutTypeEnum;
use Capell\LayoutBuilder\Enums\WidgetTypeEnum;
use Capell\LayoutBuilder\Models\Widget;
use Capell\LayoutBuilder\Support\CapellLayoutBuilderManager;
use Capell\LayoutBuilder\Support\Creator\InstalledRecord;
use Capell\LayoutBuilder\Support\Creator\TypeCreator;
use Capell\Navigation\Providers\NavigationServiceProvider;
use Illuminate\Database\Eloquent\Collection;

beforeEach(function (): void {
    foreach (CapellLayoutBuilderManager::getMigrations() as $migration) {
        $instance = include dirname(__DIR__, 4) . '/layout-builder/database/migrations/' . $migration . '.php';

        $instance->up();
    }

    LayoutBuilderInstallPackageAction::run();
    resolve(BlueprintCreator::class)->createPageTypes();
    resolve(TypeCreator::class)->createWidgetTypes();
});

/**
 * @return array<string, mixed>
 */
function baseDemoCreatorPageContentMeta(): array
{
    $widget = Widget::query()->where('key', 'demo-page-content')->first();
    $meta = $widget?->meta;

    return is_array($meta) ? $meta : [];
}

it('gives every page of the firm a layout of its own, and an unknown page none', function (): void {
    $creator = new class extends DemoCreator
    {
        public function layoutFor(string $name): ?Layout
        {
            return $this->layoutForDemoPage($name);
        }
    };

    $about = $creator->layoutFor('About Us');
    $contact = $creator->layoutFor('Contact');
    $names = collect(WorkspaceDemoPages::PAGES)->flatMap(static fn (array $children, string $name): array => [$name, ...$children]);

    expect($about?->widgets)->toBe(['demo-page-hero', 'breadcrumbs', 'demo-page-content'])
        ->and($contact?->key)->toBe('contact-standalone')
        ->and($contact?->widgets)->toBe(['breadcrumbs', 'demo-page-content'])
        ->and($creator->layoutFor('Unknown Page'))->toBeNull()
        // Catches: two pages on one layout. The page creator finds a page by its layout, so the second would write over the first.
        ->and($names->map(static fn (string $name): ?string => $creator->layoutFor($name)?->key)->filter()->unique()->count())->toBe($names->count())
        ->and(baseDemoCreatorPageContentMeta()['page_content'] ?? null)->toBe(['content']);
});

it('creates missing default widget types while building demo page layouts', function (): void {
    $defaultWidgetTypeIds = Blueprint::query()
        ->where('type', LayoutTypeEnum::Widget->value)
        ->where('key', WidgetTypeEnum::Default->value)
        ->pluck('id');

    Widget::query()
        ->whereIn('blueprint_id', $defaultWidgetTypeIds)
        ->forceDelete();

    Blueprint::query()
        ->whereKey($defaultWidgetTypeIds)
        ->forceDelete();

    $creator = new class extends DemoCreator
    {
        public function layoutFor(string $name): ?Layout
        {
            return $this->layoutForDemoPage($name);
        }
    };

    $layout = $creator->layoutFor('Contact');

    expect($layout?->widgets)->toBe(['breadcrumbs', 'demo-page-content'])
        ->and(Blueprint::query()
            ->where('type', LayoutTypeEnum::Widget->value)
            ->where('key', WidgetTypeEnum::Default->value)
            ->exists())->toBeTrue()
        ->and(Widget::query()->where('key', 'page-bottom-banner')->exists())->toBeTrue();
});

it('normalizes demo page metadata content summaries and hero snippets', function (): void {
    $creator = new class extends DemoCreator
    {
        /**
         * @return array<string, mixed>
         */
        public function metaFor(string $name): array
        {
            return $this->demoPageMeta($name);
        }

        public function contentFor(string $name, string $languageCode): ?string
        {
            return $this->demoPageContent($name, $languageCode);
        }

        public function heroFor(string $name, string $content): ?string
        {
            return $this->demoPageHeroContent($name, $content);
        }

        public function summaryFor(string $name): ?string
        {
            return $this->demoPageSummary($name);
        }

        public function canonicalName(string $name): string
        {
            return $this->canonicalDemoPageName($name);
        }
    };

    expect($creator->metaFor('Pricing'))->toMatchArray(['show_hero' => true, 'hero_style' => 'compact'])
        ->and($creator->metaFor('Contact'))->toMatchArray(['show_hero' => false])
        ->and($creator->contentFor('Services', 'en'))->toBeString()->not->toBeEmpty()
        ->and($creator->contentFor('Services', 'fr'))->toBeNull()
        ->and($creator->heroFor('Pricing', '<p>Choose a plan. Start building.</p>'))->toBe('<p>Choose a plan.</p>')
        ->and($creator->heroFor('Services', '<p>First sentence. Second sentence.</p>'))->toBe('<p>First sentence.</p>')
        ->and($creator->summaryFor('Services'))->toBe(WorkspaceDemoPages::opening('Services'))
        ->and($creator->summaryFor('A page of their own'))->toBeNull();
});

it('falls back to page names for navigation labels when navigation is not installed', function (): void {
    CapellCore::partialMock()->shouldReceive('isPackageAvailable')->andReturnUsing(
        static fn (string $name): bool => $name !== NavigationServiceProvider::$packageName,
    );

    $creator = new class extends DemoCreator
    {
        /**
         * @param  Collection<int, Page>  $pages
         * @return array<string, mixed>
         */
        public function itemsFor(Collection $pages, Language $language): array
        {
            return $this->navigationPageItems($pages, $language);
        }
    };

    $language = Language::factory()->english()->create();
    $site = Site::factory()->default()->language($language)->withTranslations($language)->create();
    $page = Page::factory()->site($site)->withTranslations($language, ['title' => 'Translated Label'])->create(['name' => 'Fallback Label']);
    $child = Page::factory()->site($site)->parent($page)->withTranslations($language, ['title' => 'Child Label'])->create(['name' => 'Child']);

    $siteTree = Page::query()->whereKey($page->getKey())->get();
    $siteTreePage = $siteTree->first();
    throw_unless($siteTreePage instanceof Page);

    $siteTreePage->setRelation('translation', null);
    $siteTreePage->setRelation('children', new Collection([$child]));

    $items = $creator->itemsFor($siteTree, $language);
    $item = array_values($items)[0];

    expect($item['label'])->toBe('Fallback Label')
        ->and($item['children'])->toHaveCount(1);
});

it('refreshes demo pages and links related sites through the creator workflow', function (): void {
    $creator = new DemoCreator;

    $english = Language::factory()->english()->create();
    $french = Language::factory()->french()->create();
    $site = Site::factory()
        ->default()
        ->language($english)
        ->withTranslations([$english, $french])
        ->create(['name' => 'coverage primary']);
    $relatedSite = Site::factory()
        ->language($english)
        ->withTranslations($english)
        ->create(['name' => 'coverage related']);
    MarkDemoSiteProvenanceAction::run($site, madeByTheDemo: true);
    MarkDemoSiteProvenanceAction::run($relatedSite, madeByTheDemo: true);
    $ownSite = Site::factory()
        ->language($english)
        ->withTranslations($english)
        ->create(['name' => 'the owner has this one']);
    $adoptedSite = MarkDemoSiteProvenanceAction::run(
        Site::factory()->language($english)->withTranslations($english)->create(['name' => 'the owner lent this one']),
        madeByTheDemo: false,
    );
    $page = Page::factory()
        ->site($site)
        ->withTranslations($english, ['title' => 'Old contact title'])
        ->create(['name' => 'Contact', 'visible_from' => null]);
    // The demo made this page and nobody has changed it since.
    InstalledRecord::record($page);

    $creator->setupSite($site, new Collection([$english, $french]));

    $refreshedPage = $creator->refreshDemoPage($page, new Collection([$english, $french]), refreshUrls: false);
    $creator->setupRelatedSites();

    expect($refreshedPage->name)->toBe('Contact')
        ->and($refreshedPage->layout?->key)->toBe('contact-standalone')
        ->and($refreshedPage->visible_from)->not->toBeNull()
        ->and($refreshedPage->translations()->whereIn('language_id', [$english->getKey(), $french->getKey()])->count())->toBe(2)
        ->and($refreshedPage->translations()->where('language_id', $english->getKey())->value('title'))->toBe('Contact')
        ->and($site->refresh()->related()->whereKey($relatedSite)->exists())->toBeTrue()
        ->and($relatedSite->refresh()->related()->whereKey($site)->exists())->toBeTrue()
        ->and($site->related()->whereKey([$ownSite->getKey(), $adoptedSite->getKey()])->exists())->toBeFalse()
        ->and($adoptedSite->refresh()->related()->exists())->toBeFalse()
        ->and($ownSite->refresh()->related()->whereKey($site)->exists())->toBeFalse();
});
