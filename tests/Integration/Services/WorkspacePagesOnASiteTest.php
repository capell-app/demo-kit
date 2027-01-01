<?php

declare(strict_types=1);

use Capell\Core\Enums\MediaCollectionEnum;
use Capell\Core\Models\Language;
use Capell\Core\Models\Page;
use Capell\Core\Models\Site;
use Capell\Core\Models\Translation;
use Capell\Core\Support\Creator\BlueprintCreator;
use Capell\Core\Support\Creator\PageCreator;
use Capell\DemoKit\Support\Creator\DemoCreator;
use Capell\DemoKit\Support\HomepageDemoImages;
use Capell\DemoKit\Support\WorkspaceDemoPages;
use Capell\LayoutBuilder\Actions\InstallPackageAction as LayoutBuilderInstallPackageAction;
use Capell\LayoutBuilder\Models\Widget;
use Capell\LayoutBuilder\Models\WidgetAsset;
use Capell\LayoutBuilder\Support\Creator\TypeCreator;
use Illuminate\Support\Facades\Storage;

function workspaceSite(): Site
{
    LayoutBuilderInstallPackageAction::run();
    resolve(BlueprintCreator::class)->createPageTypes();
    resolve(TypeCreator::class)->createWidgetTypes();

    $language = Language::factory()->english()->create();
    $site = Site::factory()->default()->language($language)->withTranslations($language, ['title' => 'BBQ club'])->create(['name' => 'BBQ club']);
    resolve(PageCreator::class)->createHomePage($site, $site->languages);

    return $site->refresh();
}

it('shows a visitor the words of the page, and nothing of how it is stored', function (string $name): void {
    // Catches: the page of a real site showing "Demo page asset: Pricing: pricing-pricing-matrix" in place of its
    // prices, and a contact page without an address because its section was stored for another area.
    $site = workspaceSite();
    $page = (new DemoCreator)->createPage(['name' => ['en' => $name]], $site, $site->languages, createMedia: false);
    $section = WorkspaceDemoPages::section($name);
    assert($page instanceof Page && is_array($section));

    $html = $this->get($page->refresh()->pageUrl()->firstOrFail()->full_url)->assertOk()->getContent();

    expect(substr_count((string) $html, e($section['title'])))->toBe(1)
        ->and($html)->toContain('capell-demo-page--' . str($name)->slug())
        ->not->toContain('Demo page asset')
        ->not->toContain('demo_kit_seed');
    expect(substr_count((string) $html, '<h1'))->toBe(1);
})->with(['Pricing', 'Contact', WorkspaceDemoPages::GOOD_TO_KNOW]);

it('shows a visitor every sentence that the page stores', function (string $name): void {
    // Catches: words an editor finds in the page and no visitor ever sees, as Contact had.
    $site = workspaceSite();
    $page = (new DemoCreator)->createPage(['name' => ['en' => $name]], $site, $site->languages, createMedia: false);
    assert($page instanceof Page);

    $html = (string) $this->get($page->refresh()->pageUrl()->firstOrFail()->full_url)->assertOk()->getContent();
    $stored = $page->translations()->firstOrFail()->content;
    assert(is_string($stored));
    // The head repeats the words for search engines, so only what stands on the page counts.
    $shown = html_entity_decode(strip_tags((string) preg_replace('#<(script|style)\b.*?</\1>#s', '', (string) strstr($html, '<body'))));

    foreach (WorkspaceDemoPages::paragraphs($name) as $paragraph) {
        expect($stored)->toContain(e($paragraph))->and($shown)->toContain($paragraph);
    }
})->with(['Pricing', 'Contact', WorkspaceDemoPages::GOOD_TO_KNOW]);

it('shows the text that somebody wrote on the contact page, and leaves out the text a demo stored there', function (string $text, bool $isShown): void {
    // Catches: an editor changes the text of the Contact page, and no visitor ever sees it.
    $site = workspaceSite();
    $page = (new DemoCreator)->createPage(['name' => ['en' => 'Contact']], $site, $site->languages, createMedia: false);
    assert($page instanceof Page);
    $page->translations()->firstOrFail()->update(['content' => $text]);

    $html = (string) $this->get($page->refresh()->pageUrl()->firstOrFail()->full_url)->assertOk()->getContent();
    $body = (string) strstr($html, '<body');

    expect(str_contains($body, $text))->toBe($isShown)
        ->and(substr_count($body, 'Come and see us'))->toBe(1);
})->with([
    "somebody's own text" => ['<p>We are closed for the first week of January.</p>', true],
    "the demo's text with a word added" => ['<p>Come and have a good look round, or send us a message.</p>', true],
    "the demo's text" => ['<p>Come and have a look round, or send us a message.</p>', false],
    'the text of a demo in German' => ['<p>Capell-Demoinhalte zeigen reale <strong>Veröffentlichungsbereiche</strong>: wiederverwendbare Abschnitte, strukturierte Zusammenfassungen, Layout-Widgete und redaktionelle Abläufe.</p>', false],
]);

