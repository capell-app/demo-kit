<?php

declare(strict_types=1);

namespace Capell\DemoKit\Support\Creator;

use Capell\Core\Actions\CreateSiteAction;
use Capell\Core\Actions\SetupPageUrlsAction;
use Capell\Core\Contracts\Pageable;
use Capell\Core\Contracts\PageCreatable;
use Capell\Core\Exceptions\PageUrlCollisionException;
use Capell\Core\Facades\CapellCore;
use Capell\Core\Models\Blueprint;
use Capell\Core\Models\Language;
use Capell\Core\Models\Layout;
use Capell\Core\Models\Page;
use Capell\Core\Models\Site;
use Capell\Core\Support\Creator\PageCreator;
use Capell\DemoKit\Actions\DummyContentGeneratorAction;
use Capell\DemoKit\Actions\IsSiteMadeByDemoAction;
use Capell\DemoKit\Actions\WriteDemoPageAction;
use Capell\DemoKit\Support\DemoContentPool;
use Capell\DemoKit\Support\DemoPageCare;
use Capell\DemoKit\Support\WorkspaceDemoPages;
use Capell\LayoutBuilder\Models\Widget;
use Capell\LayoutBuilder\Support\Creator\InstalledRecord;
use Capell\LayoutBuilder\Support\Creator\KeptRecords;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Support\Traits\Macroable;
use InvalidArgumentException;
use Spatie\MediaLibrary\HasMedia;

class DemoCreator extends ApDemoWidgetCreator
{
    use Macroable;

    public function __construct(
        protected ?string $url = null,
        protected ?Model $author = null,
    ) {
        if (in_array($this->url, [null, '', '0'], true)) {
            $this->url = config('app.url');
        }

        $this->languageModel = Language::class;
        $this->layoutModel = Layout::class;
        $this->pageModel = Page::class;
        $this->siteModel = Site::class;
        $this->typeModel = Blueprint::class;
        $this->widgetModel = Widget::class;
        $contentModel = CapellCore::hasAsset('Section')
            ? CapellCore::getAsset('Section')->model
            : Page::class;

        throw_unless(
            is_subclass_of($contentModel, Model::class) && is_subclass_of($contentModel, HasMedia::class),
            InvalidArgumentException::class,
            'Demo content model must be an Eloquent media model.',
        );

        /** @var class-string<Model&HasMedia> $contentModel */
        $this->contentModel = $contentModel;
    }

    /**
     * @param  Collection<int, Language>|null  $languages
     */
    public function setupSite(Site $site, ?Collection $languages = null): void
    {
        $languages ??= Language::query()
            ->whereKey($site->languages->modelKeys())
            ->get();

        // A name with a capital in it is written as its owner writes it.
        $title = Str::lower($site->name) === $site->name ? Str::title($site->name) : $site->name;
        $defaultLanguage = $languages->first(fn (Language $language): bool => $language->default)
            ?? $languages->first();
        $defaultSiteMeta = $this->localizedSiteMeta(
            $defaultLanguage instanceof Language ? (string) $defaultLanguage->code : 'en',
            $title,
        );

        // The words of a site are its owner's: only what the site does not have yet is filled in.
        $site->update(['meta' => ($site->meta ?? []) + [
            'brand_color' => null,
            'contact_page_id' => null,
            'favicon' => null,
            'icon' => null,
            'meta_schema' => [],
            'twitter' => null,
            'business_name' => $defaultSiteMeta['business_name'],
            'email' => WorkspaceDemoPages::EMAIL,
            'phone' => $defaultSiteMeta['phone'],
            'footer_content' => $defaultSiteMeta['footer_content'],
            'social_links' => [],
        ]]);

        foreach ($languages as $language) {
            $localizedMeta = $this->localizedSiteMeta((string) $language->code, $title);

            $translation = $site->translations()->firstOrNew(['language_id' => $language->id]);
            $words = $translation->meta ?? [];

            $isFirstRun = ! array_key_exists('business_name', $words);

            // Core gives a new site its plain name and this line; nobody wrote those.
            if ($isFirstRun && ($words['footer_copy'] ?? null) === CreateSiteAction::FOOTER_LINE) {
                unset($words['footer_copy']);
            }

            $translation->forceFill([
                'title' => blank($translation->title) || ($isFirstRun && $translation->title === $site->name) ? $title : $translation->title,
                'meta' => $words + [
                    'title_after_text' => null,
                    'business_name' => $localizedMeta['business_name'],
                    'description' => $localizedMeta['description'],
                    'footer_content' => $localizedMeta['footer_content'],
                    'footer_copy' => $localizedMeta['footer_copy'],
                    'label' => null,
                    'phone' => $localizedMeta['phone'],
                    'ai_discovery' => [
                        'llms_txt_enabled' => false,
                        'llms_full_txt_enabled' => false,
                        'markdown_pages_enabled' => false,
                        'accept_markdown_enabled' => false,
                        'default_include_pages' => false,
                        'status' => null,
                        'default_section' => null,
                        'max_full_txt_pages' => null,
                        'max_full_txt_bytes' => null,
                        'cache_ttl_seconds' => null,
                        'intro_markdown' => null,
                    ],
                ],
            ])->save();

            $this->seedHomeDescription($site, $language, $localizedMeta['description'], $title);

            $path = '';
            if (! $language->default) {
                $path .= '/' . $language->code;
            }

            if (! $site->default) {
                $path .= '/' . Str::slug($site->name);
            }

            $site->siteDomains()->firstOrCreate([
                'language_id' => $language->id,
            ], [
                'domain' => null,
                'scheme' => null,
                'path' => $path !== '' && $path !== '0' ? $path : null,
                'default' => $site->siteDomains()->doesntExist(),
            ]);
        }
    }

