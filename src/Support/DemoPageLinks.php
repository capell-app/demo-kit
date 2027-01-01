<?php

declare(strict_types=1);

namespace Capell\DemoKit\Support;

use Capell\Core\Models\Language;
use Capell\Core\Models\Site;
use Capell\Frontend\Contracts\FrontendContextReader;
use Capell\Frontend\Facades\Frontend;

/**
 * The demo's words name its own pages from the top of the site. A site that stands under an address of its own, such as
 * example.com/tanyard or example.com/fr, has them there. What an owner wrote in place of such a link stays as it is.
 */
final class DemoPageLinks
{
    private const array PAGES = ['/pricing', '/contact'];

    public static function onThisSite(string $href): string
    {
        if (! in_array($href, self::PAGES, true) || ! app()->bound(FrontendContextReader::class)) {
            return $href;
        }

        $site = Frontend::site();
        $language = Frontend::language();

        if (! $site instanceof Site || ! $language instanceof Language || ! $site->relationLoaded('siteDomains')) {
            return $href;
        }

        $path = $site->siteDomains->firstWhere('language_id', $language->getKey())?->path;

        return rtrim(is_string($path) ? $path : '', '/') . $href;
    }
}
