<?php

declare(strict_types=1);

use Capell\Core\Enums\MediaCollectionEnum;
use Capell\Core\Enums\MediaConversionEnum;
use Capell\Core\Facades\CapellCore;
use Capell\Core\Models\Blueprint;
use Capell\Core\Models\Language;
use Capell\Core\Models\Layout;
use Capell\Core\Models\Media;
use Capell\Core\Models\Page;
use Capell\Core\Models\Site;
use Capell\Core\Models\SiteDomain;
use Capell\DemoKit\Actions\CreateFoundationShowcaseMediaAction;
use Capell\DemoKit\Support\Creator\DemoCreator;
use Capell\DemoKit\Support\Creator\DemoResourceResolver;
use Capell\DemoKit\Support\DemoMediaMetadata;
use Capell\FormBuilder\Models\Form;
use Capell\LayoutBuilder\Enums\LayoutTypeEnum;
use Capell\LayoutBuilder\Enums\WidgetTypeEnum;
use Capell\LayoutBuilder\Models\Widget;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Lang;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;

use function Pest\Laravel\assertDatabaseHas;

use Symfony\Component\Process\Process;

/**
 * @return array<int, array<string, mixed>>
 */
it('creates a demo site with languages, pages, and media', function (): void {
    useTinyDemoResources();
    Queue::fake();
    Storage::fake('public');

    config()->set('media-library.disk_name', 'public');
    config()->set('media-library.conversions_disk', 'public');

    $demoCreator = new DemoCreator;

    $language = Language::factory()->default()->create();

    $site = Site::factory()->language($language)->default()->withTranslations($language)->create();
    $demoCreator->setupSite($site);
    $pageData = [
        'name' => ['en' => 'Home', 'fr' => 'Accueil'],
        'title' => ['en' => 'Welcome', 'fr' => 'Bienvenue'],
    ];
    $page = $demoCreator->createPage($pageData, $site);

    $page->refresh();

    expect($page)->toBeInstanceOf(Page::class);

    if (! $page instanceof Page) {
        throw new RuntimeException('Expected DemoCreator to return a page.');
    }

    expect($page->translations)->not()->toBeEmpty();
    expect($page->getMedia(MediaCollectionEnum::Image->value))->toHaveCount(1);

    assertDatabaseHas('sites', ['name' => $site->name]);
    assertDatabaseHas('languages', ['code' => 'en']);
    assertDatabaseHas('pages', ['name' => 'Home']);

    expect($page->translations->where('language_id', $language->id)->count())->toBeGreaterThan(0);
});

it('creates a demo page using the primary language name when english is unavailable', function (): void {
    useTinyDemoResources();
    Storage::fake('public');

    config()->set('media-library.disk_name', 'public');
    config()->set('media-library.conversions_disk', 'public');

    $demoCreator = new DemoCreator;

    $language = Language::factory()->french(isDefault: true)->create();
    $site = Site::factory()->language($language)->default()->withTranslations($language)->create();
    $demoCreator->setupSite($site);

    $page = $demoCreator->createPage([
        'name' => ['fr' => 'Accueil'],
        'title' => ['fr' => 'Bienvenue'],
    ], $site, createMedia: false);

    expect($page)->toBeInstanceOf(Page::class)
        ->and($page->name)->toBe('Accueil')
        ->and($page->translations()->where('language_id', $language->id)->exists())->toBeTrue();
});

it('creates a child page and attaches video media', function (): void {
    Storage::fake('public');

    config()->set('media-library.disk_name', 'public');
    config()->set('media-library.conversions_disk', 'public');

    $demoCreator = new DemoCreator;

    $language = Language::factory()->default()->create();

    $site = Site::factory()->language($language)->withTranslations($language)->create();
    $demoCreator->setupSite($site);

    $parentData = [
        'name' => ['en' => 'Parent', 'fr' => 'Parent'],
        'title' => ['en' => 'Parent Page', 'fr' => 'Page Parent'],
    ];
    $parentPage = $demoCreator->createPage($parentData, $site, createMedia: false);
    assert($parentPage instanceof Page);

    $childData = [
        'name' => ['en' => 'Child', 'fr' => 'Enfant'],
        'title' => ['en' => 'Child Page', 'fr' => 'Page Enfant'],
    ];
    $childPage = $demoCreator->createPage($childData, $site, parent: $parentPage, createMedia: false);
    assert($childPage instanceof Page);

    $demoCreator->createMedia($childPage, 'SampleVideo_1280x720_1mb', 'video');

    $videoMedia = $childPage->refresh()->getFirstMedia(MediaCollectionEnum::Video->value);
    assert($videoMedia !== null);

    expect($childPage->parent_id)->toBe($parentPage->id)
        ->and($childPage->getMedia(MediaCollectionEnum::Image->value))->toHaveCount(0)
        ->and($childPage->getMedia(MediaCollectionEnum::Video->value))->toHaveCount(1)
        ->and($videoMedia->collection_name)->toBe(MediaCollectionEnum::Video->value)
        ->and($videoMedia->file_name)->toEndWith('.mp4');
});

