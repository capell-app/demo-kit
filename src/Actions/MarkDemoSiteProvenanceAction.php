<?php

declare(strict_types=1);

namespace Capell\DemoKit\Actions;

use Capell\Core\Models\Site;
use Lorisleiva\Actions\Concerns\AsFake;
use Lorisleiva\Actions\Concerns\AsObject;

/**
 * Marks a site as one the demo works on. The first mark also records whether the demo made the site or took over one that
 * was there, because a reset may only bin what the demo made. A later run knows no more than that, so it adds nothing.
 *
 * @method static Site run(Site $site, ?bool $madeByTheDemo = null)
 */
final class MarkDemoSiteProvenanceAction
{
    use AsFake;
    use AsObject;

    /** The id of the site that the demo made. A copy of that site has the mark too, but another id. */
    public const string MADE_SITE = 'made_site_id';

    /** The site was somebody's own before the demo. */
    public const string ADOPTED = 'adopted';

    public function handle(Site $site, ?bool $madeByTheDemo = null): Site
    {
        $origin = match (HasDemoSiteProvenanceAction::run($site) ? null : $madeByTheDemo) {
            true => [self::MADE_SITE => $site->getKey()],
            false => [self::ADOPTED => true],
            null => [],
        };
        $meta = is_array($site->meta) ? $site->meta : [];
        $demoKitMeta = data_get($meta, 'demo_kit');
        $demoKitMeta = is_array($demoKitMeta) ? $demoKitMeta : [];

        data_set($meta, 'demo_kit', [
            ...$demoKitMeta,
            ...$origin,
            'provisioned' => true,
            'provisioned_at' => now()->toAtomString(),
        ]);

        $site->forceFill(['meta' => $meta])->save();

        return $site;
    }
}
