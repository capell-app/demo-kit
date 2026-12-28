<?php

declare(strict_types=1);

namespace Capell\DemoKit\Support;

use Capell\DemoKit\Actions\DummyContentGeneratorAction;

/**
 * The words of the pages that the demo's home page leads to: the prices, how to get in touch and what to know before a
 * visit. They belong to the same place as {@see HomepageDemoContent}, so its prices, address and hours are repeated here.
 */
final class WorkspaceDemoPages
{
    /** The practical page of the demo. It was called Resources before. */
    public const string GOOD_TO_KNOW = 'Good to know';

    public const string EMAIL = 'hello@tanyard.example';

    /** From the numbers that Ofcom keeps free for invented places. */
    public const string PHONE = '01632 960144';

    /** What earlier demos stored as the text of their Contact page. */
    private const array EARLIER_CONTACT_PARAGRAPHS = [
        [
            'Send a message about your CMS project, migration, integration work, or support needs.',
            'The layout separates introduction copy, routing cards, and form fields so qualification can change without rebuilding the template.',
        ],
        [
            'Send a message about your CMS project, migration, integration work, or support needs.',
            'A clear contact page keeps the next step simple without sending visitors through child pages.',
        ],
    ];

    /** Whether the text of a Contact page is what a demo stored there, now or earlier, and not somebody's own. */
    public static function wroteContactText(string $content): bool
    {
        // An editor that saves the page may set the space between two paragraphs in its own way.
        $text = (string) preg_replace('/>\s+</', '><', trim($content));
        $written = array_map(
            static fn (array $paragraphs): string => implode('', array_map(static fn (string $paragraph): string => '<p>' . e($paragraph) . '</p>', $paragraphs)),
            [self::paragraphs('Contact'), ...self::EARLIER_CONTACT_PARAGRAPHS],
        );

        return in_array($text, $written, true) || DummyContentGeneratorAction::wrote($content);
    }

    /** @return list<string> The paragraphs that open the page, or none when the page is not one of these. */
    public static function paragraphs(string $name): array
    {
        return match ($name) {
            'Pricing' => [
                'There is no contract. Wi-Fi, tea and coffee are included in every price.',
            ],
            'Contact' => [
                'Come and have a look round, or send us a message.',
            ],
            self::GOOD_TO_KNOW => [
                'You do not have to join anything. Come for a day and see if it suits you.',
            ],
            default => [],
        };
    }

    /** The line under the title in the opening of the page. The words of the page itself do not repeat it. */
    public static function opening(string $name): ?string
    {
        return match ($name) {
            'Pricing' => 'Pay for the time you use.',
            self::GOOD_TO_KNOW => 'What people ask us before their first visit.',
            default => null,
        };
    }

    /** @return array{variant: string, title: string, ...<string, mixed>}|null The section of the page, or null when the page is not one of these. */
    public static function section(string $name): ?array
    {
        return match ($name) {
            'Pricing' => [
                'variant' => 'pricing-matrix',
                'layout' => 'pricing-matrix',
                'eyebrow' => 'Prices',
                'title' => 'Desks and meeting rooms',
                'intro' => 'We are open Monday to Friday, 8am to 6pm.',
                'items' => [
                    ['label' => 'Desk', 'title' => '£14 a day', 'copy' => 'Take any free desk when you arrive. A locker and the printer are included.'],
                    ['label' => 'Small meeting room', 'title' => '£12 an hour', 'copy' => 'For two to four people. We have three, each with a table, a screen and a whiteboard.'],
                    ['label' => 'Large meeting room', 'title' => '£24 an hour', 'copy' => 'For up to twelve people. We have two, each with a table, a screen and a whiteboard.'],
                ],
                'steps' => [
                    ['label' => 'Booking', 'title' => 'Book the day before', 'copy' => 'Send us a message or ring the front desk. We reply the same day and tell you what is free.'],
                    ['label' => 'Paying', 'title' => 'Pay as you leave', 'copy' => 'Pay by card. We email you the receipt.'],
                    ['label' => 'Computer help', 'title' => 'Free on Thursdays', 'copy' => 'Bring your laptop between 2pm and 4pm, and one of us will sit down with you.'],
                ],
                'cta' => ['label' => 'Book a visit', 'href' => '/contact'],
            ],
            'Contact' => [
                'variant' => 'contact-routing',
                'layout' => 'contact-routing',
                'eyebrow' => 'Contact',
                'title' => 'Come and see us',
                'intro' => 'Come and have a look round, or send us a message. We reply the same day.',
                'items' => [
                    ['label' => 'Address', 'title' => '12 Mill Street, Aldermere', 'copy' => 'Five minutes’ walk from the station. The entrance is step-free, and the bike racks are covered.'],
                    ['label' => 'Opening hours', 'title' => 'Monday to Friday', 'copy' => '8am to 6pm. We are closed at weekends and on bank holidays.'],
                    ['label' => 'Telephone', 'title' => self::PHONE, 'copy' => 'Ring the front desk while we are open.', 'href' => 'tel:' . str_replace(' ', '', self::PHONE)],
                    ['label' => 'Email', 'title' => self::EMAIL, 'copy' => 'Tell us the day, and how many of you there are.', 'href' => 'mailto:' . self::EMAIL],
                ],
            ],
            self::GOOD_TO_KNOW => [
                'variant' => 'faq-support',
                'layout' => 'faq-support',
                'eyebrow' => 'Before you come',
                'title' => 'Questions people ask',
                'intro' => 'If yours is not here, ask at the front desk or send us a message.',
                'items' => [
                    ['label' => 'Booking', 'title' => 'Do I have to book?', 'copy' => 'No. Most people book the day before, but if a desk or a room is free you can have it.'],
                    ['label' => 'Wi-Fi', 'title' => 'How do I get on the Wi-Fi?', 'copy' => 'The password is on a card on every desk and in every meeting room.'],
                    ['label' => 'Calls', 'title' => 'Can I make phone calls?', 'copy' => 'Yes. Short calls are fine at your desk. For a long one, ask us for a free room.'],
                    ['label' => 'Food', 'title' => 'Can I bring my lunch?', 'copy' => 'Yes. The kitchen has a fridge and a microwave, and tea and coffee are free.'],
                    ['label' => 'Getting in', 'title' => 'Can I get in with a wheelchair?', 'copy' => 'Yes. The entrance is step-free, and the desks and meeting rooms are on the ground floor.'],
                    ['label' => 'Getting here', 'title' => 'Where can I park?', 'copy' => 'We have no car park. There are covered bike racks at the door, and the station is five minutes’ walk away.'],
                ],
                'cta' => ['label' => 'Send us a message', 'href' => '/contact'],
            ],
            default => null,
        };
    }
}