it('throws if demo image path is empty', function (): void {
    $demoCreator = new DemoCreator;

    expect(fn (): string => $demoCreator->getRandomDemoImage('/nonexistent/path'))
        ->toThrow(UnexpectedValueException::class);
});

it('sets up site translations and domains for languages', function (): void {
    $demoCreator = new DemoCreator(url: 'https://example.com');
    $demoCreator->createDefaultLanguages();

    $languages = Language::query()->get();

    $site = Site::factory()->default()->create(['name' => 'Demo']);
    $demoCreator->setupSite($site, $languages);

    foreach ($languages as $language) {
        $translation = $site->translations()->where('language_id', $language->id)->first();
        expect($translation)->not()->toBeNull();
    }

    expect($site->siteDomains()->count())->toBe($languages->count());
});

it('keeps an existing null-domain fallback instead of creating a host-specific demo domain', function (): void {
    $language = Language::factory()->default()->create();
    $site = Site::factory()->language($language)->default()->create(['name' => 'Demo']);

    SiteDomain::query()->create([
        'site_id' => $site->id,
        'language_id' => $language->id,
        'domain' => null,
        'scheme' => null,
        'path' => null,
        'status' => true,
        'default' => true,
    ]);

    new DemoCreator(url: 'https://example.com')->setupSite($site, Language::query()->whereKey($language->getKey())->get());

    expect($site->siteDomains()->count())->toBe(1)
        ->and($site->siteDomains()->first()->domain)->toBeNull()
        ->and($site->siteDomains()->first()->getRawOriginal('scheme'))->toBeNull();
});

it('creates null-domain fallback domains when demo setup owns initial domain creation', function (): void {
    $english = Language::factory()->default()->create(['code' => 'en']);
    $french = Language::factory()->create(['code' => 'fr', 'default' => false]);
    $site = Site::factory()->language($english)->default()->create(['name' => 'Demo']);

    new DemoCreator(url: 'https://example.com')->setupSite($site, Language::query()->whereKey([$english->getKey(), $french->getKey()])->get());

    $siteDomains = $site->siteDomains()->orderBy('language_id')->get();

    expect($siteDomains)->toHaveCount(2)
        ->and($siteDomains->pluck('domain')->all())->toBe([null, null])
        ->and($siteDomains->map(fn (SiteDomain $siteDomain): mixed => $siteDomain->getRawOriginal('scheme'))->all())->toBe([null, null])
        ->and($siteDomains->pluck('path')->all())->toBe([null, '/fr']);
});

it('throws when demo resource path does not exist', function (): void {
    expect(fn (): string => DemoCreator::getDemoResourcePath('missing-folder'))
        ->toThrow(Exception::class);
});

it('rejects demo zip entries that escape the extraction directory', function (): void {
    $capellDir = storage_path('app/capell');
    $demoDir = $capellDir . '/demo';
    $outsidePath = $capellDir . '/outside.txt';
    $zipPath = tempnam(sys_get_temp_dir(), 'capell-demo-kit-') . '.zip';

    File::deleteDirectory($demoDir);
    File::delete($outsidePath);

    $archive = new ZipArchive;
    $archive->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE);
    $archive->addFromString('../outside.txt', 'escaped');
    $archive->close();

    config()->set('capell-demo-kit.archive.checksum', hash_file('sha256', $zipPath));

    Http::fake([
        'https://capell.app/demo.zip' => Http::response(File::get($zipPath), 200),
    ]);

    $resolver = resolve(DemoResourceResolver::class);

    expect(fn (): mixed => $resolver->ensureStorageDemoResources())
        ->toThrow(Exception::class, 'Unsafe demo zip entry');

    expect(File::exists($outsidePath))->toBeFalse();

    File::delete($zipPath);
});

