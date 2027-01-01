<?php

declare(strict_types=1);

namespace Capell\DemoKit\Support\Creator;

use BackedEnum;
use Capell\Core\Contracts\Pageable;
use Capell\Core\Enums\MediaCollectionEnum;
use Capell\Core\Facades\CapellCore;
use Capell\Core\Models\Blueprint;
use Capell\Core\Models\Language;
use Capell\Core\Models\Layout;
use Capell\Core\Models\Media;
use Capell\Core\Models\Page;
use Capell\Core\Models\Site;
use Capell\Core\Models\Translation;
use Capell\Core\Support\TableName;
use Capell\DemoKit\Actions\DummyContentGeneratorAction;
use Capell\DemoKit\Actions\IsSiteMadeByDemoAction;
use Capell\DemoKit\Bridges\Navigation\DemoNavigationBridge;
use Capell\DemoKit\Providers\DemoKitServiceProvider;
use Capell\DemoKit\Support\DemoMediaMetadata;
use Capell\DemoKit\Support\DemoPageCare;
use Capell\DemoKit\Support\HomepageDemoImages;
use Capell\DemoKit\Support\WorkspaceDemoPages;
use Capell\LayoutBuilder\Actions\CreateHeroWidgetAction;
use Capell\LayoutBuilder\Enums\LayoutTypeEnum;
use Capell\LayoutBuilder\Enums\WidgetComponentEnum;
use Capell\LayoutBuilder\Enums\WidgetTypeEnum;
use Capell\LayoutBuilder\Models\Widget;
use Capell\LayoutBuilder\Models\WidgetAsset;
use Capell\LayoutBuilder\Support\Creator\DemoFingerprint;
use Capell\LayoutBuilder\Support\Creator\InstalledRecord;
use Capell\LayoutBuilder\Support\Creator\KeptRecords;
use Capell\LayoutBuilder\Support\Creator\TypeCreator;
use Capell\LayoutBuilder\Support\Widgets\SampleWidget;
use Error;
use Exception;
use FilesystemIterator;
use Illuminate\Contracts\Database\Eloquent\Builder as BuilderContract;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use RuntimeException;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\MediaCollections\Exceptions\FileDoesNotExist;
use Spatie\MediaLibrary\MediaCollections\Exceptions\FileIsTooBig;
use Spatie\MediaLibrary\MediaCollections\Models\Media as SpatieMedia;
use SplFileInfo;
use ZipArchive;

abstract class BaseDemoCreator
{
    protected const string NavigationPackage = 'capell-app/navigation';

    protected const string FormBuilderPackage = 'capell-app/form-builder';

    /** @var class-string<Language> */
    public string $languageModel;

    /** @var class-string<Site> */
    public string $siteModel;

    /** @var class-string<Page> */
    public string $pageModel;

    /** @var class-string<Translation> */
    public string $translationModel;

    /** @var class-string<Layout> */
    public string $layoutModel;

    /** @var class-string<Blueprint> */
    public string $typeModel;

    /**
     * @var array<string, list<string>>
     */
    protected static array $demoImageFilenames = [];

    /** @var class-string<Model&HasMedia> */
    protected string $contentModel;

    /** @var class-string<Widget> */
    protected string $widgetModel;

    protected ?Widget $demoPageContentWidget = null;

    public static function getDemoResourcePath(?string $folder): string
    {
        return resolve(DemoResourceResolver::class)->resolve($folder);
    }

    /**
     * A random demo image that is not already in the media library and not reserved by a fixture,
     * so the seeded Demo stores each file once.
     */
    public function pickUnusedDemoImage(string $path, string $extension = 'jpg'): string
    {
        $this->getRandomDemoImage($path, $extension);

        return DemoMediaMetadata::pickUnused(self::$demoImageFilenames[$path . '|' . strtolower($extension)], $extension)
            ?? $this->getRandomDemoImage($path, $extension);
    }

    public function getRandomDemoImage(string $path, string $extension = 'jpg'): string
    {
        $ext = strtolower($extension);
        $cacheKey = $path . '|' . $ext;

        if (! array_key_exists($cacheKey, self::$demoImageFilenames)) {
            self::$demoImageFilenames[$cacheKey] = [];

            $iterator = new FilesystemIterator($path, FilesystemIterator::SKIP_DOTS);

            foreach ($iterator as $fileInfo) {
                if (! $fileInfo instanceof SplFileInfo) {
                    continue;
                }

                if (! $fileInfo->isFile()) {
                    continue;
                }

                $fileExtension = strtolower(pathinfo($fileInfo->getFilename(), PATHINFO_EXTENSION));
                if ($fileExtension !== $ext) {
                    continue;
                }

                self::$demoImageFilenames[$cacheKey][] = pathinfo($fileInfo->getFilename(), PATHINFO_FILENAME);
            }
        }

        $filenames = self::$demoImageFilenames[$cacheKey];
        throw_if($filenames === [], Exception::class, 'No demo files with extension .' . $extension . ' found in the specified path: ' . $path);

        return $filenames[random_int(0, count($filenames) - 1)];
    }

