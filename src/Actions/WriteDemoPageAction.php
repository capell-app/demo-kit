<?php

declare(strict_types=1);

namespace Capell\DemoKit\Actions;

use Capell\Core\Contracts\PageCreatable;
use Capell\Core\Exceptions\PageUrlCollisionException;
use Capell\Core\Models\Language;
use Capell\Core\Models\Page;
use Capell\Core\Models\PageUrl;
use Capell\Core\Models\Site;
use Capell\Core\Support\Creator\PageCreator;
use Capell\DemoKit\Support\DemoPageCare;
use Capell\DemoKit\Support\WorkspaceDemoPages;
use Capell\LayoutBuilder\Support\Creator\InstalledRecord;
use Capell\LayoutBuilder\Support\Creator\KeptRecords;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Lorisleiva\Actions\Concerns\AsFake;
use Lorisleiva\Actions\Concerns\AsObject;
use RuntimeException;

/**
 * Makes a page of the demo, or writes it again while nobody has touched it. A page that somebody changed, moved, put
 * something below or made is left alone, and so is one whose address is in use. The command that runs hears of each.
 *
 * @method static Page run(array<string, mixed> $data, Site $site, Collection<int, Language> $languages, ?PageCreatable $creator = null, ?Closure $mayWrite = null, ?Closure $finish = null)
 */
final class WriteDemoPageAction
{
    use AsFake;
    use AsObject;

    /** The name that the demo gave the page, so that a page somebody renamed is not made a second time. */
    public const string NAME = 'demo_kit_page';

    /** The page that the demo put it under, so that a page somebody moved is not made a second time. */
    public const string PARENT = 'demo_kit_parent';

    /** Whether this is the page of the demo with the name, and not what stands in its place. */
    public static function isPage(Page $page, string $name): bool
    {
        return $page->exists && in_array($name, [$page->name, data_get($page->admin, self::NAME)], true);
    }

    /** The parent as the mark says it. */
    public static function parentMark(mixed $parentId): string
    {
        return is_int($parentId) || is_string($parentId) ? (string) $parentId : 'root';
    }

    /**
     * Gives back the page that stands in this place. It is not stored when the address belongs to something that is no page.
     *
     * @param  array<string, mixed>  $data
     * @param  Collection<int, Language>  $languages
     * @param  (Closure(Page, array<string, mixed>): bool)|null  $mayWrite  whether the page that exists may be written with this
     * @param  (Closure(Page): void)|null  $finish  what else belongs to a page that was written, such as its pictures
     */
    public function handle(array $data, Site $site, Collection $languages, ?PageCreatable $creator = null, ?Closure $mayWrite = null, ?Closure $finish = null): Page
    {
        $parentId = $data['parent_id'] ?? null;
        // An earlier demo made such a page at the top of the site, and somebody's own may stand anywhere.
        $isBelowAPageOfTheFirm = $parentId !== null && WorkspaceDemoPages::has($data['name']);
        // One in the bin counts too: somebody put it there.
        $existing = Page::query()
            ->withTrashed()
            ->where('site_id', $site->getKey())
            ->where(static fn (Builder $query): Builder => $query
                ->where(static fn (Builder $query): Builder => $query
                    ->unless($isBelowAPageOfTheFirm, static fn (Builder $query): Builder => $query->where('parent_id', $parentId))
                    ->whereNull('deleted_at')
                    ->where(static fn (Builder $query): Builder => $query->where('name', $data['name'])->orWhere('admin->' . self::NAME, $data['name'])))
                ->orWhere(static fn (Builder $query): Builder => $query
                    ->where('admin->' . self::NAME, $data['name'])
                    // A page of the firm has one place, which was another one in an earlier demo.
                    ->unless(WorkspaceDemoPages::has($data['name']), static fn (Builder $query): Builder => $query
                        ->where('admin->' . self::PARENT, self::parentMark($parentId)))))
            ->oldest('id')
            ->get()
            ->sortBy([
                static fn (Page $one, Page $other): int => $one->trashed() <=> $other->trashed(),
                static fn (Page $one, Page $other): int => ($one->parent_id !== $parentId) <=> ($other->parent_id !== $parentId),
            ])
            ->first();

        $mayWrite ??= DemoPageCare::mayWrite(...);

        if ($existing instanceof Page && ! $mayWrite($existing, $data)) {
            return $existing;
        }

        try {
            // As one step: a page that stopped halfway would count as changed for good.
            $page = DB::transaction(fn (): Page => $this->write($existing, $data, $site, $languages, $creator));
        } catch (PageUrlCollisionException $pageUrlCollisionException) {
            $name = is_string($data['name']) ? $data['name'] : '';
            KeptRecords::noteTakenAddress($name, $pageUrlCollisionException->url);

            // Read again: the page in hand still holds the place it did not get.
            return $existing instanceof Page
                ? Page::query()->whereKey($existing->getKey())->firstOrFail()
                : $this->pageAt($pageUrlCollisionException) ?? new Page(['name' => $name]);
        }

        if ($finish instanceof Closure) {
            $finish($page);
        }

        return $page;
    }

    /** The page that has the address, so that the pages below it still find their place. */
    private function pageAt(PageUrlCollisionException $collision): ?Page
    {
        $id = PageUrl::query()
            ->where('pageable_type', (new Page)->getMorphClass())
            ->where('site_id', $collision->siteId)
            ->where('language_id', $collision->languageId)
            ->where('url', $collision->url)
            ->where('status', true)
            ->whereNull('type')
            ->value('pageable_id');

        return Page::query()->whereKey($id)->first();
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  Collection<int, Language>  $languages
     */
    private function write(?Page $existing, array $data, Site $site, Collection $languages, ?PageCreatable $creator): Page
    {
        // The creator finds a page by its layout as well, so a page whose sample has a new layout is moved to it first.
        // It finds one by its parent too, so a page whose sample has a new place goes there first.
        if ($existing instanceof Page) {
            $existing->forceFill([
                'parent_id' => $data['parent_id'] ?? null,
                ...(isset($data['layout_id']) ? ['layout_id' => $data['layout_id']] : []),
            ])->saveQuietly();
        }

        $page = ($creator ?? resolve(PageCreator::class))->createPage($data, $site, $languages);

        throw_unless($page instanceof Page, RuntimeException::class, 'Demo page creator must return a page model.');

        $page->setAttribute('admin', [
            ...(is_array($page->admin) ? $page->admin : []),
            self::NAME => $data['name'],
            self::PARENT => self::parentMark($data['parent_id'] ?? null),
        ]);
        InstalledRecord::record($page);

        return $page;
    }
}