it('rejects demo zip downloads with a checksum mismatch', function (): void {
    $capellDir = storage_path('app/capell');
    $demoDir = $capellDir . '/demo';
    $zipPath = tempnam(sys_get_temp_dir(), 'capell-demo-kit-') . '.zip';

    File::deleteDirectory($demoDir);

    $archive = new ZipArchive;
    $archive->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE);
    $archive->addFromString('demo/file.txt', 'demo');
    $archive->close();

    config()->set('capell-demo-kit.archive.checksum', str_repeat('0', 64));

    Http::fake([
        'https://capell.app/demo.zip' => Http::response(File::get($zipPath), 200),
    ]);

    $resolver = resolve(DemoResourceResolver::class);

    expect(fn (): mixed => $resolver->ensureStorageDemoResources())
        ->toThrow(Exception::class, 'checksum mismatch');

    File::delete($zipPath);
});

it('rejects demo zip downloads larger than the configured maximum size', function (): void {
    $capellDir = storage_path('app/capell');
    $demoDir = $capellDir . '/demo';

    File::deleteDirectory($demoDir);
    $existingArchives = glob($capellDir . '/demo.*.zip');
    $existingStagingDirectories = glob($capellDir . '/demo_extract_*');
    collect($existingArchives === false ? [] : $existingArchives)->each(fn (string $path): bool => File::delete($path));
    collect($existingStagingDirectories === false ? [] : $existingStagingDirectories)->each(fn (string $path): bool => File::deleteDirectory($path));

    config()->set('capell-demo-kit.archive.max_bytes', 5);

    Http::fake([
        'https://capell.app/demo.zip' => Http::response(str_repeat('x', 6), 200),
    ]);

    $resolver = resolve(DemoResourceResolver::class);

    expect(fn (): mixed => $resolver->ensureStorageDemoResources())
        ->toThrow(Exception::class, 'maximum size');

    $leftoverArchivePaths = glob($capellDir . '/demo.*.zip');
    $leftoverArchives = array_filter($leftoverArchivePaths === false ? [] : $leftoverArchivePaths, is_file(...));

    expect($leftoverArchives)->toBe([]);
});

it('stops a demo zip that is too large while it arrives, says so and does not fetch it again', function (): void {
    // Bug caught: with Guzzle 8 the reason was lost behind "an error during the progress event", and the archive was
    // fetched a second time.
    $capellDir = storage_path('app/capell');
    File::deleteDirectory($capellDir . '/demo');
    $served = sys_get_temp_dir() . '/capell-demo-served-' . bin2hex(random_bytes(6));
    File::ensureDirectoryExists($served);
    File::put($served . '/demo.zip', str_repeat('x', 3 * 1024 * 1024));

    // A real server on this machine, on a port the system picks.
    $server = new Process([PHP_BINARY, '-S', '127.0.0.1:0', '-t', $served]);
    $server->start();

    $address = null;
    $server->waitUntil(static function (string $type, string $output) use (&$address): bool {
        if (preg_match('#\((http://127\.0\.0\.1:\d+)\) started#', $output, $matches) === 1) {
            $address = $matches[1];
        }

        return $address !== null;
    });

    Http::allowStrayRequests();
    config()->set('capell-demo-kit.archive.url', $address . '/demo.zip');
    config()->set('capell-demo-kit.archive.max_bytes', 1024 * 1024);

    try {
        expect(fn (): string => resolve(DemoResourceResolver::class)->ensureStorageDemoResources())
            ->toThrow(Exception::class, 'maximum size');
        // The server notes each connection it accepts.
        expect(substr_count($server->getErrorOutput(), 'Accepted'))->toBe(1)
            ->and(File::glob($capellDir . '/demo.*.zip'))->toBe([])
            ->and(File::isDirectory($capellDir . '/demo'))->toBeFalse();
    } finally {
        $server->stop(0);
        File::deleteDirectory($served);
    }
});

it('rejects demo zip responses with oversized content length before writing the body fallback', function (): void {
    $capellDir = storage_path('app/capell');
    $demoDir = $capellDir . '/demo';

    File::deleteDirectory($demoDir);
    $existingArchives = glob($capellDir . '/demo.*.zip');
    $existingStagingDirectories = glob($capellDir . '/demo_extract_*');
    collect($existingArchives === false ? [] : $existingArchives)->each(fn (string $path): bool => File::delete($path));
    collect($existingStagingDirectories === false ? [] : $existingStagingDirectories)->each(fn (string $path): bool => File::deleteDirectory($path));

    config()->set('capell-demo-kit.archive.max_bytes', 5);

    Http::fake([
        'https://capell.app/demo.zip' => Http::response('zip', 200, ['Content-Length' => '6']),
    ]);

    $resolver = resolve(DemoResourceResolver::class);

    expect(fn (): mixed => $resolver->ensureStorageDemoResources())
        ->toThrow(Exception::class, 'maximum size');

    $leftoverArchivePaths = glob($capellDir . '/demo.*.zip');
    $leftoverArchives = array_filter($leftoverArchivePaths === false ? [] : $leftoverArchivePaths, is_file(...));

    expect($leftoverArchives)->toBe([]);
});

