<?php

declare(strict_types=1);

namespace Capell\DemoKit\Actions;

use Capell\Core\Models\Site;
use Lorisleiva\Actions\Concerns\AsFake;
use Lorisleiva\Actions\Concerns\AsObject;

/**
 * Whether the demo made this very site. One that was somebody's own before is not, nor is a copy of a demo site.
 *
 * @method static bool run(Site $site)
 */
final class IsSiteMadeByDemoAction
{
    use AsFake;
    use AsObject;

    public function handle(Site $site): bool
    {
        return HasDemoSiteProvenanceAction::run($site)
            && data_get($site->meta, 'demo_kit.' . MarkDemoSiteProvenanceAction::ADOPTED) !== true
            && data_get($site->meta, 'demo_kit.' . MarkDemoSiteProvenanceAction::MADE_SITE) === $site->getKey();
    }
}