    /**
     * @param  array<array-key, mixed>  $languages
     */
    public function createDefaultLanguages(?array $languages = null): void
    {
        foreach (resolve(DemoContentPool::class)->languages() as $item) {
            if (is_array($languages) && ! in_array($item['code'], $languages, true)) {
                continue;
            }

            $language = $this->languageModel::query()->where('code', $item['code'])->first();

            if ($language !== null) {
                $language->update([
                    'name' => $item['name'],
                    'locale' => $item['locale'],
                    'flag' => $item['flag'],
                    'meta' => [
                        'color' => $item['color'],
                    ],
                ]);

                continue;
            }

            $this->languageModel::query()->create([
                'name' => $item['name'],
                'code' => $item['code'],
                'locale' => $item['locale'],
                'flag' => $item['flag'],
                'default' => $this->languageModel::query()->count() === 0,
                'meta' => [
                    'color' => $item['color'],
                ],
            ]);
        }
    }

    /**
     * @param  array<array-key, mixed>  $data
     * @param  Collection<int, Language>|null  $languages
     */
    public function createPage(
        array $data,
        Site $site,
        ?Collection $languages = null,
        ?Page $parent = null,
        ?Blueprint $type = null,
        ?Layout $layout = null,
        bool $createMedia = true,
        ?PageCreatable $pageCreator = null,
    ): Pageable {
        $languages ??= $site->languages;
        $pageCreator ??= new PageCreator;

        $names = is_array($data['name'] ?? null) ? $data['name'] : [];
        $name = $this->canonicalDemoPageName(Str::title($this->preferredTranslatedValue($names, $languages)));

        // Before the layout, which places the form.
        if ($name === 'Contact') {
            $this->ensureContactFormIntegration($site);
        }

        $layout ??= $this->layoutForDemoPage($name);

        $pageData = [
            'name' => $name,
            'user_id' => $this->author?->getKey(),
            'blueprint_id' => $type?->getKey(),
            'layout_id' => $layout?->getKey(),
            'meta' => $this->demoPageMeta($name),
            'translations' => [],
            'visible_from' => now()->subDays(random_int(0, 90))->format('Y-m-d'),
        ];

        if ($parent instanceof Pageable) {
            $pageData['parent_id'] = $parent->getKey();
        }

        $languages->each(function (Language $language) use (&$pageData, $name, $data): void {
            $localizedName = $data['name'][$language->code] ?? $name;
            $localizedName = is_string($localizedName) ? $localizedName : $name;

            $title = $this->canonicalDemoPageName(Str::title($localizedName));

            $slug = Str::slug($title);

            $desc_content = $this->demoPageContent($name, $language->code)
                ?? DummyContentGeneratorAction::run($language->code);

            $pageData['translations'][$language->code] = [
                'title' => $title,
                'content' => $desc_content,
                'summary' => $this->demoPageSummary($name, $language->code),
                'meta' => [
                    'description' => str($desc_content)->stripTags()->limit(160),
                    'hero' => $this->demoPageHeroContent($name, $desc_content),
                    'hero_title' => $title,
                    'keywords' => implode(',', array_slice(explode(' ', $title), 0, 10)),
                    'label' => $title,
                    'link_text' => $this->randomItem([
                        'Learn More',
                        'Read More',
                        'Get Started',
                        'More information',
                        'View the full notes',
                    ]),
                    'slug' => $slug,
                ],
            ];
        });

        return WriteDemoPageAction::run($pageData, $site, $languages, $pageCreator, $this->mayWriteDemoPage(...), function (Page $page) use ($name, $createMedia): void {
            if ($createMedia) {
                $picture = WorkspaceDemoPages::picture($name);
                $picture === null ? $this->createMedia($page, $name) : $this->createPhotograph($page, $picture);
                DemoPageCare::rememberPicture($page);
            }

            $this->syncDemoPageContentAssets($page, $name);
        });
    }