    /**
     * @throws FileIsTooBig
     * @throws FileDoesNotExist
     * @throws Exception
     */
    public function createMedia(Model $model, ?string $name = null, string $type = 'image', BackedEnum|string $collection = MediaCollectionEnum::Image): void
    {
        if (! $model instanceof HasMedia) {
            return;
        }

        if (! $model->exists || $this->hasExistingMedia($model, $collection)) {
            return;
        }

        if ((method_exists($model, 'trashed') && $model->trashed()) || ! $model->newQuery()->whereKey($model->getKey())->exists()) {
            return;
        }

        if ($type === 'video') {
            $ext = 'mp4';
            $demo_path = static::getDemoResourcePath('video');
            $filename = $name ?? 'SampleVideo_1280x720_1mb';
            $collection = MediaCollectionEnum::Video;
        } else {
            $ext = 'jpg';
            $demo_path = static::getDemoResourcePath('img');
            $filename = in_array($name, [null, '', '0'], true) ? null : Str::slug($name);
        }

        if ($filename !== null) {
            $filename = pathinfo($filename, PATHINFO_FILENAME);
        }

        $demo_file = sprintf('%s/%s.%s', $demo_path, $filename, $ext);

        if (in_array($filename, ['', '0', [], null], true) || ! File::exists($demo_file)) {
            $demo_path = static::getDemoResourcePath('img');
            $ext = 'jpg';
            $filename = $this->pickUnusedDemoImage($demo_path, $ext);
            $demo_file = sprintf('%s/%s.%s', $demo_path, $filename, $ext);
        }

        $customProps = $type === 'video' ? [] : $this->imageDimensions($demo_file);

        if (! File::exists($demo_file)) {
            return;
        }

        gc_collect_cycles();

        try {
            $media = $model->addMedia($demo_file)
                ->preservingOriginal()
                ->withCustomProperties($customProps)
                ->toMediaCollection($this->mediaCollectionName($collection));

            if ($media instanceof Media) {
                DemoMediaMetadata::apply($media);
            }

            gc_collect_cycles();
        } catch (ModelNotFoundException $exception) {
            if ($exception->getModel() === Media::class) {
                return;
            }

            throw $exception;
        } catch (Error $error) {
            if (str_contains($error->getMessage(), 'Call to a member function getMedia() on null')) {
                return;
            }

            throw $error;
        }
    }

    /**
     * Whether a run may write the page: nobody changed it, its sections or what stands around it.
     *
     * @param  array<string, mixed>  $data  What the demo wants to write.
     */
    public function mayWriteDemoPage(Page $page, array $data = []): bool
    {
        if (! DemoPageCare::mayWrite($page, $data)) {
            return false;
        }

        if ($this->hasOnlyDemoSections($page)) {
            return true;
        }

        KeptRecords::note($page);

        return false;
    }

    protected static function ensureStorageDemoResources(): string
    {
        return resolve(DemoResourceResolver::class)->ensureStorageDemoResources();
    }

    protected static function assertSafeDemoZipEntries(ZipArchive $zip): void
    {
        resolve(DemoResourceResolver::class)->assertSafeDemoZipEntries($zip);
    }

    /** Whether the page has the sections that the demo gave it, unchanged, and no other. */
    protected function hasOnlyDemoSections(Page $page): bool
    {
        $placements = WidgetAsset::query()
            ->where('pageable_id', $page->getKey())
            ->where('pageable_type', $page->getMorphClass())
            ->get();

        if ($placements->isEmpty()) {
            // A record of a section that is no longer there says that somebody took it off the page.
            return collect(array_keys((array) $page->admin))
                ->doesntContain(fn (int|string $mark): bool => str_starts_with((string) $mark, $this->pageSectionMark('')));
        }

        return $placements->every(fn (WidgetAsset $placement): bool => ($placement->meta['demo_kit_seed'] ?? false) === true
            && (! CapellCore::hasAsset('Section') || $this->isUntouchedPageSection($page, $placement)));
    }

    /** Gives a page the photograph that belongs to its words, unless it has a picture. */
    protected function createPhotograph(Page $page, string $picture): void
    {
        $file = HomepageDemoImages::path($picture);

        if ($file === null || ! File::exists($file) || $this->hasExistingMedia($page, MediaCollectionEnum::Image)) {
            return;
        }

        // The section names the photograph itself, so a second site shows it without a second copy in the library.
        if (Media::query()->where('file_name', basename($file))->exists()) {
            return;
        }

        $media = $page->addMedia($file)
            ->preservingOriginal()
            ->withCustomProperties($this->imageDimensions($file))
            ->toMediaCollection(MediaCollectionEnum::Image->value);

        DemoMediaMetadata::apply($media);
    }

    protected function requireBlueprint(?Blueprint $blueprint, string $description): Blueprint
    {
        if (! $blueprint instanceof Blueprint) {
            throw new RuntimeException(sprintf('Unable to resolve [%s] blueprint.', $description));
        }

        return $blueprint;
    }

    protected function requireDefaultSite(): Site
    {
        $site = Site::getDefault();

        throw_unless($site instanceof Site, RuntimeException::class, 'Unable to resolve the default site.');

        return $site;
    }

    /**
     * @param  Collection<int, Site>  $sites
     */
    protected function attachRelatedSites(Site $defaultSite, Collection $sites): void
    {
        $defaultSite->related()
            ->attach($sites->where('id', '!=', $defaultSite->id))
            ->save();
    }

    /**
     * @return Collection<int, Site>
     */
    protected function findRelatedSites(Site $site): Collection
    {
        $language_ids = $site->translations->pluck('language_id');

        return $this->siteModel::query()
            ->with(['language'])
            ->withWhereHas(
                'translation',
                fn (BuilderContract $query): BuilderContract => $query->whereIn(TableName::resolve('translations') . '.language_id', $language_ids),
            )
            ->whereNot(TableName::resolve('sites') . '.id', $site->id)
            ->get()
            ->filter(static fn (Site $relatedSite): bool => IsSiteMadeByDemoAction::run($relatedSite));
    }

    /**
     * @param  Collection<int, Page>  $siteTree
     * @return array<array-key, mixed>
     */
    protected function navigationPageItems(Collection $siteTree, Language $language): array
    {
        $items = [];

        foreach ($siteTree as $page) {
            if (! $page instanceof Page) {
                continue;
            }

            $items[(string) Str::uuid()] = [
                'label' => $this->getPageNavigationLabel($page, $language),
                'type' => 'page',
                'data' => [
                    'pageable_id' => $page->id,
                    'pageable_type' => $page->getMorphClass(),
                ],
                'children' => $page->relationLoaded('children') ? $this->navigationPageItems($page->children, $language) : [],
            ];
        }

        return $items;
    }

    protected function getPageNavigationLabel(Page $page, Language $language): string
    {
        return DemoNavigationBridge::pageNavigationLabel($page, $language) ?? $page->translation->title ?? $page->name;
    }

    protected function hasExistingMedia(Model&HasMedia $model, BackedEnum|string $collection): bool
    {
        return $model->getMedia($this->mediaCollectionName($collection))->isNotEmpty();
    }