it('rejects demo zip symlink entries', function (): void {
    $zipPath = tempnam(sys_get_temp_dir(), 'capell-demo-kit-') . '.zip';

    $archive = new ZipArchive;
    $archive->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE);
    $archive->addFromString('demo/link', '../outside.txt');
    $archive->setExternalAttributesName('demo/link', ZipArchive::OPSYS_UNIX, 0120000 << 16);
    $archive->close();

    $archive->open($zipPath);

    $resolver = resolve(DemoResourceResolver::class);

    expect(function () use ($resolver, $archive): void {
        $resolver->assertSafeDemoZipEntries($archive);
    })
        ->toThrow(Exception::class, 'Unsafe demo zip entry');

    $archive->close();
    File::delete($zipPath);
});

it('creates a page with parent relation and media disabled', function (): void {
    $demoCreator = new DemoCreator;

    $language = Language::factory()->default()->create();
    $site = Site::factory()->language($language)->default()->withTranslations($language)->create();

    $parentPage = $demoCreator->createPage([
        'name' => ['en' => 'Parent'],
        'title' => ['en' => 'Parent'],
    ], $site, createMedia: false);
    assert($parentPage instanceof Page);

    $childPage = $demoCreator->createPage([
        'name' => ['en' => 'Child'],
        'title' => ['en' => 'Child'],
    ], $site, parent: $parentPage, createMedia: false);
    assert($childPage instanceof Page);

    expect($childPage->parent_id)->toBe($parentPage->id);
    expect($childPage->getMedia()->count())->toBe(0);
});

it('ends the contact page with its form, and has the banner for other pages ready', function (): void {
    Blueprint::factory()->create([
        'key' => WidgetTypeEnum::Default->value,
        'type' => LayoutTypeEnum::Widget->value,
    ]);

    $demoCreator = new DemoCreator;
    $language = Language::factory()->default()->create();
    $site = Site::factory()->language($language)->default()->withTranslations($language)->create();
    $demoCreator->setupSite($site);

    $contactPage = $demoCreator->createPage([
        'name' => ['en' => 'Contact'],
        'title' => ['en' => 'Contact'],
    ], $site, createMedia: false);

    throw_unless($contactPage instanceof Page);

    expect($contactPage->layout?->key)->toBe('contact-standalone')
        ->and(Layout::query()->where('key', 'contact-standalone')->exists())->toBeTrue()
        // The page ends with the form that people came for, not with a banner.
        ->and($contactPage->layout?->widgets)->toBe(['breadcrumbs', 'demo-page-content', 'contact-form'])
        ->and(Widget::query()->where('key', 'page-bottom-banner')->where('component', 'capell.widget.default')->exists())->toBeTrue()
        ->and(Widget::query()->where('key', 'page-bottom-banner')->value('meta'))->toMatchArray([
            'container' => 'full',
            'margin' => ['t-xl'],
            'padding' => ['lg'],
            'background_color' => 'dark-gray',
            'color_scheme' => 'light',
        ])
        ->and(Form::query()->where('site_id', $site->getKey())->where('handle', 'contact')->exists())->toBeTrue()
        ->and(Widget::query()->where('key', 'contact-form')->where('component', 'capell-form-builder::widget.form')->exists())->toBeTrue();

    $form = Form::query()->where('site_id', $site->getKey())->where('handle', 'contact')->firstOrFail();

    // Catches: what visitors of a demo write being sent to an address that is not its owner's.
    expect(data_get($form->settings, 'notification_email'))->toBeNull()
        ->and(collect($form->schema)->firstWhere('key', 'email'))->toMatchArray([
            'key' => 'email',
            'label' => 'Email address',
            'type' => 'email',
            'required' => true,
            'validation_rules' => ['email'],
        ]);
});