    /**
     * @param  Collection<int, Language>  $languages
     */
    public function refreshDemoPage(Page $page, Collection $languages, bool $refreshUrls = true): Page
    {
        $name = $this->canonicalDemoPageName($page->name);

        if (! $this->mayWriteDemoPage($page)) {
            return $page->refresh();
        }

        if ($name === 'Contact') {
            $site = $page->site;

            throw_unless($site instanceof Site, InvalidArgumentException::class, 'Unable to resolve a site for the contact demo page.');

            $this->ensureContactFormIntegration($site);
        }

        $layout = $this->layoutForDemoPage($name);

        if (! $layout instanceof Layout) {
            throw new InvalidArgumentException(sprintf('Unable to resolve a demo layout for [%s].', $name));
        }

        if (! $this->mayWriteDemoPage($page, ['layout_id' => $layout->getKey()])) {
            return $page->refresh();
        }

        try {
            // As one step: a page that stopped halfway would count as changed for good.
            DB::transaction(function () use ($page, $languages, $name, $layout, $refreshUrls): void {
                $page->forceFill([
                    'name' => $name,
                    'layout_id' => $layout->getKey(),
                    'meta' => $this->demoPageMeta($name),
                    'visible_from' => $page->visible_from ?? now()->subDay()->format('Y-m-d'),
                ])->save();

                $languages->each(function (Language $language) use ($page, $name): void {
                    $title = $this->canonicalDemoPageName(Str::title($name));
                    $content = $this->demoPageContent($name, $language->code)
                        ?? DummyContentGeneratorAction::run($language->code);

                    $translation = $page->translations()->firstOrNew(['language_id' => $language->getKey()]);
                    $translationPayload = [
                        'title' => $title,
                        'content' => $content,
                        'meta' => [
                            'description' => str($content)->stripTags()->limit(160),
                            'hero' => $this->demoPageHeroContent($name, $content),
                            'hero_title' => $title,
                            'keywords' => implode(',', array_slice(explode(' ', $title), 0, 10)),
                            'label' => $title,
                            'link_text' => 'Learn More',
                            'slug' => Str::slug($title),
                        ],
                    ];

                    if (Schema::hasColumn($translation->getTable(), 'summary')) {
                        $translationPayload['summary'] = $this->demoPageSummary($name, $language->code);
                    }

                    $translation->forceFill($translationPayload)->save();
                });

                InstalledRecord::record($page);

                if ($refreshUrls) {
                    SetupPageUrlsAction::run($page);
                }
            });
        } catch (PageUrlCollisionException $pageUrlCollisionException) {
            KeptRecords::noteTakenAddress($name, $pageUrlCollisionException->url);

            return $page->refresh();
        }

        $this->syncDemoPageContentAssets($page, $name);

        return $page->refresh();
    }

    /** Visitors see related sites in the footer, so only the sites of the demo are linked to each other. */
    public function setupRelatedSites(): void
    {
        $sites = $this->siteModel::with(['language', 'translations'])->get()
            ->filter(static fn (Site $site): bool => IsSiteMadeByDemoAction::run($site));
        $defaultSite = $this->siteModel::getDefault();

        throw_unless($defaultSite instanceof Site, InvalidArgumentException::class, 'Unable to resolve the default site for related site setup.');

        if (IsSiteMadeByDemoAction::run($defaultSite)) {
            $this->attachRelatedSites($defaultSite, $sites);
        }

        $sites->each(function (Site $site): void {
            $relatedSites = $this->findRelatedSites($site);

            $site->related()->attach($relatedSites)->save();
        });
    }