    protected function mediaCollectionName(BackedEnum|string $collection): string
    {
        if ($collection instanceof BackedEnum) {
            return (string) $collection->value;
        }

        return $collection;
    }

    /** @return MorphMany<Translation, Model> */
    protected function translationsFor(Model $model): MorphMany
    {
        return $model->morphMany(Translation::class, 'translatable');
    }

    protected function createPageWidgetAsset(Widget $widget, Pageable $page, string $container, int $occurrence, Model $asset): WidgetAsset
    {
        $widgetAsset = DB::transaction(
            fn (): Model => $widget->assets()->createOrFirst([
                'pageable_id' => $page->getKey(),
                'pageable_type' => $page->getMorphClass(),
                'container' => $container,
                'occurrence' => $occurrence,
                'asset_type' => $asset->getMorphClass(),
                'asset_id' => $asset->getKey(),
            ]),
            attempts: 5,
        );

        throw_unless($widgetAsset instanceof WidgetAsset, RuntimeException::class, 'Layout widget asset creation must return a widget asset model.');

        return $widgetAsset;
    }

    protected function ensureDemoPageContentWidget(): Widget
    {
        if ($this->demoPageContentWidget instanceof Widget) {
            return $this->demoPageContentWidget;
        }

        $widgetType = $this->typeModel::query()->where('type', LayoutTypeEnum::Widget)
            ->firstWhere('key', WidgetTypeEnum::PageContents);

        $widgetType ??= resolve(TypeCreator::class)->pageContentWidgetType();

        $attributes = [
            'name' => 'Demo Page Content',
            'blueprint_id' => $widgetType->id,
            'component' => DemoKitServiceProvider::DemoPageContentRenderable,
            'view_file' => null,
            'meta' => [
                'component' => DemoKitServiceProvider::DemoPageContentRenderable,
                'page_content' => ['content'],
            ],
            'status' => true,
        ];

        $widget = Widget::query()->firstOrNew(['key' => 'demo-page-content']);

        return $this->demoPageContentWidget = InstalledRecord::mayWrite($widget)
            ? SampleWidget::record($widget->forceFill($attributes))
            : $widget;
    }

    /**
     * Writes the sections that the demo keeps for one page. Only for a page that {@see mayWriteDemoPage} allows.
     */
    protected function syncDemoPageContentAssets(Page $page, string $name): void
    {
        if (! CapellCore::hasAsset('Section') || ! Schema::hasTable(resolve($this->contentModel)->getTable())) {
            return;
        }

        $definitions = $this->demoPageAssetDefinitions($name);

        if ($definitions === []) {
            return;
        }

        $widget = $this->ensureDemoPageContentWidget();
        $activeKeys = array_column($definitions, 'key');

        DB::transaction(function () use ($activeKeys, $widget, $definitions, $page): void {
            /** @var Collection<int, WidgetAsset> $placed */
            $placed = $widget->assets()
                ->where([
                    'pageable_id' => $page->getKey(),
                    'pageable_type' => $page->getMorphClass(),
                    'container' => 'main',
                    'occurrence' => 1,
                ])
                ->get()
                ->filter(fn (WidgetAsset $asset): bool => ($asset->meta['demo_kit_seed'] ?? false) === true);

            $placed
                ->reject(fn (WidgetAsset $asset): bool => in_array($asset->meta['demo_page_asset_key'] ?? null, $activeKeys, true))
                ->filter(fn (WidgetAsset $asset): bool => $this->isUntouchedPageSection($page, $asset))
                ->each(fn (WidgetAsset $asset): ?bool => $asset->delete());

            foreach ($definitions as $order => $definition) {
                $key = $definition['key'] ?? null;
                throw_unless(is_string($key), RuntimeException::class, 'Demo page section must have a key.');
                $placement = $placed->first(fn (WidgetAsset $asset): bool => ($asset->meta['demo_page_asset_key'] ?? null) === $key);
                $mayWrite = $placement instanceof WidgetAsset
                    ? $this->isUntouchedPageSection($page, $placement)
                    : ! DemoFingerprint::isMarked($page, $this->pageSectionMark($key));

                if ($mayWrite) {
                    $this->writeDemoPageSection($page, $widget, $key, $definition, $order, $placement);
                }
            }

            $page->saveQuietly();
        }, attempts: 5);
    }

    /** @param  array<string, mixed>  $definition */
    protected function writeDemoPageSection(Page $page, Widget $widget, string $key, array $definition, int $order, ?WidgetAsset $placement): void
    {
        $asset = $this->createDemoPageContentAsset($page, $definition, $placement?->asset()->first());
        $placement ??= $widget->assets()->make([
            'pageable_id' => $page->getKey(),
            'pageable_type' => $page->getMorphClass(),
            'container' => 'main',
            'occurrence' => 1,
            'workspace_id' => 0,
        ]);

        throw_unless($placement instanceof WidgetAsset, RuntimeException::class, 'Demo page section placement must be a widget asset model.');

        $placement->fill([
            'asset_type' => $asset->getMorphClass(),
            'asset_id' => $asset->getKey(),
            'order' => $order,
            'meta' => [
                'demo_kit_seed' => true,
                'demo_page_asset_key' => $definition['key'],
                'variant' => $definition['variant'],
                'layout' => $definition['layout'],
                'eyebrow' => $definition['eyebrow'],
                'title' => $definition['title'],
                'intro' => $definition['intro'],
                'items' => $definition['items'] ?? [],
                'metrics' => $definition['metrics'] ?? [],
                'steps_title' => $definition['steps_title'] ?? '',
                'steps' => $definition['steps'] ?? [],
                'image' => $definition['image'] ?? '',
                'filters' => $definition['filters'] ?? [],
                'cta' => $definition['cta'] ?? [],
            ],
        ])->save();

        DemoFingerprint::mark($page, $this->pageSectionContent($placement->refresh()), $this->pageSectionMark($key));
    }

