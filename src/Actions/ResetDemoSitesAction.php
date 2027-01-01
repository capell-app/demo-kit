<?php

declare(strict_types=1);

namespace Capell\DemoKit\Actions;

use Capell\Core\Actions\DeleteSiteAction;
use Capell\Core\Models\Site;
use Capell\DemoKit\Data\DemoSitesResetData;
use Lorisleiva\Actions\Concerns\AsFake;
use Lorisleiva\Actions\Concerns\AsObject;

/**
 * Bins the named sites that the demo made. One that was somebody's own before the demo stays whole, and so does one that
 * nothing says the demo made.
 *
 * @method static DemoSitesResetData run(list<string> $siteNames)
 */
final class ResetDemoSitesAction
{
    use AsFake;
    use AsObject;

    /**
     * @param  list<string>  $siteNames
     */
    public function handle(array $siteNames): DemoSitesResetData
    {
        $siteNames = array_values(array_unique(array_filter(
            array_map(trim(...), $siteNames),
            static fn (string $siteName): bool => $siteName !== '',
        )));

        if ($siteNames === []) {
            return new DemoSitesResetData(0);
        }

        $deleted = 0;
        $adopted = [];
        $unrecorded = [];

        Site::query()
            ->whereIn('name', $siteNames)
            ->eachById(function (Site $site) use (&$deleted, &$adopted, &$unrecorded): void {
                if (data_get($site->meta, 'demo_kit.' . MarkDemoSiteProvenanceAction::ADOPTED) === true) {
                    $adopted[] = $site->name;

                    return;
                }

                if (! IsSiteMadeByDemoAction::run($site)) {
                    $unrecorded[] = $site->name;

                    return;
                }

                if (DeleteSiteAction::run($site)) {
                    $deleted++;
                }
            });

        return new DemoSitesResetData($deleted, $adopted, $unrecorded);
    }
}