    /**
     * The home page falls back to its first words of content for the share and search description, which on a fresh
     * demo is the generic welcome line. An authored description is never replaced, but the one Core seeds on a new home
     * page is not authored, so it is replaced.
     */
    private function seedHomeDescription(Site $site, Language $language, string $description, string $title): void
    {
        $translation = $site->getHomePage($language)?->translations()->where('language_id', $language->id)->first();

        if ($translation === null) {
            return;
        }

        $meta = (array) $translation->meta;

        $current = $meta['description'] ?? null;
        $coreDefault = __('capell::generic.home_meta_description', ['site' => $title], (string) $language->code);

        if (is_string($current) && $current !== '' && $current !== $coreDefault) {
            return;
        }

        $translation->update(['meta' => [...$meta, 'description' => $description]]);
    }

    /**
     * @return array{business_name: string, description: string, footer_content: string, footer_copy: string, phone: string}
     */
    private function localizedSiteMeta(string $languageCode, string $title): array
    {
        return match ($languageCode) {
            'fr' => [
                'business_name' => $title . ' SARL',
                'description' => 'Des bureaux à la journée et des salles de réunion à l’heure, au centre d’Aldermere.',
                'footer_content' => '12 Mill Street, Aldermere. Ouvert du lundi au vendredi, de 8 h à 18 h.',
                'footer_copy' => sprintf('<p>&copy; :year %s. Un site d’exemple Capell.</p>', $title),
                'phone' => WorkspaceDemoPages::PHONE_FROM_ABROAD,
            ],
            'de' => [
                'business_name' => $title . ' GmbH',
                'description' => 'Schreibtische für einen Tag und Besprechungsräume für eine Stunde, mitten in Aldermere.',
                'footer_content' => '12 Mill Street, Aldermere. Geöffnet Montag bis Freitag, 8 bis 18 Uhr.',
                'footer_copy' => sprintf('<p>&copy; :year %s. Eine Capell-Beispielseite.</p>', $title),
                'phone' => WorkspaceDemoPages::PHONE_FROM_ABROAD,
            ],
            'it' => [
                'business_name' => $title . ' SRL',
                'description' => 'Scrivanie a giornata e sale riunioni a ore, nel centro di Aldermere.',
                'footer_content' => '12 Mill Street, Aldermere. Aperto dal lunedì al venerdì, dalle 8 alle 18.',
                'footer_copy' => sprintf('<p>&copy; :year %s. Un sito di esempio Capell.</p>', $title),
                'phone' => WorkspaceDemoPages::PHONE_FROM_ABROAD,
            ],
            'es' => [
                'business_name' => $title . ' SL',
                'description' => 'Mesas por días y salas de reuniones por horas, en el centro de Aldermere.',
                'footer_content' => '12 Mill Street, Aldermere. Abierto de lunes a viernes, de 8 a 18 h.',
                'footer_copy' => sprintf('<p>&copy; :year %s. Un sitio de ejemplo de Capell.</p>', $title),
                'phone' => WorkspaceDemoPages::PHONE_FROM_ABROAD,
            ],
            default => [
                'business_name' => $title . ' Ltd',
                'description' => 'Desks and meeting rooms to rent by the day or the hour, in the middle of Aldermere.',
                'footer_content' => '12 Mill Street, Aldermere. Open Monday to Friday, 8am to 6pm.',
                'footer_copy' => sprintf('<p>&copy; :year %s. A Capell sample site.</p>', $title),
                'phone' => WorkspaceDemoPages::PHONE,
            ],
        };
    }

    /**
     * @param  array<array-key, mixed>  $values
     * @param  Collection<int, Language>  $languages
     */
    private function preferredTranslatedValue(array $values, Collection $languages): string
    {
        foreach ($languages as $language) {
            $value = $values[$language->code] ?? null;

            if (is_string($value) && $value !== '') {
                return $value;
            }
        }

        $englishValue = $values['en'] ?? null;

        if (is_string($englishValue) && $englishValue !== '') {
            return $englishValue;
        }

        foreach ($values as $value) {
            if (is_string($value) && $value !== '') {
                return $value;
            }
        }

        throw new InvalidArgumentException('Demo page data must include at least one translated name.');
    }
}
