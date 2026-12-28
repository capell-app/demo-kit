<?php

declare(strict_types=1);

namespace Capell\DemoKit\Actions;

use Capell\Core\Actions\SetupPageUrlsAction;
use Capell\Core\Exceptions\PageUrlCollisionException;
use Capell\Core\Models\Language;
use Capell\Core\Models\Page;
use Capell\Core\Models\PageUrl;
use Capell\Core\Models\Site;
use Capell\DemoKit\Support\Creator\DemoCreator;
use Capell\DemoKit\Support\WorkspaceDemoPages;
use Capell\LayoutBuilder\Support\Creator\InstalledRecord;
use Capell\LayoutBuilder\Support\Creator\KeptRecords;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Collection;
use InvalidArgumentException;
use Lorisleiva\Actions\Concerns\AsFake;
use Lorisleiva\Actions\Concerns\AsObject;
use RuntimeException;

/**
 * @method static Collection<int, Page> run(?string $siteName = null, ?string $languageCode = null, bool $force = false)
 */
final class RefreshDemoStitchPagesAction
{
    use AsFake;
    use AsObject;

    /** @var list<string> */
    private const array RootPageNames = [
        'Contact',
        'Pricing',
        WorkspaceDemoPages::GOOD_TO_KNOW,
        'About Us',
        'Homepage 2',
        'Services',
        'Team',
        'FAQ',
        'Testimonials',
        'Projects',
        'Project Detail',
        'Blog',
        'Home, Buildings and Architecture',
        'Platform Architecture',
        'Integrations',
        'Locations',
        'Partners',
        'Roadmap',
        'Governance',
        'Training',
    ];

    /** @var array<string, string> */
    private const array ChildPageParents = [
        'Implementation' => 'Pricing',
        'Compliance' => 'Locations',
        'Sustainability' => 'Locations',
    ];

    /**
     * @return Collection<int, Page>
     */
    public function handle(?string $siteName = null, ?string $languageCode = null, bool $force = false): Collection
    {
        throw_unless($force, InvalidArgumentException::class, 'Refreshing Stitch demo pages requires force confirmation.');

        $sites = $this->sites($siteName);
        $refreshedPages = collect();

        $sites->each(function (Site $site) use ($languageCode, $refreshedPages): void {
            $languages = $this->languages($site, $languageCode);
            $creator = app()->make(DemoCreator::class, [
                'url' => config('app.url'),
            ]);
            $rootPages = [];
            $childPages = collect();

            $this->releaseDuplicateAddresses($site);

            foreach (self::RootPageNames as $pageName) {
                $page = $this->findOrCreatePage($creator, $site, $languages, $pageName);
                $refreshedPage = $creator->refreshDemoPage($page, $languages, refreshUrls: false);
                $refreshedPages->push($refreshedPage);
                $rootPages[$pageName] = $refreshedPage;
            }

            foreach (self::ChildPageParents as $pageName => $parentName) {
                $parent = $rootPages[$parentName] ?? $this->findOrCreatePage($creator, $site, $languages, $parentName);
                $page = $this->findOrCreatePage($creator, $site, $languages, $pageName, $parent);
                $refreshedPage = $creator->refreshDemoPage($page, $languages, refreshUrls: false);
                $refreshedPages->push($refreshedPage);
                $childPages->push($refreshedPage);
            }

            $refreshedSitePages = collect($rootPages)->values()->merge($childPages);

            $this->releaseDuplicateAddresses($site);
            $refreshedSitePages->each($this->setupAddress(...));
            $this->releaseDuplicateAddresses($site);
        });

        return $refreshedPages;
    }

    /**
     * @return EloquentCollection<int, Site>
     */
    private function sites(?string $siteName): EloquentCollection
    {
        $query = Site::query()->with(['languages']);

        if (is_string($siteName) && $siteName !== '') {
            $query->where('name', $siteName);
        } else {
            $query->where('default', true);
        }

        $sites = $query->get();

        throw_if($sites->isEmpty(), InvalidArgumentException::class, 'No matching site was found for the Stitch demo refresh.');

        if (is_string($siteName) && $siteName !== '' && $sites->count() > 1) {
            throw new InvalidArgumentException(sprintf('Multiple sites were found with the name [%s]. Use a unique demo site name.', $siteName));
        }

        return $sites;
    }

