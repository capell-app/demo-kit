<?php

declare(strict_types=1);

namespace Capell\DemoKit\Support;

use Capell\Core\Models\Language;
use Capell\Core\Models\Media;
use Capell\Core\Models\Translation;
use Capell\DemoKit\Actions\CreateFoundationShowcaseMediaAction;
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
     * Bundled files whose content is identical to another bundled file, mapped to that file's name.
     * Media health compares content, so the two names count as one photograph.
     *
     * @var array<string, string>
     */
    public const array Twins = [
        'falcon' => 'bald-eagle',
        'tamias-squirrel' => 'squirrels',
    ];

    /** @var array<string, string> */
    private const array Alt = [
        'american-crocodile' => 'A crocodile lying on a sandy riverbank, with two pelicans standing behind it.',
        'animals' => 'A starfish on the sandy seabed under rippling sunlight.',
        'bald-eagle' => 'A sea eagle swooping low over the water with its talons forward.',
        'barn-owl' => 'A barn owl perched on a broken branch.',
        'birds' => 'A flock of Canada geese in flight against a pale sky.',
        'bulldog' => 'A white bulldog standing on a lawn and facing the camera.',
        'burmese' => 'A tabby cat resting in a woven basket bed by a window.',
        'cats' => 'Four cats sitting on a kitchen worktop.',
        'crested-gecko' => 'A crested gecko climbing over the end of a branch.',
        'crocodiles' => 'A crocodile resting on a sandy riverbank with its mouth slightly open.',
        'deers' => 'A herd of fallow deer resting under spreading tree branches.',
        'dogs' => 'Two dogs looking up against a blue sky.',
        'eagles' => 'A bald eagle flying across a clear blue sky.',
        'falcon' => 'A sea eagle swooping low over the water with its talons forward.',
        'fish' => 'A shoal of silver fish swimming in blue water.',
        'fresh-water' => 'Red, white and black koi carp gathered at the surface of a pond.',
        'german-shepherd' => 'Two German shepherds sitting side by side in long grass.',
        'gold-retriever' => 'A golden retriever running along a beach.',
        'golden-eagle' => 'A bald eagle soaring with its wings outstretched.',
        'great-white-shark' => 'A great white shark swimming just below the surface.',
        'hammerhead-shark' => 'A hammerhead shark swimming through blue water.',
        'hedgehog' => 'A hedgehog walking over grass and fallen leaves.',
        'humpback-anglerfish' => 'A humpback whale leaping out of the water.',
        'iguana' => 'A green iguana on the tiled edge of a swimming pool.',
        'lizards' => 'A lizard with an orange head and blue body on sunlit ground.',
        'mammals' => 'Two elephants walking through dry savannah grass.',
        'owls' => 'Three young owls perched in a row on a branch.',
        'poodle' => 'A small curly-haired white dog running across grass.',
        'pricing' => 'A desk with a laptop below a wall display of pricing plan cards.',
        'red-squirrel' => 'A red squirrel holding a nut on the grass.',
        'reptiles' => 'Two young crocodiles on a rock.',
        'salt-water' => 'A crocodile lying on a muddy bank among reeds.',
        'sharks' => 'Several sharks swimming in open blue water.',
        'siamese' => 'A Siamese cat with blue eyes lying on a striped duvet.',
        'siberian-husky' => 'A Siberian husky lying in the snow with its tongue out.',
        'snakes' => 'A bright green snake coiled over a branch.',
        'snowy-owl' => 'A snowy owl sitting on snow while flakes fall.',
        'sphynx' => 'A hairless Sphynx cat standing on a windowsill.',
        'springer-spaniel' => 'A brown and white springer spaniel standing in woodland.',
        'squirrels' => 'A grey squirrel sitting on a wooden post.',
        'tamias-squirrel' => 'A grey squirrel sitting on a wooden post.',
        'tawny-owl' => 'Two owls huddled together on a tree stump.',
        'tench' => 'A large shoal of small fish swimming beside kelp.',
        'tortoise' => 'A tortoise walking among green leaves.',
        'whale-shark' => 'A whale shark swimming near the surface.',
        'yellow-tang' => 'A yellow tang swimming above a reef.',
    ];

    public static function altFor(string $fileName): string
    {
        $name = pathinfo($fileName, PATHINFO_FILENAME);

        return self::Alt[$name] ?? 'Demo photograph: ' . Str::of($name)->replace(['-', '_'], ' ')->lower()->toString() . '.';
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
            $meta['credit'] = filled($meta['credit'] ?? null) ? $meta['credit'] : self::Credit;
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

        $photograph = fn (string $name): string => self::Twins[$name] ?? $name;
        $names = [...$candidates, ...array_keys(self::Twins), ...array_values(self::Twins)];
        $used = [];

        foreach (Media::query()->whereIn('file_name', array_map(fn (string $name): string => $name . '.' . $extension, $names))->pluck('file_name') as $fileName) {
            if (is_string($fileName)) {
                $used[] = $photograph(pathinfo($fileName, PATHINFO_FILENAME));
            }
        }

        $unused = array_values(array_filter($candidates, fn (string $name): bool => ! in_array($photograph($name), $used, true)));
        $pool = $unused === [] ? $candidates : $unused;

        return $pool[random_int(0, count($pool) - 1)];
    }
}
