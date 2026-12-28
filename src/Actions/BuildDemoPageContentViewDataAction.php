<?php

declare(strict_types=1);

namespace Capell\DemoKit\Actions;

use Capell\Core\Contracts\Pageable;
use Capell\DemoKit\Data\DemoPageContentViewData;
use Capell\DemoKit\Support\DemoPageContentAssetSections;
use Capell\DemoKit\Support\WorkspaceDemoPages;
use Capell\Frontend\Facades\Frontend;
use Capell\LayoutBuilder\Models\Widget;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;
use Lorisleiva\Actions\Concerns\AsFake;
use Lorisleiva\Actions\Concerns\AsObject;

final class BuildDemoPageContentViewDataAction
{
    use AsFake;
    use AsObject;

    /**
     * @param  array<string, mixed>  $widgetData
     */
    public function handle(?Pageable $pageRecord, Widget $widget, string $containerKey, array $widgetData): DemoPageContentViewData
    {
        $resolvedPageRecord = $pageRecord ?? Frontend::page();
        $pageRecord = $resolvedPageRecord instanceof Pageable ? $resolvedPageRecord : null;

        $pageName = match (Str::lower((string) ($pageRecord->name ?? ''))) {
            'faq' => 'FAQ',
            'home, buildings and architecture' => 'Home, Buildings and Architecture',
            'platform architecture' => 'Platform Architecture',
            default => (string) ($pageRecord->name ?? ''),
        };
        $pageMeta = $pageRecord instanceof Model && is_array($pageRecord->getAttribute('meta'))
            ? $pageRecord->getAttribute('meta')
            : [];
        $pageTranslation = $pageRecord instanceof Model && $pageRecord->relationLoaded('translation')
            ? $pageRecord->getRelation('translation')
            : null;
        $pageType = $pageRecord instanceof Model && $pageRecord->relationLoaded('blueprint')
            ? $pageRecord->getRelation('blueprint')
            : null;
        $occurrence = (int) ($widgetData['occurrence'] ?? 1);
        $sections = resolve(DemoPageContentAssetSections::class);
        $assetSections = $sections->resolve($widget, $pageRecord, $containerKey, $occurrence);

        // The contact layout of an earlier demo holds this widget in an area of its own, while the section of the page
        // is stored for the main area. The fixed words that the view showed there are now the demo's own section.
        $isEarlierContactPage = $pageName === 'Contact' && $containerKey !== 'main';
        $assetSections = $assetSections ?: $sections->withoutStorage($pageName, evenWhereStored: $isEarlierContactPage);
        // An earlier demo's button led to the fixed form in the view, which is gone too.
        $assetSections = array_map(
            static fn (array $section): array => data_get($section, 'cta.href') === '#contact-static-form-title' ? [...$section, 'cta' => []] : $section,
            $assetSections,
        );

        $content = $pageTranslation instanceof Model && is_string($pageTranslation->getAttribute('content'))
            ? $pageTranslation->getAttribute('content')
            : null;

        // The section of the demo's contact page says what its own text says. What somebody wrote there is shown.
        if ($pageName === 'Contact' && $content !== null && WorkspaceDemoPages::wroteContactText($content)) {
            $content = null;
        }

        return new DemoPageContentViewData(
            pageName: $pageName,
            pageSlug: Str::slug($pageName),
            pageMeta: $pageMeta,
            hasVisibleHero: ($pageMeta['show_hero'] ?? true) !== false,
            content: $content,
            contentStructure: $pageType instanceof Model && is_string($pageType->getAttribute('content_structure'))
                ? $pageType->getAttribute('content_structure')
                : null,
            occurrence: $occurrence,
            assetSections: $assetSections,
            hasAssetSections: $pageName !== 'Blog' && $assetSections !== [],
            isContactPage: $pageName === 'Contact',
        );
    }
}
