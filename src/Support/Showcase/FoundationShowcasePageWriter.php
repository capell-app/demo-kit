<?php

declare(strict_types=1);

namespace Capell\DemoKit\Support\Showcase;

use Capell\Core\Actions\SetupPageUrlsAction;
use Capell\Core\Enums\LayoutEnum;
use Capell\Core\Enums\PageTypeEnum;
use Capell\Core\Models\Language;
use Capell\Core\Models\Layout;
use Capell\Core\Models\Page;
use Capell\Core\Models\Site;
use Capell\Core\Support\Creator\PageCreator;
use Capell\DemoKit\Support\DemoPageCare;
use Capell\LayoutBuilder\Support\Creator\KeptRecords;
use Closure;

/**
 * Writes one idempotent Foundation showcase page, keyed by its `demo_fixture` marker,
 * so each editor and phone-width capture pair can be reproduced from a local install.
 */
final class FoundationShowcasePageWriter
{
    /** One in the bin counts too: somebody put it there. */
    public function find(Site $site, string $fixture): ?Page
    {
        $pages = Page::query()
            ->withTrashed()
            ->where('site_id', $site->getKey())
            ->where('meta->demo_fixture', $fixture)
            ->oldest('id')
            ->get();

        return $pages->first(static fn (Page $page): bool => ! $page->trashed()) ?? $pages->first();
    }

    /**
     * Makes the page, or leaves it out when somebody has a page of that name in its place or something else has its address.
     * The command that runs says so.
     *
     * @param  array<string, mixed>  $data
     */
    public function make(Site $site, string $name, array $data): ?Page
    {
        // The creator would find that page by its name and write over it.
        $theirs = Page::query()
            ->where('site_id', $site->getKey())
            ->where('parent_id', $data['parent_id'] ?? null)
            ->where('name', $name)
            ->first();

        if ($theirs instanceof Page) {
            KeptRecords::note($theirs);

            return null;
        }

        return DemoPageCare::orLeaveOut($name, static function () use ($site, $name, $data): Page {
            /** @var Page $page */
            $page = resolve(PageCreator::class)->createPage([...$data, 'name' => $name], $site, $site->languages);

            SetupPageUrlsAction::run($page);

            return $page->refresh();
        });
    }

    /**
     * @param  Closure(Language): array{title: string, summary: string, heading: string, body: string}  $copy
     */
    public function write(
        Site $site,
        string $fixture,
        string $slug,
        string $name,
        Closure $copy,
        ?Layout $layout = null,
        ?Page $parent = null,
    ): ?Page {
        $existing = $this->find($site, $fixture);

        if ($existing instanceof Page) {
            return $existing;
        }

        $layout ??= Layout::query()->firstWhere('key', LayoutEnum::Default);
        $languages = $site->languages;

        if (! $layout instanceof Layout || $languages->isEmpty()) {
            return null;
        }

        $translations = [];

        foreach ($languages as $language) {
            $translations[(string) $language->code] = $this->translation($copy($language), $slug, $fixture);
        }

        return $this->make($site, $name, [
            'layout_id' => $layout->getKey(),
            'type_key' => PageTypeEnum::Default,
            'parent_id' => $parent?->getKey(),
            'visible_from' => now()->subDay()->format('Y-m-d'),
            'meta' => ['demo_fixture' => $fixture],
            'translations' => $translations,
        ]);
    }

    /**
     * @param  array{title: string, summary: string, heading: string, body: string}  $copy
     * @return array<string, mixed>
     */
    private function translation(array $copy, string $slug, string $fixture): array
    {
        return [
            'title' => $copy['title'],
            'summary' => $copy['summary'],
            'content' => '<p>' . e($copy['summary']) . '</p>'
                . '<h2>' . e($copy['heading']) . '</h2>'
                . '<p>' . e($copy['body']) . '</p>',
            'meta' => [
                'slug' => $slug,
                'description' => $copy['summary'],
                'label' => $copy['title'],
                'demo_fixture' => $fixture,
            ],
        ];
    }
}
