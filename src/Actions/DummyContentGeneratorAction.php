<?php

declare(strict_types=1);

namespace Capell\DemoKit\Actions;

use Lorisleiva\Actions\Concerns\AsFake;
use Lorisleiva\Actions\Concerns\AsObject;

/**
 * Simple dummy content generator moved out of config so callers can request
 * language-specific demo content programmatically. Returns a short HTML
 * paragraph made of a random number of sentences for the requested language.
 *
 * @method static string run(string $languageCode = 'en')
 */
class DummyContentGeneratorAction
{
    use AsFake;
    use AsObject;

    /** @var array<string, string> */
    private const array SAMPLES = [
        'en' => 'Capell demo content is written to exercise real publishing surfaces: reusable sections, structured summaries, layout widgets, and editorial workflows. It gives teams practical copy that can be reviewed without relying on placeholder filler.',
        'fr' => 'Le contenu de démonstration Capell présente des surfaces de publication réelles: sections réutilisables, résumés structurés, éléments de mise en page et flux éditoriaux. Il donne aux équipes un texte utile à examiner sans texte de remplissage.',
        'de' => 'Capell-Demoinhalte zeigen reale Veröffentlichungsbereiche: wiederverwendbare Abschnitte, strukturierte Zusammenfassungen, Layout-Widgete und redaktionelle Abläufe. Teams erhalten prüfbare Inhalte ohne Platzhaltertext.',
        'it' => 'I contenuti demo di Capell mostrano superfici editoriali reali: sezioni riutilizzabili, riepiloghi strutturati, widgeti di layout e flussi di lavoro redazionali. Offrono testo utile da verificare senza contenuti segnaposto.',
        'es' => 'El contenido demo de Capell muestra superficies de publicación reales: secciones reutilizables, resúmenes estructurados, widgetos de diseño y flujos editoriales. Ofrece texto práctico para revisar sin contenido de relleno.',
        'ar' => 'يعرض محتوى كابيل التجريبي مسارات نشر حقيقية: أقسام قابلة لإعادة الاستخدام، ملخصات منظمة، ودجات تخطيط، وسير عمل تحريرية. يمنح الفرق نصا عمليا للمراجعة مع تغطية اتجاه الكتابة من اليمين إلى اليسار.',
    ];

    /** Whether this action wrote the text: the first sentences of a sample, with one word in bold. */
    public static function wrote(string $content): bool
    {
        $text = str($content)->replace(['<strong>', '</strong>'], '')->squish()->toString();

        if (preg_match('#^<p>([^<]+[.!?])</p>$#u', $text, $matches) !== 1) {
            return false;
        }

        return array_any(self::SAMPLES, static fn (string $sample): bool => str_starts_with($sample . ' ', $matches[1] . ' '));
    }

    public function handle(string $languageCode = 'en'): string
    {
        $base = self::SAMPLES[$languageCode] ?? self::SAMPLES['en'];

        // Work with plain text sentences so we can return a variable-length
        // paragraph without breaking HTML.
        $plain = trim(strip_tags($base));

        $sentences = preg_split('/(?<=[.!?])\s+/', $plain, -1, PREG_SPLIT_NO_EMPTY);

        if (! is_array($sentences) || $sentences === []) {
            return '<p>' . $plain . '</p>';
        }

        // Language-specific max sentences (keeps returned content varied per language)
        $maxMap = [
            'en' => 6,
            'fr' => 5,
            'de' => 5,
            'it' => 5,
            'es' => 5,
            'ar' => 5,
        ];

        $max = $maxMap[$languageCode] ?? 4;
        $max = min($max, count($sentences));

        $count = random_int(1, max(1, $max));

        $selected = array_slice($sentences, 0, $count);

        $content = implode(' ', $selected);

        // Simple multilingual-safe approach:
        // - Extract word tokens using a Unicode-aware regex
        // - Pick one reasonable token at random and wrap its first occurrence
        // This keeps the logic simple, language-agnostic, and does not affect
        // sentence selection because wrapping happens after selection.
        if (preg_match_all('/\p{L}[\p{L}\p{Mn}\p{Pd}\'’]*/u', $content, $matches) && filled($matches[0])) {
            $tokens = $matches[0];

            // Prefer tokens longer than one character where possible
            $candidates = array_values(array_filter($tokens, static fn (string $w): bool => mb_strlen($w, 'UTF-8') > 1));

            $pool = $candidates !== [] ? $candidates : $tokens;

            $pickIndex = random_int(0, count($pool) - 1);
            $word = $pool[$pickIndex];

            $pattern = '/' . preg_quote($word, '/') . '/iu';

            $content = preg_replace_callback($pattern, static fn (array $m): string => '<strong>' . $m[0] . '</strong>', $content, 1) ?? $content;
        }

        return '<p>' . $content . '</p>';
    }
}