it('preserves authored contact forms when creating demo contact pages', function (string $emailLabel): void {
    $language = Language::factory()->default()->create();
    $site = Site::factory()->language($language)->default()->withTranslations($language)->create();
    $form = Form::factory()->create([
        'site_id' => $site->getKey(),
        'handle' => 'contact',
        'name' => 'Project enquiries',
        'description' => 'Our custom contact form.',
        'schema' => [
            ['key' => 'email', 'label' => $emailLabel, 'type' => 'email', 'required' => false],
        ],
        'settings' => ['success_message' => 'We will be in touch.'],
        'is_active' => false,
    ]);
    $originalAttributes = $form->refresh()->getAttributes();
    $demoCreator = new DemoCreator;
    $demoCreator->setupSite($site);

    $demoCreator->createPage([
        'name' => ['en' => 'Contact'],
        'title' => ['en' => 'Contact'],
    ], $site, createMedia: false);

    expect($form->fresh()?->getAttributes())->toBe($originalAttributes)
        ->and(Form::query()->where('site_id', $site->getKey())->where('handle', 'contact')->count())->toBe(1);
})->with(['Email', 'Your work email']);

it('skips contact form integration when form builder is not installed', function (): void {
    CapellCore::forcePackageInstalled('capell-app/form-builder', false);

    $demoCreator = new DemoCreator;
    $language = Language::factory()->default()->create();
    $site = Site::factory()->language($language)->default()->withTranslations($language)->create();

    $contactPage = $demoCreator->createPage([
        'name' => ['en' => 'Contact'],
        'title' => ['en' => 'Contact'],
    ], $site, createMedia: false);

    expect($contactPage->layout?->key)->toBe('contact-standalone')
        ->and(Form::query()->where('site_id', $site->getKey())->where('handle', 'contact')->exists())->toBeFalse()
        ->and(Widget::query()->where('key', 'contact-form')->exists())->toBeFalse()
        ->and($contactPage->layout?->widgets)->toBe(['breadcrumbs', 'demo-page-content']);

    CapellCore::forcePackageInstalled('capell-app/form-builder');
});

it('falls back to a random demo image when the requested media file does not exist', function (): void {
    useTinyDemoResources();
    Queue::fake();
    Storage::fake('public');

    config()->set('media-library.disk_name', 'public');
    config()->set('media-library.conversions_disk', 'public');

    $demoCreator = new DemoCreator;

    $language = Language::factory()->default()->create();
    $site = Site::factory()->language($language)->default()->withTranslations($language)->create();
    $page = $demoCreator->createPage([
        'name' => ['en' => 'Fallback'],
        'title' => ['en' => 'Fallback'],
    ], $site, $site->languages, null, null, null, false);

    assert($page instanceof Page);

    $demoCreator->createMedia($page, 'missing-demo-image');

    $media = $page->refresh()->getFirstMedia(MediaCollectionEnum::Image->value);
    assert($media !== null);

    expect($page->getMedia(MediaCollectionEnum::Image->value))->toHaveCount(1)
        ->and($media->collection_name)->toBe(MediaCollectionEnum::Image->value)
        ->and($media->file_name)->not()->toBe('missing-demo-image.jpg');

    Storage::disk('public')->assertExists($media->getPathRelativeToRoot());
});

it('stores image dimensions without loading images through gd', function (): void {
    useTinyDemoResources();
    Queue::fake();
    Storage::fake('public');

    config()->set('media-library.disk_name', 'public');
    config()->set('media-library.conversions_disk', 'public');

    $demoCreator = new DemoCreator;

    $language = Language::factory()->default()->create();
    $site = Site::factory()->language($language)->default()->withTranslations($language)->create();
    $page = $demoCreator->createPage([
        'name' => ['en' => 'Image Dimensions'],
        'title' => ['en' => 'Image Dimensions'],
    ], $site, $site->languages, null, null, null, false);

    assert($page instanceof Page);

    $demoCreator->createMedia($page, 'home');

    $media = $page->refresh()->getFirstMedia(MediaCollectionEnum::Image->value);
    assert($media !== null);

    expect($media->custom_properties)
        ->toMatchArray([
            'width' => 32,
            'height' => 32,
        ]);
});

