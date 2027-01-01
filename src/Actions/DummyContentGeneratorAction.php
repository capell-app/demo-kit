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
        'en' => 'We rent out desks by the day and meeting rooms by the hour, at 12 Mill Street in Aldermere. The front desk is open Monday to Friday, 8am to 6pm. Wi-Fi, tea and coffee are included in every price. Come and have a look round, or ring us if you have a question.',
        'fr' => 'Nous louons des bureaux à la journée et des salles de réunion à l’heure, au 12 Mill Street à Aldermere. L’accueil est ouvert du lundi au vendredi, de 8 heures à 18 heures. Le Wi-Fi, le thé et le café sont compris dans tous les prix. Venez visiter, ou appelez-nous si vous avez une question.',
        'de' => 'Wir vermieten Schreibtische für einen Tag und Besprechungsräume für eine Stunde, in der Mill Street 12 in Aldermere. Der Empfang ist von Montag bis Freitag geöffnet, von 8 bis 18 Uhr. WLAN, Tee und Kaffee sind in jedem Preis enthalten. Kommen Sie vorbei, oder rufen Sie uns an, wenn Sie eine Frage haben.',
        'it' => 'Affittiamo scrivanie a giornata e sale riunioni a ore, al 12 di Mill Street ad Aldermere. La reception è aperta dal lunedì al venerdì, dalle 8 alle 18. Wi-Fi, tè e caffè sono compresi in ogni prezzo. Venite a dare un’occhiata, o chiamateci se avete una domanda.',
        'es' => 'Alquilamos mesas por días y salas de reuniones por horas, en el 12 de Mill Street, en Aldermere. La recepción abre de lunes a viernes, de 8 a 18 horas. El wifi, el té y el café están incluidos en todos los precios. Venga a vernos, o llámenos si tiene alguna pregunta.',
        'ar' => 'نؤجر مكاتب باليوم وغرف اجتماعات بالساعة في 12 شارع ميل في ألديرمير. مكتب الاستقبال مفتوح من الاثنين إلى الجمعة، من الثامنة صباحا حتى السادسة مساء. الإنترنت والشاي والقهوة مشمولة في كل سعر. تفضلوا بزيارتنا، أو اتصلوا بنا إن كان لديكم سؤال.',
    ];

    /**
     * What earlier demos stored. A page that still has it is one that nobody wrote.
     *
     * @var array<string, string>
     */
    private const array EARLIER_SAMPLES = [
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

        return array_any([...array_values(self::SAMPLES), ...array_values(self::EARLIER_SAMPLES)], static fn (string $sample): bool => str_starts_with($sample . ' ', $matches[1] . ' '));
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