    /**
     * @param  array<string, mixed>  $definition
     */
    protected function createDemoPageContentAsset(Page $page, array $definition, ?Model $asset = null): Model
    {
        $sectionType = Blueprint::query()->firstOrCreate(
            [
                'type' => 'section',
                'key' => 'demo-page-content-asset',
            ],
            [
                'name' => 'Demo Page Content Asset',
                'group' => 'demo',
                'status' => true,
            ],
        );

        // Each page has its own row, so that an edit on one site does not show on another.
        $asset ??= new $this->contentModel;
        $asset->fill([
            'name' => sprintf('Demo page asset: %s: %s', $page->name, $definition['key']),
            'blueprint_id' => $sectionType->getKey(),
            'site_id' => $page->site_id,
            'order' => (int) ($definition['order'] ?? 0),
            'meta' => [
                'demo_kit_seed' => true,
                'demo_page_asset_key' => $definition['key'],
                'variant' => $definition['variant'],
            ],
            'visible_from' => $asset->getAttribute('visible_from') ?? now()->subDay(),
        ])->save();

        return $asset;
    }

    /** The record of a page's section stands with the page: a section has no place of its own that visitors never see. */
    protected function pageSectionMark(string $key): string
    {
        return DemoFingerprint::KEY . ':' . $key;
    }

    protected function isUntouchedPageSection(Page $page, WidgetAsset $placement): bool
    {
        $key = data_get($placement->meta, 'demo_page_asset_key');

        return is_string($key) && DemoFingerprint::matches($page, $this->pageSectionContent($placement), $this->pageSectionMark($key));
    }