it('does not create duplicate media when a previously-loaded target collection already has media', function (): void {
    useTinyDemoResources();
    Queue::fake();
    Storage::fake('public');

    config()->set('media-library.disk_name', 'public');
    config()->set('media-library.conversions_disk', 'public');

    $demoCreator = new DemoCreator;

    $language = Language::factory()->default()->create();
    $site = Site::factory()->language($language)->default()->withTranslations($language)->create();

    $page = $demoCreator->createPage([
        'name' => ['en' => 'Existing Media'],
        'title' => ['en' => 'Existing Media'],
    ], $site, $site->languages, null, null, null, false);

    assert($page instanceof Page);
    $page->load('media');

    $initialImageName = $demoCreator->getRandomDemoImage(DemoCreator::getDemoResourcePath('img'));
    $demoCreator->createMedia($page, $initialImageName);

    $initialMedia = $page->refresh()->getFirstMedia(MediaCollectionEnum::Image->value);
    assert($initialMedia !== null);

    $demoCreator->createMedia($page, 'different-demo-image');

    $currentMedia = $page->refresh()->getFirstMedia(MediaCollectionEnum::Image->value);
    assert($currentMedia !== null);

    expect($page->getMedia(MediaCollectionEnum::Image->value))->toHaveCount(1)
        ->and($currentMedia->id)->toBe($initialMedia->id)
        ->and($currentMedia->file_name)->toBe($initialMedia->file_name);
});

it('seeds each random demo image once and never the image a fixture reserves', function (): void {
    $names = ['fish', 'cats', 'dogs', 'owls', 'eagles', 'sharks', 'mammals', 'falcon', 'tench', 'snakes', 'poodle', 'iguana'];
    useNamedDemoImages([...$names, CreateFoundationShowcaseMediaAction::Image]);
    Queue::fake();
    Storage::fake('public');
    config()->set('media-library.disk_name', 'public');
    config()->set('media-library.conversions_disk', 'public');

    $demoCreator = new DemoCreator;
    $language = Language::factory()->default()->create();
    $site = Site::factory()->language($language)->default()->withTranslations($language)->create();

    $fileNames = [];

    foreach (range(1, count($names)) as $index) {
        $page = $demoCreator->createPage(['name' => ['en' => 'Random ' . $index], 'title' => ['en' => 'Random ' . $index]], $site, $site->languages, null, null, null, false);
        assert($page instanceof Page);
        $demoCreator->createMedia($page, 'no-such-demo-image-' . $index);
        $fileNames[] = $page->refresh()->getFirstMedia(MediaCollectionEnum::Image->value)?->file_name;
    }

    expect($fileNames)->each->not->toBeNull()
        ->and(array_unique($fileNames))->toHaveCount(count($names))
        ->and($fileNames)->not->toContain(CreateFoundationShowcaseMediaAction::Image . '.jpg');
});

it('gives every seeded demo image alt text and the credit of its maker in each language', function (): void {
    useNamedDemoImages(['owls']);
    Queue::fake();
    Storage::fake('public');
    config()->set('media-library.disk_name', 'public');
    config()->set('media-library.conversions_disk', 'public');

    $demoCreator = new DemoCreator;
    $english = Language::factory()->default()->create();
    $french = Language::factory()->create(['code' => 'fr']);
    $site = Site::factory()->language($english)->default()->withTranslations($english)->create();

    $page = $demoCreator->createPage(['name' => ['en' => 'Owls'], 'title' => ['en' => 'Owls']], $site, $site->languages, null, null, null, false);
    assert($page instanceof Page);
    $demoCreator->createMedia($page, 'owls');

    $media = $page->refresh()->getFirstMedia(MediaCollectionEnum::Image->value);
    assert($media instanceof Media);

    $records = json_decode((string) file_get_contents(dirname(__DIR__, 3) . '/demo-assets.json'), true, flags: JSON_THROW_ON_ERROR);
    $maker = data_get(collect((array) data_get($records, 'assets'))->firstWhere('file', 'demo/img/owls.jpg'), 'provenance.maker');
    expect($maker)->toBeString()->not->toBeEmpty();

    foreach ([$english, $french] as $language) {
        expect($media->getAltText($language))->toBe(DemoMediaMetadata::altFor('owls.jpg'))
            ->and($media->getCredit($language))->toBe($maker);
    }
});

it('bundles each photograph once, with alt text of its own', function (): void {
    $photographs = File::glob(dirname(__DIR__, 3) . '/demo/img/*.jpg');
    $altTexts = array_map(fn (string $path): string => DemoMediaMetadata::altFor(basename($path)), $photographs);

    expect($photographs)->not->toBeEmpty()
        ->and(array_unique(array_map(md5_file(...), $photographs)))->toHaveCount(count($photographs))
        ->and(array_unique($altTexts))->toHaveCount(count($photographs))
        ->and(array_filter($altTexts, fn (string $alt): bool => str_starts_with($alt, 'Demo photograph: ')))->toBe([]);
});