    /**
     * @return EloquentCollection<int, Language>
     */
    private function languages(Site $site, ?string $languageCode): EloquentCollection
    {
        $languages = $site->languages;

        if (is_string($languageCode) && $languageCode !== '') {
            $languages = $languages->where('code', $languageCode)->values();
        } else {
            $languages = $languages->where('code', 'en')->values();

            if ($languages->isEmpty()) {
                $languages = $site->languages->where('default', true)->values();
            }

            if ($languages->isEmpty()) {
                $languages = $site->languages->take(1)->values();
            }
        }

        if ($languages->isEmpty()) {
            throw new InvalidArgumentException(sprintf('No matching language was found for site [%s].', $site->name));
        }

        return $languages;
    }

    /**
     * @param  EloquentCollection<int, Language>  $languages
     */
    private function findOrCreatePage(DemoCreator $creator, Site $site, EloquentCollection $languages, string $pageName, ?Page $parent = null): Page
    {
        $expectedParentId = $parent?->getKey();

        $pages = Page::query()
            ->where('site_id', $site->getKey())
            ->where(static fn (Builder $query): Builder => $query->where('name', $pageName)->orWhere('admin->' . WriteDemoPageAction::NAME, $pageName))
            ->oldest('id')
            ->get();

        $page = $pages->first(fn (Page $page): bool => $page->parent_id === $expectedParentId)
            ?? $pages->first();

        if (! $page instanceof Page) {
            $page = $creator->createPage(
                [
                    'name' => ['en' => $pageName],
                    'media_count' => 0,
                ],
                $site,
                $languages,
                $parent,
                createMedia: false,
            );
        }

        throw_unless($page instanceof Page, RuntimeException::class, 'Demo page creator must return a page model.');

        // Only a page the demo made and nobody changed goes where the demo has it now.
        if ($page->parent_id !== $expectedParentId && InstalledRecord::mayWrite($page)) {
            $admin = $page->getAttribute('admin');
            InstalledRecord::record($page->forceFill([
                'parent_id' => $expectedParentId,
                'admin' => [...(is_array($admin) ? $admin : []), WriteDemoPageAction::PARENT => WriteDemoPageAction::parentMark($expectedParentId)],
            ]));
        }

        return $page;
    }

    /** Gives the page its address, unless it is somebody's own page or another page of theirs has that address. */
    private function setupAddress(Page $page): void
    {
        if (! $this->isTheDemos($page)) {
            return;
        }

        try {
            SetupPageUrlsAction::run($page);
        } catch (PageUrlCollisionException) {
            KeptRecords::note($page);
        }
    }

    /** Where two pages have one address, those of the demo give way, and of two demo pages the later one. */
    private function releaseDuplicateAddresses(Site $site): void
    {
        $pageType = (new Page)->getMorphClass();
        $activeUrls = PageUrl::query()
            ->where('site_id', $site->getKey())
            ->where('status', true)
            ->orderBy('id')
            ->get();

        // Only a page can be the demo's. The class of another record may be gone with its extension.
        $activeUrls->where('pageable_type', $pageType)->load('pageable');

        $activeUrls
            ->groupBy(static fn (PageUrl $pageUrl): string => $pageUrl->language_id . '|' . $pageUrl->url)
            ->filter(static fn (Collection $pageUrls): bool => $pageUrls->count() > 1)
            ->each(function (Collection $pageUrls) use ($pageType): void {
                $demos = $pageUrls->filter(fn (PageUrl $pageUrl): bool => $pageUrl->pageable_type === $pageType && $this->isTheDemos($pageUrl->pageable));

                PageUrl::query()
                    ->whereKey($demos->skip($demos->count() === $pageUrls->count() ? 1 : 0)->pluck('id')->all())
                    ->update(['status' => false]);
            });
    }

    private function isTheDemos(mixed $page): bool
    {
        return $page instanceof Page && InstalledRecord::isUntouched($page);
    }
}