    /** @return array<string, mixed> */
    protected function pageSectionContent(WidgetAsset $placement): array
    {
        $asset = $placement->asset()->first();

        return [
            ...$placement->only(['asset_type', 'asset_id', 'order', 'meta']),
            'section' => $asset instanceof Model ? [
                ...$asset->only(['name', 'order', 'meta', 'visible_from', 'visible_until']),
                'translations' => $this->translationsFor($asset)->orderBy('language_id')->get()
                    ->map(static fn (Model $translation): array => $translation->only(['language_id', 'title', 'content', 'meta']))
                    ->all(),
            ] : null,
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    protected function demoPageAssetDefinitions(string $name): array
    {
        $name = $this->canonicalDemoPageName($name);
        $section = WorkspaceDemoPages::section($name);

        if ($section !== null) {
            return [[
                'key' => Str::slug($name) . '-' . $section['variant'],
                ...$section,
            ]];
        }

        return [];
    }

    protected function layoutForDemoPage(string $name): ?Layout
    {
        $name = $this->canonicalDemoPageName($name);
        $demoPageContentWidget = $this->ensureDemoPageContentWidget();
        // The article page of an earlier demo ends with it.
        $this->ensurePageBottomBannerWidget();

        // Each page has a layout of its own, because the page creator finds a page again by its layout.
        $layouts = [
            'About Us' => 'capell-demo-about',
            'Services' => 'capell-demo-services',
            'Desks' => 'capell-demo-desks',
            'Meeting Rooms' => 'capell-demo-meeting-rooms',
            'Computer Help' => 'capell-demo-computer-help',
            'Getting Here' => 'capell-demo-getting-here',
            'Team' => 'capell-demo-team',
            'Pricing' => 'capell-demo-pricing',
            'Testimonials' => 'capell-demo-testimonials',
            'Projects' => 'capell-demo-projects',
            'Blog' => 'capell-demo-blog',
            WorkspaceDemoPages::GOOD_TO_KNOW => 'capell-demo-good-to-know',
        ];

        if (array_key_exists($name, $layouts)) {
            return $this->demoPageLayout($layouts[$name], 'Capell Demo ' . $name);
        }

        if ($name !== 'Contact') {
            return null;
        }

        $contactForm = CapellCore::isPackageInstalled(self::FormBuilderPackage)
            ? Widget::query()->firstWhere('key', 'contact-form')
            : null;

        $attributes = [
            'name' => 'Contact Standalone',
            'group' => 'default',
            'containers' => [
                'main' => [
                    'meta' => [
                        'colspan' => 12,
                    ],
                    'widgets' => [
                        ['widget_key' => 'breadcrumbs'],
                        // The sections of a page are stored for its main area, and show nowhere else.
                        ['widget_key' => $demoPageContentWidget->key],
                    ],
                ],
                ...($contactForm instanceof Widget ? [
                    'contact-form' => [
                        'meta' => [
                            'colspan' => 8,
                            'spacing' => 'lg',
                            'padding' => ['lg'],
                        ],
                        'widgets' => [
                            ['widget_key' => $contactForm->key],
                        ],
                    ],
                ] : []),
            ],
            'meta' => [
                'description' => 'A standalone contact layout without child or latest-page rails.',
            ],
            'default' => false,
            'status' => true,
        ];

        return InstalledRecord::layout('contact-standalone', $attributes);
    }

    protected function demoPageLayout(string $key, string $name): Layout
    {
        $attributes = [
            'name' => $name,
            'group' => 'default',
            'containers' => [
                'main' => [
                    'meta' => [
                        'colspan' => 12,
                        'spacing' => 'lg',
                    ],
                    'widgets' => [
                        ['widget_key' => $this->ensureDemoPageHeroWidget()->key],
                        ['widget_key' => 'breadcrumbs'],
                        [
                            'widget_key' => $this->ensureDemoPageContentWidget()->key,
                            'meta' => [
                                'page_content' => ['content'],
                            ],
                        ],
                    ],
                ],
            ],
            'meta' => [
                'description' => 'A page of the demo: its opening, the way back and its sections.',
            ],
            'default' => false,
            'status' => true,
        ];

        return InstalledRecord::layout($key, $attributes);
    }

    protected function ensureDemoPageHeroWidget(): Widget
    {
        $widget = Widget::query()->firstWhere('key', 'demo-page-hero');

        return $widget instanceof Widget && ! InstalledRecord::mayWrite($widget)
            ? $widget
            : DB::transaction(static fn (): Widget => SampleWidget::record(CreateHeroWidgetAction::run('demo-page-hero', 'Demo Page Hero', 'small', ['color' => 'light'])));
    }

    protected function ensureContactFormIntegration(Site $site): void
    {
        $formBuilderNamespace = 'FormBuilder';

        /** @var class-string<Model> $formModel */
        $formModel = sprintf('Capell\%s\Models\Form', $formBuilderNamespace);

        if (! CapellCore::isPackageInstalled(self::FormBuilderPackage)
            || ! class_exists($formModel)
            || ! Schema::hasTable(TableName::resolve('forms'))) {
            return;
        }

        $formModel::query()->firstOrCreate(
            [
                'site_id' => $site->getKey(),
                'handle' => 'contact',
            ],
            [
                'name' => 'Send us a message',
                'description' => 'Tell us the day you have in mind, and how many of you there are.',
                'schema' => [
                    [
                        'key' => 'name',
                        'label' => 'Name',
                        'type' => 'text',
                        'required' => true,
                    ],
                    [
                        'key' => 'email',
                        'label' => __('capell-demo-kit::form.email'),
                        'type' => 'email',
                        'required' => true,
                        'validation_rules' => ['email'],
                    ],
                    [
                        'key' => 'topic',
                        'label' => 'What is it about?',
                        'type' => 'select',
                        'required' => true,
                        'options' => [
                            'visit' => 'A look round',
                            'desk' => 'A desk',
                            'room' => 'A meeting room',
                            'other' => 'Something else',
                        ],
                    ],
                    [
                        'key' => 'message',
                        'label' => 'Message',
                        'type' => 'textarea',
                        'required' => true,
                    ],
                    [
                        'key' => 'company_website',
                        'label' => 'Company website',
                        'type' => 'honeypot',
                    ],
                ],
                'settings' => [
                    'success_message' => 'Thank you. We will reply today, or on the next day we are open.',
                    'store_submissions' => true,
                    // Nobody in particular: whoever runs the site chooses where its messages go.
                    'notification_email' => null,
                    'collect_ip_address' => true,
                    'collect_user_agent' => true,
                ],
                'is_active' => true,
            ],
        );

        $widgetType = $this->typeModel::query()->where('type', LayoutTypeEnum::Widget)
            ->firstWhere('key', WidgetTypeEnum::Default);

        $widgetType ??= $this->typeModel::query()
            ->where('type', LayoutTypeEnum::Widget->value)
            ->firstWhere('key', WidgetTypeEnum::Default->value);

        $widgetType ??= resolve(TypeCreator::class)->defaultWidgetType();

        if (! $widgetType instanceof Blueprint) {
            return;
        }

        $widget = Widget::query()->firstOrNew(['key' => 'contact-form']);

        if (InstalledRecord::mayWrite($widget, InstalledRecord::SETUP)) {
            InstalledRecord::record($widget->forceFill([
                'name' => 'Contact form',
                'blueprint_id' => $widgetType->getKey(),
                'component' => 'capell-form-builder::widget.form',
                'is_livewire' => true,
                'meta' => [
                    'component' => 'capell-form-builder::widget.form',
                    'form_handle' => 'contact',
                ],
                'status' => true,
            ]), InstalledRecord::SETUP);
        }
    }

    protected function createHomepageBladeWidget(string $key, string $name): Widget
    {
        $widgetType = $this->homepageBladeWidgetType();

        throw_unless($widgetType instanceof Blueprint, Exception::class, 'Unable to find default widget type.');

        $attributes = [
            'name' => $name,
            'blueprint_id' => $widgetType->id,
            'component' => DemoKitServiceProvider::HomepageSectionRenderable,
            'view_file' => null,
            'meta' => [
                'component' => DemoKitServiceProvider::HomepageSectionRenderable,
                'margin' => ['none'],
            ],
        ];

        $widget = Widget::query()->firstOrNew(['key' => $key]);

        if (! InstalledRecord::mayWrite($widget)) {
            return $widget;
        }

        // As one step: a section that stopped halfway would count as changed for good.
        return DB::transaction(function () use ($widget, $attributes): Widget {
            $widget->forceFill($attributes)->save();

            foreach (Site::getDefault()->languages ?? [] as $language) {
                $widget->translations()->updateOrCreate(
                    ['language_id' => $language->id],
                    [
                        'title' => null,
                        'content' => null,
                    ],
                );
            }

            // Recorded after each step, so that the next step can tell a section it may write from one that was left alone.
            return SampleWidget::record($widget);
        });
    }

    protected function homepageBladeWidgetType(): Blueprint
    {
        $widgetType = $this->typeModel::query()->where('type', LayoutTypeEnum::Widget)
            ->firstWhere('key', WidgetTypeEnum::Default);

        $widgetType ??= $this->typeModel::query()
            ->where('type', LayoutTypeEnum::Widget->value)
            ->firstWhere('key', WidgetTypeEnum::Default->value);

        return $widgetType instanceof Blueprint
            ? $widgetType
            : resolve(TypeCreator::class)->defaultWidgetType();
    }

    protected function ensurePageBottomBannerWidget(): Widget
    {
        $widgetType = $this->typeModel::query()->where('type', LayoutTypeEnum::Widget)
            ->firstWhere('key', WidgetTypeEnum::Default);

        $widgetType ??= $this->typeModel::query()
            ->where('type', LayoutTypeEnum::Widget->value)
            ->firstWhere('key', WidgetTypeEnum::Default->value);

        $widgetType ??= resolve(TypeCreator::class)->defaultWidgetType();

        throw_unless($widgetType instanceof Blueprint, Exception::class, 'Unable to find default widget type.');

        $attributes = [
            'name' => 'Page bottom banner',
            'blueprint_id' => $widgetType->id,
            'component' => WidgetComponentEnum::Default->value,
            'view_file' => null,
            'meta' => [
                'component' => WidgetComponentEnum::Default->value,
                'container' => 'full',
                'margin' => ['t-xl'],
                'padding' => ['lg'],
                'background_color' => 'dark-gray',
                'color_scheme' => 'light',
                'align' => 'center',
                'title' => 'Come and see it first',
                'copy' => 'We are at 12 Mill Street, Aldermere. The front desk is open Monday to Friday, 8am to 6pm.',
            ],
            'status' => true,
        ];

        $widget = Widget::query()->firstOrNew(['key' => 'page-bottom-banner']);

        if (! InstalledRecord::mayWrite($widget)) {
            return $widget;
        }

        // As one step: a section that stopped halfway would count as changed for good.
        return DB::transaction(function () use ($widget, $attributes): Widget {
            $widget->forceFill($attributes)->save();

            foreach (Site::getDefault()->languages ?? [] as $language) {
                $widget->translations()->updateOrCreate(
                    ['language_id' => $language->id],
                    [
                        'title' => $attributes['meta']['title'],
                        'content' => '<p>' . e($attributes['meta']['copy']) . '</p>',
                    ],
                );
            }

            return SampleWidget::record($widget);
        });
    }

    /**
     * @return array<array-key, mixed>
     */
    protected function demoPageMeta(string $name): array
    {
        $name = $this->canonicalDemoPageName($name);

        return [
            'show_hero' => $name !== 'Contact',
            'hero_style' => WorkspaceDemoPages::opening($name) === null ? 'default' : 'compact',
            'hero_asset_source' => 'mixed',
            'header_over_hero' => false,
        ];
    }

    protected function demoPageContent(string $name, string $languageCode): ?string
    {
        $name = $this->canonicalDemoPageName($name);

        if ($languageCode !== 'en') {
            return null;
        }

        return $this->basicDemoPageContent($name);
    }

    protected function demoPageHeroContent(string $name, string $content): ?string
    {
        $name = $this->canonicalDemoPageName($name);

        // Only beside the English words of the page: a page in another language opens with its own first sentence.
        $written = $content === $this->demoPageContent($name, 'en') ? WorkspaceDemoPages::opening($name) : null;

        // The general words of a demo page start the page itself, so its opening does not say them first.
        if ($written === null && DummyContentGeneratorAction::wrote($content)) {
            return null;
        }

        $opening = $written ?? (string) str($content)->stripTags()->before('.')->append('.')->limit(170);

        return '<p>' . e($opening) . '</p>';
    }

    /** The line that lists of pages show under the title. It is written in English only. */
    protected function demoPageSummary(string $name, string $languageCode = 'en'): ?string
    {
        return $languageCode === 'en' ? WorkspaceDemoPages::opening($this->canonicalDemoPageName($name)) : null;
    }

    protected function canonicalDemoPageName(string $name): string
    {
        return match (Str::lower($name)) {
            'good to know' => WorkspaceDemoPages::GOOD_TO_KNOW,
            default => $name,
        };
    }

    protected function basicDemoPageContent(string $name): ?string
    {
        $paragraphs = WorkspaceDemoPages::paragraphs($name);

        if ($paragraphs === []) {
            return null;
        }

        return collect($paragraphs)
            ->map(fn (string $paragraph): string => sprintf('<p>%s</p>', e($paragraph)))
            ->implode("\n");
    }

    /**
     * @return Collection<int, Model>
     */
    protected function createFeatures(Site $site): Collection
    {
        $features = [
            [
                'icon' => 'heroicon-o-light-bulb',
                'title' => 'Reusable CMS Patterns',
                'content' => '<p>We use Laravel packages, Filament resources, and reusable widgets to keep CMS implementations maintainable.</p>',
            ],
            [
                'icon' => 'heroicon-o-academic-cap',
                'title' => 'Expertise',
                'content' => '<p>Our team of experts brings deep industry knowledge and experience to every project.</p>',
            ],
            [
                'icon' => 'heroicon-o-user-group',
                'title' => 'Client-Centric Approach',
                'content' => "<p>We prioritize our clients' needs and work collaboratively to achieve their goals.</p>",
            ],
            [
                'icon' => 'heroicon-o-chart-bar',
                'title' => 'Operational Checks',
                'content' => '<p>We ship with checks for content, assets, cache, and frontend output so teams can verify each release.</p>',
            ],
            [
                'icon' => 'heroicon-o-sparkles',
                'title' => 'Sustainable Practices',
                'content' => '<p>We are committed to sustainable practices that benefit our clients and the environment.</p>',
            ],
            [
                'icon' => 'heroicon-o-shield-check',
                'title' => 'Lockdown',
                'content' => '<p>Lock down the public frontend during an incident while keeping break-glass admin access and preserving the live static page cache for recovery.</p>',
            ],
            [
                'icon' => 'heroicon-o-globe-alt',
                'title' => 'Global Reach',
                'content' => '<p>Our global presence allows us to serve clients across diverse markets and industries.</p>',
            ],
        ];

        $layout = Layout::query()->default()->first();
        $defaultPageType = Blueprint::query()
            ->where('type', 'page')
            ->default()
            ->first();

        throw_unless($layout instanceof Layout, Exception::class, 'Default layout not found');
        throw_unless($defaultPageType instanceof Blueprint, Exception::class, 'Default page type not found');

        $parentPage = Page::query()->firstOrNew([
            'site_id' => $site->id,
            'layout_id' => $layout->id,
            'blueprint_id' => $defaultPageType->id,
            'name' => 'Features',
        ]);

        $parentPage->save();

        $site->languages->each(function (Language $language) use ($parentPage): void {
            $parentPage->translations()->firstOrCreate([
                'language_id' => $language->id,
            ], [
                'title' => $parentPage->name,
            ]);
        });

        $contentFeatures = new Collection;

        foreach ($features as $feature) {
            $page = Page::query()->firstOrNew([
                'site_id' => $site->id,
                'blueprint_id' => $defaultPageType->id,
                'name' => $feature['title'],
            ]);

            $page->fill([
                'layout_id' => $layout->id,
                'parent_id' => $parentPage->id,
                'meta' => [
                    'icon' => $feature['icon'],
                ],
            ]);

            $page->save();

            $this->createMedia($page);

            $content = $this->contentModel::query()->updateOrCreate([
                'name' => $feature['title'],
            ], [
                'meta' => [
                    'icon' => $feature['icon'],
                    'pageable_id' => $page->id,
                    'pageable_type' => $page->getMorphClass(),
                ],
            ]);

            $this->createMedia($content);

            $contentFeatures->push($content);

            $site->languages->each(function (Language $language) use ($page, $content, $feature): void {
                $page->translations()->firstOrCreate([
                    'language_id' => $language->id,
                ], [
                    'title' => $feature['title'],
                    'content' => $feature['content'],
                ]);

                $this->translationsFor($content)->firstOrCreate([
                    'language_id' => $language->id,
                ], [
                    'title' => $feature['title'],
                    'content' => $feature['content'],
                ]);
            });
        }

        return $contentFeatures;
    }

    /**
     * @param  Collection<int, Language>  $languages
     * @return Collection<int, Model>
     */
    protected function createTestimonials(Collection $languages): Collection
    {
        $testimonialContent = $this->contentModel::query()->firstOrCreate([
            'name' => 'Testimonials',
        ], [
            'meta' => [
                'icon' => 'heroicon-o-chat-bubble-left-right',
            ],
        ]);

        $this->createMedia($testimonialContent);

        $testimonials = [
            [
                'name' => 'John Doe',
                'position' => 'CEO of Example Corp',
                'content' => 'Capell gave our editors a clearer workflow and gave engineering a smaller surface area to maintain.',
            ],
            [
                'name' => 'Jane Smith',
                'position' => 'CTO of Tech Innovations',
                'content' => 'The team at Capell is incredibly knowledgeable and always goes the extra mile for us.',
            ],
            [
                'name' => 'Jeff Wilson',
                'position' => 'Marketing Director at Creative Agency',
                'content' => 'We have seen significant growth since partnering with Capell. Their expertise is unmatched.',
            ],
        ];

        $testimonialsCollection = new Collection;

        $testimonialType = Blueprint::query()->updateOrCreate([
            'key' => 'testimonial',
            'type' => 'section',
        ], [
            'name' => 'Testimonial',
            'admin' => [
                'icon' => 'heroicon-o-chat-bubble-left-right',
                'configurator' => 'testimonial-section',
            ],
        ]);

        foreach ($testimonials as $testimonial) {
            $content = $this->contentModel::query()->firstOrCreate([
                'name' => $testimonial['name'],
                'parent_id' => $testimonialContent->getKey(),
                'blueprint_id' => $testimonialType->id,
            ], [
                'meta' => [
                    'position' => $testimonial['position'],
                ],
            ]);

            $this->createMedia($content);

            $translations = [];
            $existingTranslations = $content->getRelationValue('translations');

            if (! $existingTranslations instanceof Collection) {
                throw new RuntimeException('Demo content translations must be a collection.');
            }

            foreach ($languages as $language) {
                if ($existingTranslations->contains('language_id', $language->id)) {
                    continue;
                }

                $translations[] = [
                    'language_id' => $language->id,
                    'title' => $testimonial['name'],
                    'content' => sprintf('<p>%s</p>', $testimonial['content']),
                ];
            }

            $this->translationsFor($content)->createMany($translations);

            $testimonialsCollection->push($content);
        }

        return $testimonialsCollection;
    }

    /**
     * @param  Collection<int, Language>  $languages
     * @return Collection<int, Model>
     */
    protected function createTeamMembers(Collection $languages): Collection
    {
        $teamMembers = [
            [
                'name' => 'Alice Johnson',
                'position' => 'CEO',
                'bio' => '<p>Alice coordinates product priorities, release scope, and editorial feedback across the demo team.</p>',
            ],
            [
                'name' => 'Charlie Brown',
                'position' => 'CFO',
                'bio' => '<p>Charlie manages our finances with precision, ensuring sustainable growth and stability.</p>',
            ],
            [
                'name' => 'Fiona Green',
                'position' => 'Head of HR',
                'bio' => "<p>Fiona is dedicated to building a strong team culture and supporting our employees' growth.</p>",
            ],
            [
                'name' => 'George White',
                'position' => 'Lead Designer',
                'bio' => '<p>George turns design requirements into reusable section patterns and practical editorial controls.</p>',
            ],
            [
                'name' => 'Hannah Blue',
                'position' => 'Senior Developer',
                'bio' => '<p>Hannah is a coding wizard, turning complex problems into elegant solutions.</p>',
            ],
            [
                'name' => 'Ian Black',
                'position' => 'Project Manager',
                'bio' => '<p>Ian keeps our projects on track, ensuring timely delivery and client satisfaction.</p>',
            ],
            [
                'name' => 'Julia Red',
                'position' => 'Content Strategist',
                'bio' => '<p>Julia crafts compelling content strategies that engage and inform our audience.</p>',
            ],
            [
                'name' => 'Kevin Yellow',
                'position' => 'Data Analyst',
                'bio' => '<p>Kevin reviews usage data and release checks so the demo keeps reflecting real CMS workflows.</p>',
            ],
            [
                'name' => 'Laura Purple',
                'position' => 'Customer Success Manager',
                'bio' => '<p>Laura gathers editor feedback and keeps onboarding notes clear for new project teams.</p>',
            ],
            [
                'name' => 'Mike Orange',
                'position' => 'Sales Director',
                'bio' => '<p>Mike drives our sales strategy, helping us reach new heights in revenue.</p>',
            ],
            [
                'name' => 'Nina Pink',
                'position' => 'UX Researcher',
                'bio' => '<p>Nina conducts research to understand user needs, shaping our products for better usability.</p>',
            ],
            [
                'name' => 'Oscar Gray',
                'position' => 'IT Support Specialist',
                'bio' => '<p>Oscar keeps our systems running smoothly, providing technical support to our team.</p>',
            ],
            [
                'name' => 'Quentin Silver',
                'position' => 'Business Analyst',
                'bio' => '<p>Quentin analyzes market trends, helping us identify new opportunities for growth.</p>',
            ],
            [
                'name' => 'Sam White',
                'position' => 'Quality Assurance Specialist',
                'bio' => '<p>Sam ensures our products meet the highest quality standards before they reach our clients.</p>',
            ],
            [
                'name' => 'Victor Blue',
                'position' => 'Network Administrator',
                'bio' => '<p>Victor manages our network infrastructure, ensuring reliable connectivity for our team.</p>',
            ],
            [
                'name' => 'Zane Purple',
                'position' => 'Research Scientist',
                'bio' => '<p>Zane tests integration ideas and documents the ones that belong in the package roadmap.</p>',
            ],
        ];

        $teamContent = $this->contentModel::query()->firstOrNew([
            'name' => 'Team Members',
        ]);

        $meta = $teamContent->getAttribute('meta') ?? [];

        if (! is_array($meta)) {
            throw new RuntimeException('Demo content metadata must be an array.');
        }

        $meta['icon'] = 'heroicon-o-users';
        $teamContent->setAttribute('meta', $meta);

        $teamContent->save();

        $teamMembersCollection = new Collection;

        foreach ($teamMembers as $member) {
            $content = $this->contentModel::query()->firstOrCreate([
                'name' => $member['name'],
                'parent_id' => $teamContent->getKey(),
            ], [
                'meta' => [
                    'position' => $member['position'],
                ],
            ]);

            $this->createMedia($content);

            $translations = [];
            $existingTranslations = $content->getRelationValue('translations');

            if (! $existingTranslations instanceof Collection) {
                throw new RuntimeException('Demo content translations must be a collection.');
            }

            foreach ($languages as $language) {
                if ($existingTranslations->contains('language_id', $language->id)) {
                    continue;
                }

                $translations[] = [
                    'language_id' => $language->id,
                    'title' => $member['name'],
                    'content' => $member['bio'],
                ];
            }

            $this->translationsFor($content)->createMany($translations);

            $teamMembersCollection->push($content);
        }

        return $teamMembersCollection;
    }

    protected function createWidgetMedia(Widget $model, ?string $name = null, string $type = 'image', BackedEnum|string $collection = MediaCollectionEnum::Image): Media
    {
        // Normalize input name and derive extension if provided
        $inputName = in_array($name, [null, '', '0'], true) ? null : $name;
        $inputExt = $inputName !== null ? pathinfo($inputName, PATHINFO_EXTENSION) : '';

        // Decide base demo path and defaults per type
        $isVideo = $type === 'video';
        $demoPath = static::getDemoResourcePath($isVideo ? 'video' : 'img');

        // Determine filename (without extension) and extension
        $filenameBase = $inputName !== null
            ? pathinfo($inputName, PATHINFO_FILENAME)
            : ($isVideo ? 'SampleVideo_1280x720_1mb' : null);

        $ext = $inputExt !== ''
            ? strtolower($inputExt)
            : ($isVideo ? 'mp4' : 'jpg');

        // Use video collection explicitly
        if ($isVideo) {
            $collection = MediaCollectionEnum::Video;
        }

        // Build the candidate file path
        $demoFile = $filenameBase !== null ? sprintf('%s/%s.%s', $demoPath, $filenameBase, $ext) : '';

        // Fallback handling: if no filename or file missing, choose a random demo image for images
        if ($filenameBase === null || $demoFile === '' || ! file_exists($demoFile)) {
            if ($isVideo) {
                // For videos, keep original demo path and defaults; we'll still attach a poster image below
                // Attempt video default file first
                $filenameBase = 'SampleVideo_1280x720_1mb';
                $ext = $inputExt !== '' ? strtolower($inputExt) : 'mp4';
            } else {
                // For images: pick a random demo image and set explicit jpg (demo images are jpg)
                $demoPath = static::getDemoResourcePath('img');
                $filenameBase = $this->getRandomDemoImage($demoPath, 'jpg');
                $ext = 'jpg';
            }

            $demoFile = sprintf('%s/%s.%s', $demoPath, $filenameBase, $ext);
        }

        throw_unless(File::exists($demoFile), Exception::class, 'Unable to find demo media file: ' . $demoFile);

        // Create content and link via WidgetAsset
        $content = $this->contentModel::query()->create([
            'name' => str($filenameBase)->title(),
        ]);

        throw_unless($content instanceof HasMedia, RuntimeException::class, 'Demo media content must implement media collections.');

        $model->assets()->create([
            'asset_id' => $content->getKey(),
            'asset_type' => resolve($this->contentModel)->getMorphClass(),
        ]);

        gc_collect_cycles();

        $media = $content->addMedia($demoFile)
            ->preservingOriginal()
            ->withCustomProperties($isVideo ? [] : $this->imageDimensions($demoFile))
            ->toMediaCollection($this->collectionName($collection));

        gc_collect_cycles();

        // For videos, also attach a jpg poster image
        if (! $isVideo) {
            return $this->ensureCapellMedia($media);
        }

        $posterPath = static::getDemoResourcePath('img');
        $posterBase = $this->getRandomDemoImage($posterPath);
        $posterFile = sprintf('%s/%s.jpg', $posterPath, $posterBase);

        if (! File::exists($posterFile)) {
            return $this->ensureCapellMedia($media);
        }

        $posterMedia = $content->addMedia($posterFile)
            ->preservingOriginal()
            ->withCustomProperties($this->imageDimensions($posterFile))
            ->toMediaCollection(MediaCollectionEnum::Image->value);

        gc_collect_cycles();

        return $this->ensureCapellMedia($posterMedia);
    }

    /**
     * @return array{width: int, height: int}|array{}
     */
    protected function imageDimensions(string $path): array
    {
        // capell-security-scan: local-stream reads demo media files resolved inside the demo resource directory
        $dimensions = @getimagesize($path);

        if (! is_array($dimensions)) {
            return [];
        }

        return [
            'width' => $dimensions[0],
            'height' => $dimensions[1],
        ];
    }

    protected function ensureCapellMedia(SpatieMedia $media): Media
    {
        throw_unless($media instanceof Media, RuntimeException::class, 'Demo media creation must return a Capell media model.');

        return $media;
    }

    /**
     * @template TValue
     *
     * @param  non-empty-list<TValue>  $items
     * @return TValue
     */
    protected function randomItem(array $items): mixed
    {
        return $items[random_int(0, count($items) - 1)];
    }

    private function collectionName(BackedEnum|string $collection): string
    {
        return is_string($collection) ? $collection : (string) $collection->value;
    }
}
