<?php

declare(strict_types=1);

namespace Capell\DemoKit\Support;

use Capell\Core\Models\Language;
use Capell\Core\Models\Media;
use Capell\Core\Models\Translation;
use Capell\DemoKit\Actions\CreateFoundationShowcaseMediaAction;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Spatie\MediaLibrary\MediaCollections\Models\Media as SpatieMedia;

/**
 * Alt text, credit and reuse rules for the bundled demo photographs, so a seeded Demo
 * passes its own Media health checks (no missing alt text, no duplicate files).
 */
final class DemoMediaMetadata
{
    public const string Credit = 'Capell demo library';

    /**
     * Demo images a fixture attaches itself. Random and rotating picks never use them,
     * so the same file is not stored twice.
     *
     * @var list<string>
     */
    public const array Reserved = [CreateFoundationShowcaseMediaAction::Image];

    /**
     * Pictures the package no longer brings. An existing demo may still show them, and they stay the demo's own there.
     *
     * @var list<string>
     */
    private const array Former = [
        'american-crocodile', 'animals', 'bald-eagle', 'barn-owl', 'bulldog', 'burmese', 'crested-gecko', 'crocodiles',
        'german-shepherd', 'gold-retriever', 'golden-eagle', 'great-white-shark', 'hammerhead-shark', 'humpback-anglerfish',
        'iguana', 'lizards', 'poodle', 'siamese', 'siberian-husky', 'snakes', 'snowy-owl', 'sphynx', 'springer-spaniel',
        'squirrels', 'tamias-squirrel', 'tench', 'tortoise', 'whale-shark', 'yellow-tang',
    ];

    /** @var array<string, string> */
    private const array Alt = [
        'birds' => 'A flock of knots in flight against a blue sky with pale clouds.',
        'cats' => 'Two cats curled up together in a wicker basket.',
        'deers' => 'A fallow deer resting in the shade between tall trees.',
        'dogs' => 'Two wolfdogs lying on a rock beside the sea.',
        'eagles' => 'A bald eagle flying across a clear blue sky.',
        'falcon' => 'A peregrine falcon flying below broken cloud.',
        'fish' => 'A shoal of fish seen from above in clear, shallow water.',
        'fresh-water' => 'Orange, white and black koi carp gathered at the surface of a pond.',
        'hedgehog' => 'A hedgehog walking over fallen leaves and twigs.',
        'mammals' => 'An elephant and its calf walking among low bushes.',
        'owls' => 'A burrowing owl perched on a thistle in a dry meadow.',
        'pricing' => 'A desk with a laptop, a lamp and stacks of books and papers.',
        'red-squirrel' => 'A red squirrel eating on a woodland floor with patches of snow.',
        'reptiles' => 'An American crocodile facing the camera with its teeth showing.',
        'salt-water' => 'A saltwater crocodile sliding down a muddy bank into the water.',
        'sharks' => 'A grey reef shark swimming past a coral reef, with another behind it.',
        'tawny-owl' => 'A tawny owl perched on a bare branch.',
    ];

    /** @var array<string, string>|null */
    private static ?array $makers = null;

    /** Whether the demo brought the picture, by its name in the package or by the credit it was given. */
    public static function isTheDemos(Media $media): bool
    {
        $fileName = (string) $media->file_name;
        $name = pathinfo($fileName, PATHINFO_FILENAME);

        return HomepageDemoImages::altForFile($fileName) !== null
            || isset(self::Alt[$name])
            || in_array($name, self::Former, true)
            || Translation::query()->whereMorphedTo('translatable', $media)->get()
                ->contains(static fn (Translation $words): bool => data_get($words->meta, 'credit') === self::Credit);
    }

    public static function altFor(string $fileName): string
    {
        $name = pathinfo($fileName, PATHINFO_FILENAME);

        return HomepageDemoImages::altForFile($fileName) ?? self::Alt[$name] ?? 'Demo photograph: ' . Str::of($name)->replace(['-', '_'], ' ')->lower()->toString() . '.';
    }

    /** The maker of the photograph, as recorded in demo-assets.json. A picture without a record is credited to the demo. */
    public static function creditFor(string $fileName): string
    {
        self::$makers ??= self::recordedMakers();

        return self::$makers[$fileName] ?? self::Credit;
    }

    /**
     * Gives an image alt text and a credit in every language it has none for.
     *
     * @param  iterable<Language>|null  $languages
     */
    public static function apply(SpatieMedia $media, ?iterable $languages = null): void
    {
        if (! $media instanceof Media || ! $media->isImage()) {
            return;
        }

        foreach ($languages ?? Language::query()->get() as $language) {
            $translation = Translation::query()->firstOrNew([
                'language_id' => $language->getKey(),
                'translatable_type' => $media->getMorphClass(),
                'translatable_id' => $media->getKey(),
            ]);

            $meta = is_array($translation->meta) ? $translation->meta : [];

            if (filled($meta['alt'] ?? null) && filled($meta['credit'] ?? null)) {
                continue;
            }

            $meta['alt'] = filled($meta['alt'] ?? null) ? $meta['alt'] : self::altFor((string) $media->file_name);
            $meta['credit'] = filled($meta['credit'] ?? null) ? $meta['credit'] : self::creditFor((string) $media->file_name);
            $translation->meta = $meta;
            $translation->save();
        }
    }

    /**
     * Picks a demo image not yet in the media library and not reserved by a fixture,
     * falling back to any unreserved image when every one is already used.
     *
     * @param  list<string>  $fileNames  image names without extension
     */
    public static function pickUnused(array $fileNames, string $extension = 'jpg'): ?string
    {
        $candidates = array_values(array_diff($fileNames, self::Reserved));

        if ($candidates === []) {
            return null;
        }

        $used = [];

        foreach (Media::query()->whereIn('file_name', array_map(fn (string $name): string => $name . '.' . $extension, $candidates))->pluck('file_name') as $fileName) {
            if (is_string($fileName)) {
                $used[] = pathinfo($fileName, PATHINFO_FILENAME);
            }
        }

        $unused = array_values(array_diff($candidates, $used));
        $pool = $unused === [] ? $candidates : $unused;

        return $pool[random_int(0, count($pool) - 1)];
    }

    /** @return array<string, string> */
    private static function recordedMakers(): array
    {
        $assets = data_get(File::json(dirname(__DIR__, 2) . '/demo-assets.json'), 'assets');
        $makers = [];

        foreach (is_array($assets) ? $assets : [] as $asset) {
            $file = data_get($asset, 'file');
            $maker = data_get($asset, 'provenance.maker');

            if (is_string($file) && is_string($maker)) {
                $makers[basename($file)] = $maker;
            }
        }

        return $makers;
    }
}
