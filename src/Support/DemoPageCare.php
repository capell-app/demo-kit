<?php

declare(strict_types=1);

namespace Capell\DemoKit\Support;

use Capell\Core\Actions\SetupPageUrlsAction;
use Capell\Core\Enums\MediaCollectionEnum;
use Capell\Core\Exceptions\PageUrlCollisionException;
use Capell\Core\Models\Layout;
use Capell\Core\Models\Media;
use Capell\Core\Models\Page;
use Capell\DemoKit\Actions\WriteDemoPageAction;
use Capell\LayoutBuilder\Support\Creator\DemoFingerprint;
use Capell\LayoutBuilder\Support\Creator\InstalledRecord;
use Capell\LayoutBuilder\Support\Creator\KeptRecords;
use Closure;
use Illuminate\Support\Facades\DB;

/**
 * Whether a run of the demo may write a page that exists. The record of the page tells what somebody changed in it. What
 * they did around it counts as well: a page below it, a picture of their own, or a layout they arranged.
 */
final class DemoPageCare
{
    private const string PICTURE = DemoFingerprint::KEY . '-picture';

    /** @param  array<string, mixed>  $data  What the demo wants to write. */
    public static function mayWrite(Page $page, array $data = []): bool
    {
        if (! InstalledRecord::mayWrite($page)) {
            return false;
        }

        $moves = array_key_exists('parent_id', $data) && $data['parent_id'] !== $page->parent_id;

        if (self::hasPageBelow($page, $moves) || self::hasOtherPicture($page) || self::losesLayout($page, $data)) {
            KeptRecords::note($page);

            return false;
        }

        return true;
    }

    /**
     * Makes a page, or leaves it out when something else on the site has its address. The command that runs says so.
     *
     * @param  Closure(): Page  $make
     */
    public static function orLeaveOut(string $name, Closure $make): ?Page
    {
        try {
            // As one step, so that no page without an address stays behind.
            return DB::transaction($make);
        } catch (PageUrlCollisionException $pageUrlCollisionException) {
            KeptRecords::noteTakenAddress($name, $pageUrlCollisionException->url);

            return null;
        }
    }

    /** Gives the page its address. Where something else has it, the page goes without, and the command that runs says so. */
    public static function giveAddress(Page $page): void
    {
        try {
            SetupPageUrlsAction::run($page);
        } catch (PageUrlCollisionException $pageUrlCollisionException) {
            KeptRecords::noteTakenAddress($page->name, $pageUrlCollisionException->url);
        }
    }

    /** Remembers that the demo gave the page a picture, so that one somebody took off does not come back. */
    public static function rememberPicture(Page $page): void
    {
        $page->unsetRelation('media');

        if ($page->getMedia(MediaCollectionEnum::Image->value)->isNotEmpty()) {
            DemoFingerprint::mark($page, [], self::PICTURE);
            $page->saveQuietly();
        }
    }

    /** One in the bin counts too: it comes back to this place. The address of any page below changes when this one moves. */
    private static function hasPageBelow(Page $page, bool $moves): bool
    {
        return Page::query()
            ->withoutGlobalScopes()
            ->where('parent_id', $page->getKey())
            ->get()
            ->contains(static fn (Page $below): bool => $moves
                || data_get($below->admin, WriteDemoPageAction::PARENT) !== WriteDemoPageAction::parentMark($page->getKey()));
    }

    private static function hasOtherPicture(Page $page): bool
    {
        $page->unsetRelation('media');
        $pictures = $page->getMedia(MediaCollectionEnum::Image->value);

        return $pictures->contains(static fn (mixed $picture): bool => ! $picture instanceof Media || ! DemoMediaMetadata::isTheDemos($picture))
            || ($pictures->isEmpty() && DemoFingerprint::isMarked($page, self::PICTURE));
    }

    /** @param  array<string, mixed>  $data */
    private static function losesLayout(Page $page, array $data): bool
    {
        $layout = Layout::query()->whereKey($page->layout_id)->first();

        return $layout instanceof Layout
            && isset($data['layout_id'])
            && $data['layout_id'] !== $layout->getKey()
            && DemoFingerprint::isMarked($layout)
            && ! InstalledRecord::isUntouched($layout);
    }
}
