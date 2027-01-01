<?php

declare(strict_types=1);

namespace Capell\DemoKit\Support;

use Capell\Core\Contracts\Pageable;
use Capell\Core\Facades\CapellCore;
use Capell\LayoutBuilder\Models\Widget;
use Capell\LayoutBuilder\Models\WidgetAsset;
use Illuminate\Support\Collection;

final class DemoPageContentAssetSections
{
    /**
     * @return list<array<string, mixed>>
     */
    public function resolve(Widget $widget, ?Pageable $page, string $container, int $occurrence): array
    {
        if (! $page instanceof Pageable || ! $widget->relationLoaded('assets')) {
            return [];
        }

        return array_values($widget->assets
            ->filter(fn (mixed $asset): bool => $asset instanceof WidgetAsset)
            ->filter(fn (WidgetAsset $asset): bool => $this->belongsToPosition($asset, $page, $container, $occurrence))
            ->filter(fn (WidgetAsset $asset): bool => ($asset->meta['demo_kit_seed'] ?? false) === true)
            ->sortBy(fn (WidgetAsset $asset): int => (int) $asset->order)
            ->map(fn (WidgetAsset $asset): array => $this->normalize(is_array($asset->meta) ? $asset->meta : []))
            ->filter(fn (array $section): bool => $section !== [])
            ->values()
            ->all());
    }

    /**
     * The sections of a page on a site that cannot store them, because no package brings a section type.
     * With $evenWhereStored also on a site that can, where the page has none for the area that is drawn.
     *
     * @return list<array<string, mixed>>
     */
    public function withoutStorage(string $pageName, bool $evenWhereStored = false): array
    {
        $section = CapellCore::hasAsset('Section') && ! $evenWhereStored ? null : WorkspaceDemoPages::section($pageName);

        return $section === null ? [] : [$this->normalize($section)];
    }

    private function belongsToPosition(WidgetAsset $asset, Pageable $page, string $container, int $occurrence): bool
    {
        return $asset->pageable_type === $page->getMorphClass()
            && (string) $asset->pageable_id === (string) $page->getKey()
            && $asset->container === $container
            && (int) ($asset->occurrence ?? 1) === $occurrence;
    }

    /**
     * @param  array<array-key, mixed>  $meta
     * @return array<string, mixed>
     */
    private function normalize(array $meta): array
    {
        $variant = $this->stringValue($meta['variant'] ?? null);
        $title = $this->stringValue($meta['title'] ?? null);

        if ($variant === '' || $title === '') {
            return [];
        }

        return [
            'variant' => $variant,
            'layout' => $this->stringValue($meta['layout'] ?? $variant),
            'eyebrow' => $this->stringValue($meta['eyebrow'] ?? ''),
            'title' => $title,
            'intro' => $this->stringValue($meta['intro'] ?? ''),
            'items' => $this->items($meta['items'] ?? []),
            'metrics' => $this->items($meta['metrics'] ?? []),
            'steps_title' => $this->stringValue($meta['steps_title'] ?? ''),
            'steps' => $this->items($meta['steps'] ?? []),
            'image' => HomepageDemoImages::picture($this->stringValue($meta['image'] ?? '')),
            'filters' => $this->strings($meta['filters'] ?? []),
            'cta' => $this->link($meta['cta'] ?? []),
        ];
    }

    /** @return array<string, string> */
    private function link(mixed $link): array
    {
        $label = is_array($link) ? $this->stringValue($link['label'] ?? '') : '';
        $href = is_array($link) ? $this->stringValue($link['href'] ?? '') : '';

        return $label === '' || $href === '' ? [] : ['label' => $label, 'href' => DemoPageLinks::onThisSite($href)];
    }

    /**
     * @return list<array<string, string>>
     */
    private function items(mixed $items): array
    {
        if (! is_array($items)) {
            return [];
        }

        return array_values(new Collection($items)
            ->filter(fn (mixed $item): bool => is_array($item))
            ->map(fn (array $item): array => [
                'label' => $this->stringValue($item['label'] ?? ''),
                'title' => $this->stringValue($item['title'] ?? ''),
                'copy' => $this->stringValue($item['copy'] ?? ''),
                'value' => $this->stringValue($item['value'] ?? ''),
                'href' => $this->stringValue($item['href'] ?? ''),
            ])
            ->values()
            ->all());
    }

    /**
     * @return list<string>
     */
    private function strings(mixed $items): array
    {
        if (! is_array($items)) {
            return [];
        }

        return array_values(new Collection($items)
            ->map(fn (mixed $item): string => $this->stringValue($item))
            ->filter(fn (string $item): bool => $item !== '')
            ->values()
            ->all());
    }

    private function stringValue(mixed $value): string
    {
        if (is_scalar($value)) {
            return trim((string) $value);
        }

        return '';
    }
}
