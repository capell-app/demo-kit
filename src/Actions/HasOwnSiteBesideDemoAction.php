<?php

declare(strict_types=1);

namespace Capell\DemoKit\Actions;

use Capell\Core\Models\Site;
use Illuminate\Database\Eloquent\Builder;
use Lorisleiva\Actions\Concerns\AsFake;
use Lorisleiva\Actions\Concerns\AsObject;

/**
 * Whether there is a site that the demo did not make. Every site shares one home layout, so the demo then leaves it alone.
 *
 * @method static bool run(?Site $except = null)
 */
final class HasOwnSiteBesideDemoAction
{
    use AsFake;
    use AsObject;

    /** @param  Site|null  $except  The site that the demo is working on. */
    public function handle(?Site $except = null): bool
    {
        return Site::query()
            ->when($except instanceof Site, static fn (Builder $query): Builder => $query->whereKeyNot($except?->getKey()))
            ->get()
            ->contains(static fn (Site $site): bool => ! IsSiteMadeByDemoAction::run($site));
    }
}
