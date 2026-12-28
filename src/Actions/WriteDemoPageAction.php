<?php

declare(strict_types=1);

namespace Capell\DemoKit\Actions;

use Capell\Core\Contracts\PageCreatable;
use Capell\Core\Models\Language;
use Capell\Core\Models\Page;
use Capell\Core\Models\Site;
use Capell\Core\Support\Creator\PageCreator;
use Capell\LayoutBuilder\Support\Creator\InstalledRecord;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Lorisleiva\Actions\Concerns\AsFake;
use Lorisleiva\Actions\Concerns\AsObject;
use RuntimeException;

/**
 * Makes a page of the demo, or writes it again while nobody has changed it. A page of somebody's own with the same name
 * is left alone too.
 *
 * @method static Page run(array<string, mixed> $data, Site $site, Collection<int, Language> $languages, ?PageCreatable $creator = null)
 */
final class WriteDemoPageAction
{
    use AsFake;
    use AsObject;

    /** The name that the demo gave the page, so that a page somebody renamed is not made a second time. */
    public const string NAME = 'demo_kit_page';

    /** The page that the demo put it under, so that a page somebody moved is not made a second time. */
    public const string PARENT = 'demo_kit_parent';

    /** The parent as the mark says it. */
    public static function parentMark(mixed $parentId): string
    {
        return is_int($parentId) || is_string($parentId) ? (string) $parentId : 'root';
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  Collection<int, Language>  $languages
     */
    public function handle(array $data, Site $site, Collection $languages, ?PageCreatable $creator = null): Page
    {
        $parentId = $data['parent_id'] ?? null;
        // One in the bin counts too: somebody put it there.
        $existing = Page::query()
            ->withTrashed()
            ->where('site_id', $site->getKey())
            ->where(static fn (Builder $query): Builder => $query
                ->where(static fn (Builder $query): Builder => $query
                    ->where('parent_id', $parentId)
                    ->whereNull('deleted_at')
                    ->where(static fn (Builder $query): Builder => $query->where('name', $data['name'])->orWhere('admin->' . self::NAME, $data['name'])))
                ->orWhere(static fn (Builder $query): Builder => $query
                    ->where('admin->' . self::NAME, $data['name'])
                    ->where('admin->' . self::PARENT, self::parentMark($parentId))))
            ->oldest('id')
            ->get()
            ->sortBy(static fn (Page $page): bool => $page->trashed())
            ->first();

        if ($existing instanceof Page && ! InstalledRecord::mayWrite($existing)) {
            return $existing;
        }

        // As one step: a page that stopped halfway would count as changed for good.
        return DB::transaction(fn (): Page => $this->write($existing, $data, $site, $languages, $creator));
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  Collection<int, Language>  $languages
     */
    private function write(?Page $existing, array $data, Site $site, Collection $languages, ?PageCreatable $creator): Page
    {
        // The creator finds a page by its layout as well, so a page whose sample has a new layout is moved to it first.
        if ($existing instanceof Page && isset($data['layout_id'])) {
            $existing->forceFill(['layout_id' => $data['layout_id']])->saveQuietly();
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