it("still knows a picture as the demo's own once the package no longer brings it", function (string $fileName, bool $expected): void {
    Storage::fake('public');
    config()->set('media-library.disk_name', 'public');

    $language = Language::factory()->default()->create();
    $site = Site::factory()->language($language)->default()->withTranslations($language)->create();
    $page = (new DemoCreator)->createPage(['name' => ['en' => 'Prices'], 'title' => ['en' => 'Prices']], $site, $site->languages, null, null, null, false);
    assert($page instanceof Page);

    $media = $page->addMedia(UploadedFile::fake()->image($fileName))->toMediaCollection(MediaCollectionEnum::Image->value);
    assert($media instanceof Media);

    expect(DemoMediaMetadata::isTheDemos($media))->toBe($expected);
})->with([
    'a picture of an earlier demo' => ['poodle.jpg', true],
    'a picture the demo still brings' => ['owls.jpg', true],
    'a picture somebody added' => ['our-desks.jpg', false],
]);

it('skips media creation for unsaved models', function (): void {
    useTinyDemoResources();
    Queue::fake();
    Storage::fake('public');

    config()->set('media-library.disk_name', 'public');
    config()->set('media-library.conversions_disk', 'public');

    $demoCreator = new DemoCreator;
    $page = Page::factory()->make();

    $demoCreator->createMedia($page, 'home');

    expect($page->getMedia(MediaCollectionEnum::Image->value))->toHaveCount(0);
});

it('skips media creation for stale deleted models', function (): void {
    useTinyDemoResources();
    Queue::fake();
    Storage::fake('public');

    config()->set('media-library.disk_name', 'public');
    config()->set('media-library.conversions_disk', 'public');

    $demoCreator = new DemoCreator;

    $language = Language::factory()->default()->create();
    $site = Site::factory()->language($language)->default()->withTranslations($language)->create();

    $page = $demoCreator->createPage([
        'name' => ['en' => 'Stale Media'],
        'title' => ['en' => 'Stale Media'],
    ], $site, $site->languages, null, null, null, false);
    assert($page instanceof Page);

    DB::table('pages')->where('id', $page->getKey())->delete();

    $demoCreator->createMedia($page, 'home');

    expect($page->getMedia(MediaCollectionEnum::Image->value))->toHaveCount(0);
});

it('skips media creation for trashed models', function (): void {
    useTinyDemoResources();
    Queue::fake();
    Storage::fake('public');

    config()->set('media-library.disk_name', 'public');
    config()->set('media-library.conversions_disk', 'public');

    $demoCreator = new DemoCreator;

    $language = Language::factory()->default()->create();
    $site = Site::factory()->language($language)->default()->withTranslations($language)->create();

    $page = $demoCreator->createPage([
        'name' => ['en' => 'Trashed Media'],
        'title' => ['en' => 'Trashed Media'],
    ], $site, $site->languages, null, null, null, false);
    assert($page instanceof Page);

    $page->delete();

    $demoCreator->createMedia($page, 'home');

    expect($page->getMedia(MediaCollectionEnum::Image->value))->toHaveCount(0);
});

it('generates image conversions when creating demo media', function (): void {
    useTinyDemoResources();
    restoreRealQueue();
    Storage::fake('public');

    config()->set('media-library.disk_name', 'public');
    config()->set('media-library.conversions_disk', 'public');

    $demoCreator = new DemoCreator;

    $language = Language::factory()->default()->create();
    $site = Site::factory()->language($language)->default()->withTranslations($language)->create();

    $page = $demoCreator->createPage([
        'name' => ['en' => 'Conversions'],
        'title' => ['en' => 'Conversions'],
    ], $site, $site->languages, null, null, null, false);
    assert($page instanceof Page);

    $imageName = $demoCreator->getRandomDemoImage(DemoCreator::getDemoResourcePath('img'));
    $demoCreator->createMedia($page, $imageName);

    $media = $page->refresh()->getFirstMedia(MediaCollectionEnum::Image->value);
    assert($media !== null);

    expect(array_keys(MediaConversionEnum::defaultDimensionsByConversionValue()))
        ->toBe(MediaConversionEnum::values());

    foreach (MediaConversionEnum::cases() as $conversion) {
        expect((bool) ($media->generated_conversions[$conversion->value] ?? false))->toBeTrue();

        Storage::disk('public')->assertExists($media->getPathRelativeToRoot($conversion->value));
    }
});