it('shows the words of a contact page that an earlier demo made, without the button to the form that is gone', function (): void {
    // Catches: an empty contact page. The earlier demo stored the section for "main", while its layout has the widget in "contact-copy".
    $site = workspaceSite();
    $page = (new DemoCreator)->createPage(['name' => ['en' => 'Contact']], $site, $site->languages, createMedia: false);
    $section = WorkspaceDemoPages::section('Contact');
    assert($page instanceof Page && is_array($section));

    $layout = $page->refresh()->layout()->firstOrFail();
    $containers = (array) $layout->containers;
    $widgets = array_filter((array) data_get($containers, 'main.widgets'), is_array(...));
    $isCopy = static fn (array $widget): bool => ($widget['widget_key'] ?? null) === 'demo-page-content';
    $copy = array_values(array_filter($widgets, $isCopy));
    $main = (array) $containers['main'];
    $containers['main'] = [...$main, 'widgets' => array_values(array_filter($widgets, static fn (array $widget): bool => ! $isCopy($widget)))];
    $containers['contact-copy'] = [...$main, 'widgets' => $copy];
    $layout->update(['containers' => $containers]);
    // Saving a layout takes the section along to the new area, so it is put back where the earlier demo stored it.
    $stored = WidgetAsset::query()->where('pageable_id', $page->id)->sole();
    $stored->update(['container' => 'main', 'meta' => [...(array) $stored->meta, 'cta' => ['label' => 'Write to us', 'href' => '#contact-static-form-title']]]);

    $html = (string) $this->get($page->refresh()->pageUrl()->firstOrFail()->full_url)->assertOk()->getContent();

    expect($copy)->toHaveCount(1)
        ->and(substr_count($html, e($section['title'])))->toBe(1)
        ->and($html)->not->toContain('#contact-static-form-title');
});

it("stores a page's section for the area in which the page shows it", function (string $name): void {
    $site = workspaceSite();
    $page = (new DemoCreator)->createPage(['name' => ['en' => $name]], $site, $site->languages, createMedia: false);
    assert($page instanceof Page);
    $area = WidgetAsset::query()->where('pageable_id', $page->id)->sole()->container;

    expect(data_get($page->refresh()->layout?->containers, $area . '.widgets.*.widget_key'))->toContain('demo-page-content');
})->with(['Pricing', 'Contact', WorkspaceDemoPages::GOOD_TO_KNOW, 'Services', 'Team', 'Getting Here']);

it('gives a page the photograph that belongs to its words, and leaves out a sample picture elsewhere', function (): void {
    // Catches: a vase beside the text about meeting rooms, and a picture that says nothing to somebody who cannot see it.
    Storage::fake('public');
    config()->set('media-library.disk_name', 'public');
    config()->set('media-library.conversions_disk', 'public');

    $site = workspaceSite();
    $page = (new DemoCreator)->createPage(['name' => ['en' => 'Meeting Rooms']], $site, $site->languages);
    assert($page instanceof Page);
    $photograph = $page->refresh()->getMedia(MediaCollectionEnum::Image->value)->sole();

    expect('/' . $photograph->file_name)->toBe(strrchr((string) HomepageDemoImages::path('room'), '/'))
        ->and(data_get(Translation::query()->whereMorphedTo('translatable', $photograph)->sole()->meta, 'alt'))->toBe(HomepageDemoImages::picture('room')['alt'] ?? null);
});

it('gives a site in another language a telephone number that nobody has, and no English line under its titles', function (string $code): void {
    // Catches: a telephone number in Paris, Berlin, Milan or Madrid that may be somebody's, at the foot of every page.
    $site = workspaceSite();
    $language = Language::factory()->create(['code' => $code]);
    $languages = Language::query()->whereKey($language->id)->get();
    $creator = new DemoCreator;
    $creator->setupSite($site, $languages);

    $page = $creator->createPage(['name' => ['en' => 'Pricing']], $site, $languages, createMedia: false);
    assert($page instanceof Page);

    // Ofcom keeps 01632 960000 to 960999 free for invented places.
    expect(data_get($site->translations()->where('language_id', $language->id)->sole()->meta, 'phone'))->toMatch('/^\\+44 1632 960\\d{3}$/')
        ->and(data_get($page->translations()->sole()->meta, 'summary'))->toBeNull();
})->with(['fr', 'de', 'it', 'es']);

it('writes dark words on the light opening of a page', function (): void {
    $site = workspaceSite();
    (new DemoCreator)->createPage(['name' => ['en' => 'Pricing']], $site, $site->languages, createMedia: false);

    expect(Widget::query()->where('key', 'demo-page-hero')->sole()->getMeta('color'))->toBe('light');
});

it('gives the footer the same telephone and email as the contact page, and keeps the name as it was typed', function (): void {
    $site = workspaceSite();
    (new DemoCreator)->setupSite($site);

    expect($site->refresh()->meta)->toMatchArray([
        'phone' => WorkspaceDemoPages::PHONE,
        'email' => WorkspaceDemoPages::EMAIL,
        'business_name' => 'BBQ club Ltd',
        'social_links' => [],
    ])->and($site->translations()->firstOrFail()->title)->toBe('BBQ club');
});