function useTinyDemoResources(): void
{
    $demoDirectory = sys_get_temp_dir() . '/capell-demo-kit-resources-' . uniqid();
    $imageDirectory = $demoDirectory . '/img';
    $videoDirectory = $demoDirectory . '/video';

    File::ensureDirectoryExists($imageDirectory);
    File::ensureDirectoryExists($videoDirectory);

    $image = imagecreatetruecolor(32, 32);
    assert($image instanceof GdImage);

    $background = imagecolorallocate($image, 34, 139, 230);
    assert(is_int($background));

    imagefilledrectangle($image, 0, 0, 31, 31, $background);

    foreach (['home', 'fallback', 'existing-media', 'conversions'] as $imageName) {
        imagejpeg($image, $imageDirectory . '/' . $imageName . '.jpg', 85);
    }

    File::put($videoDirectory . '/SampleVideo_1280x720_1mb.mp4', 'video');

    test()->beforeApplicationDestroyed(function () use ($demoDirectory): void {
        File::deleteDirectory($demoDirectory);
    });

    app()->instance(DemoResourceResolver::class, new readonly class($demoDirectory)
    {
        public function __construct(private string $demoDirectory) {}

        public function resolve(?string $folder): string
        {
            return $this->demoDirectory . ($folder === null || $folder === '' ? '' : '/' . ltrim($folder, '/'));
        }
    });
}

function restoreRealQueue(): void
{
    if (! Queue::isFake()) {
        return;
    }

    Queue::swap(Queue::getFacadeRoot()->queue);
}

it('gives the home page a real description instead of its generic welcome line', function (): void {
    $language = Language::factory()->default()->create();
    $site = Site::factory()->language($language)->default()->withTranslations($language)->create();
    $home = Page::factory()->site($site)->home()->withTranslations($language, ['title' => 'Home', 'content' => '<p>Welcome to Demo</p>'])->create();

    (new DemoCreator)->setupSite($site);

    $translation = $home->translations()->where('language_id', $language->id)->firstOrFail();

    expect($translation->meta_description)->not->toBe('Welcome to Demo')
        ->and($translation->meta_description)->not->toBe('');
});

it('keeps an authored home page description when the demo site is set up again', function (): void {
    $language = Language::factory()->default()->create();
    $site = Site::factory()->language($language)->default()->withTranslations($language)->create();
    $home = Page::factory()->site($site)->home()->withTranslations($language, ['title' => 'Home', 'content' => '<p>Welcome to Demo</p>', 'meta' => ['description' => 'Written by an editor.']])->create();

    (new DemoCreator)->setupSite($site);

    expect($home->translations()->where('language_id', $language->id)->firstOrFail()->meta_description)->toBe('Written by an editor.');
});

it('replaces the description Core seeds on a new home page with the demo description', function (): void {
    $language = Language::factory()->default()->create();
    $site = Site::factory()->language($language)->default()->withTranslations($language)->create(['name' => 'demo']);
    $coreDefault = 'Welcome to Demo. Find out what we do.';
    Lang::addLines(['generic.home_meta_description' => 'Welcome to :site. Find out what we do.'], 'en', 'capell');
    $home = Page::factory()->site($site)->home()->withTranslations($language, ['title' => 'Demo', 'content' => '<p>Welcome to Demo</p>', 'meta' => ['description' => $coreDefault]])->create();

    (new DemoCreator)->setupSite($site);

    expect($home->translations()->where('language_id', $language->id)->firstOrFail()->meta_description)
        ->not->toBe($coreDefault)
        ->not->toBe('');
});

/**
 * @param  list<string>  $names
 */
function useNamedDemoImages(array $names): void
{
    $demoDirectory = sys_get_temp_dir() . '/capell-demo-kit-named-' . uniqid();
    $imageDirectory = $demoDirectory . '/img';
    File::ensureDirectoryExists($imageDirectory);
    File::ensureDirectoryExists($demoDirectory . '/video');

    $image = imagecreatetruecolor(16, 16);
    assert($image instanceof GdImage);

    foreach ($names as $name) {
        imagejpeg($image, $imageDirectory . '/' . $name . '.jpg', 85);
    }

    test()->beforeApplicationDestroyed(function () use ($demoDirectory): void {
        File::deleteDirectory($demoDirectory);
    });

    app()->instance(DemoResourceResolver::class, new readonly class($demoDirectory)
    {
        public function __construct(private string $demoDirectory) {}

        public function resolve(?string $folder): string
        {
            return $this->demoDirectory . ($folder === null || $folder === '' ? '' : '/' . ltrim($folder, '/'));
        }
    });
}
