<?php

declare(strict_types=1);

namespace Capell\DemoKit\Support;

use Capell\DemoKit\Actions\DummyContentGeneratorAction;

/**
 * The words of every page of the demo besides its home page: the prices, what is included, who works there, how to book
 * and what to know before a visit. They belong to the same place as {@see HomepageDemoContent}, so its prices, address and hours are repeated here.
 */
final class WorkspaceDemoPages
{
    /**
     * Every page of the firm besides its home page, in the order in which a smaller demo leaves them out, each with the
     * pages under it.
     *
     * @var array<string, list<string>>
     */
    public const array PAGES = [
        'Contact' => ['Getting Here'],
        'Pricing' => [],
        self::GOOD_TO_KNOW => [],
        'Services' => ['Desks', 'Meeting Rooms', 'Computer Help'],
        'About Us' => ['Team', 'Testimonials'],
        'Projects' => [],
    ];

    /** The practical page of the demo. It was called Resources before. */
    public const string GOOD_TO_KNOW = 'Good to know';

    public const string EMAIL = 'hello@tanyard.example';

    /** From the numbers that Ofcom keeps free for invented places. */
    public const string PHONE = '01632 960144';

    /** The same number, for a site in another language. */
    public const string PHONE_FROM_ABROAD = '+44 1632 960144';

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
            'Services' => [
                'You can come once or every week. Nobody signs a contract, and you pay as you leave.',
            ],
            'Desks' => [
                'We have 24 desks in two bright rooms on the ground floor. Nobody has a fixed place, so sit where you like.',
            ],
            'Meeting Rooms' => [
                'Interviews, training days, choir committees: people use our five rooms for all sorts of things.',
            ],
            'Computer Help' => [
                'You do not have to rent a desk. Bring the laptop, its charger and the question.',
            ],
            'Getting Here' => [
                'Look for the green door between the bakery and the bookshop.',
            ],
            'About Us' => [
                'The building was a leather works until 1968, and then a carpet shop. We opened it again in 2017, with six desks and one kettle.',
                'Some of the people who came in the first month still come on Tuesdays.',
            ],
            'Team' => [
                'Whoever is at the front desk can book you in, find you a cable or tell you where to have lunch.',
            ],
            'Testimonials' => [
                'We ask everybody the same thing on their way out: what should we do better?',
            ],
            'Projects' => [
                'Now and then somebody shows us what they have been working on. These are three we are proud to have housed.',
            ],
            'Blog' => [
                'Short pieces from the front desk: what is new, what is on, and what people have asked us this month.',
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
            'Services' => 'A desk for the day, a room for the hour, and help with your computer.',
            'Desks' => '£14 a day, with everything you need on the desk.',
            'Meeting Rooms' => 'Five rooms, for two to twelve people.',
            'Computer Help' => 'Free, every Thursday from 2pm to 4pm.',
            'Getting Here' => '12 Mill Street, five minutes’ walk from the station.',
            'About Us' => 'A quiet place to work in the middle of Aldermere.',
            'Team' => 'Four people, and usually two of them at the front desk.',
            'Testimonials' => 'What people say about working here.',
            'Projects' => 'Things that were made at our desks.',
            'Blog' => 'News from 12 Mill Street.',
            default => null,
        };
    }

    /** Whether the firm has a page with this name. */
    public static function has(mixed $name): bool
    {
        return is_string($name) && (isset(self::PAGES[$name]) || in_array($name, array_merge(...array_values(self::PAGES)), true));
    }

    /** The photograph that belongs to the page, by its name in {@see HomepageDemoImages}, or null when it has none. */
    public static function picture(string $name): ?string
    {
        return match ($name) {
            'Desks' => 'desk',
            'Meeting Rooms' => 'room',
            'About Us' => 'lounge',
            default => null,
        };
    }

    /** @return array{variant: string, title: string, ...<string, mixed>}|null The section of the page, or null when the page is not one of these. */
    public static function section(string $name): ?array
    {
        return self::sectionInTheMenu($name) ?? self::sectionBelow($name);
    }

    /** @return array{variant: string, title: string, ...<string, mixed>}|null */
    private static function sectionInTheMenu(string $name): ?array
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
                    ['label' => 'Calls', 'title' => 'Can I make phone calls?', 'copy' => 'Yes, in one of our two desk rooms. The other is quiet. For a long call, book a small meeting room.'],
                    ['label' => 'Food', 'title' => 'Can I bring my lunch?', 'copy' => 'Yes. The kitchen has a fridge and a microwave, and tea and coffee are free.'],
                    ['label' => 'Getting in', 'title' => 'Can I get in with a wheelchair?', 'copy' => 'Yes. The entrance is step-free, and the desks and meeting rooms are on the ground floor.'],
                    ['label' => 'Getting here', 'title' => 'Where can I park?', 'copy' => 'We have no car park of our own. The one on Bridge Road is three minutes away on foot, and there are covered bike racks at our door.'],
                ],
                'cta' => ['label' => 'Send us a message', 'href' => '/contact'],
            ],
            'Services' => [
                'variant' => 'services-workbench',
                'layout' => 'services-workbench',
                'eyebrow' => 'What you can book',
                'title' => 'Three things we do',
                'intro' => 'Wi-Fi, tea and coffee come with all of them.',
                'items' => [
                    ['label' => 'Desks', 'title' => '£14 a day', 'copy' => 'A lamp, two sockets and a locker. The printer is down the hall.'],
                    ['label' => 'Meeting rooms', 'title' => 'From £12 an hour', 'copy' => 'Each room has a table, a screen and a whiteboard, and a door that shuts.'],
                    ['label' => 'Computer help', 'title' => 'Free on Thursdays', 'copy' => 'One of us sits down with you between 2pm and 4pm.'],
                ],
                'metrics' => [
                    ['value' => '24', 'label' => 'desks'],
                    ['value' => '5', 'label' => 'meeting rooms'],
                    ['value' => '10', 'label' => 'hours a day, Monday to Friday'],
                    ['value' => '0', 'label' => 'contracts to sign'],
                ],
                'steps_title' => 'How to book',
                'steps' => [
                    ['label' => '1', 'title' => 'Tell us the day', 'copy' => 'Send a message or ring the front desk, the day before if you can.'],
                    ['label' => '2', 'title' => 'Hear what is free', 'copy' => 'You have an answer the same day.'],
                    ['label' => '3', 'title' => 'Come in', 'copy' => 'We show you round. It takes about five minutes.'],
                    ['label' => '4', 'title' => 'Pay as you leave', 'copy' => 'By card, and the receipt comes by email.'],
                ],
                'cta' => ['label' => 'See all prices', 'href' => '/pricing'],
            ],
            'About Us' => [
                'variant' => 'about-the-house',
                'layout' => 'proof-board',
                'eyebrow' => 'About us',
                'title' => 'An old leather works with good light',
                'intro' => 'We wanted a place in town where you can work for a day without joining a club.',
                'image' => 'lounge',
                'items' => [
                    ['label' => 'Since 2017', 'title' => 'Six desks became 24', 'copy' => 'We grew into the rooms next door one at a time.'],
                    ['label' => 'Who comes', 'title' => 'Translators, students, bookkeepers', 'copy' => 'And a beekeeper who does the paperwork here in winter.'],
                    ['label' => 'Our own', 'title' => 'Four of us run it', 'copy' => 'Nobody above us sets the prices, so they have only changed twice.'],
                    ['label' => 'Neighbours', 'title' => 'Bakery left, bookshop right', 'copy' => 'You will smell the first one from your desk.'],
                ],
                'cta' => ['label' => 'Come and have a look', 'href' => '/contact'],
            ],
            'Projects' => [
                'variant' => 'project-index',
                'layout' => 'project-index',
                'eyebrow' => 'Made here',
                'title' => 'Three things that started at a desk',
                'intro' => 'Each has a copy on the shelf by the front desk.',
                'items' => [
                    ['label' => 'A book', 'title' => 'Forty soups for a cold kitchen', 'copy' => 'Written on Tuesdays over two winters. We tasted about half of them.'],
                    ['label' => 'A map', 'title' => 'The footpaths of Aldermere', 'copy' => 'Six volunteers walked every one, and drew the map in our large room.'],
                    ['label' => 'A timetable', 'title' => 'Every bus on one sheet', 'copy' => 'Made by a student who had missed the last one. The library prints it now.'],
                ],
                'cta' => ['label' => 'Take a desk for a day', 'href' => '/contact'],
            ],
            default => null,
        };
    }

    /** @return array{variant: string, title: string, ...<string, mixed>}|null */
    private static function sectionBelow(string $name): ?array
    {
        return match ($name) {
            'Desks' => [
                'variant' => 'desk-details',
                'layout' => 'proof-board',
                'eyebrow' => 'Desks',
                'title' => 'What you find on the day',
                'intro' => 'Doors open at 8am. The seats by the window go first.',
                'image' => 'desk',
                'items' => [
                    ['label' => 'On the desk', 'title' => 'A lamp and two sockets', 'copy' => 'The password for the Wi-Fi is on a card beside the lamp.'],
                    ['label' => 'Included', 'title' => 'A locker and the printer', 'copy' => 'Take the key at the front desk and give it back when you go.'],
                    ['label' => 'In the kitchen', 'title' => 'Tea, coffee and a fridge', 'copy' => 'Bring your lunch, or ask us which café is open.'],
                    ['label' => 'Quiet', 'title' => 'One room without calls', 'copy' => 'In the other, a short call at your desk is fine.'],
                ],
                'cta' => ['label' => 'Book a desk', 'href' => '/contact'],
            ],
            'Meeting Rooms' => [
                'variant' => 'room-details',
                'layout' => 'proof-board',
                'eyebrow' => 'Meeting rooms',
                'title' => 'Which room do you need?',
                'intro' => 'Count the people, and add fifteen minutes to set up.',
                'image' => 'room',
                'items' => [
                    ['label' => 'Two to four people', 'title' => '£12 an hour', 'copy' => 'We have three small rooms. They suit an interview, or an afternoon with one client.'],
                    ['label' => 'Up to twelve people', 'title' => '£24 an hour', 'copy' => 'We have two large rooms. Ten is comfortable if you want to work in groups.'],
                    ['label' => 'In every room', 'title' => 'A screen and a whiteboard', 'copy' => 'We have the cables, and pens that still write.'],
                    ['label' => 'Lunch', 'title' => 'From the bakery next door', 'copy' => 'Tell us the day before and we will fetch it. You pay what they charge.'],
                ],
                'cta' => ['label' => 'Book a room', 'href' => '/contact'],
            ],
            'Computer Help' => [
                'variant' => 'help-questions',
                'layout' => 'faq-support',
                'eyebrow' => 'Thursdays',
                'title' => 'What people bring us',
                'intro' => 'These come up nearly every week.',
                'items' => [
                    ['label' => 'Speed', 'title' => 'Why is my laptop so slow?', 'copy' => 'Restart it first. If that does not help, we look at how full the disk is.'],
                    ['label' => 'Photographs', 'title' => 'Are my photographs safe?', 'copy' => 'Only if there are two copies in two places. We can show you how to make the second one.'],
                    ['label' => 'Email', 'title' => 'Is this message real?', 'copy' => 'Bring it along and we will look at it together. Until then, do not use the link in it.'],
                    ['label' => 'Repairs', 'title' => 'Can you mend a broken screen?', 'copy' => 'No, but we know two people in town who can.'],
                ],
                'cta' => ['label' => 'Ask us something', 'href' => '/contact'],
            ],
            'Getting Here' => [
                'variant' => 'ways-to-come',
                'layout' => 'proof-board',
                'eyebrow' => 'Getting here',
                'title' => 'Four ways to come',
                'intro' => 'If you get lost, ring us and we will come out and wave.',
                'items' => [
                    ['label' => 'By train', 'title' => 'Aldermere station', 'copy' => 'Leave by the front, cross the bridge and take the second street on the left.'],
                    ['label' => 'By bus', 'title' => 'Stop at Market Square', 'copy' => 'Mill Street starts behind the town hall.'],
                    ['label' => 'By bike', 'title' => 'Covered racks at the door', 'copy' => 'There is a pump at the front desk.'],
                    ['label' => 'By car', 'title' => 'The car park on Bridge Road', 'copy' => 'We have none of our own. It is three minutes on foot, and level all the way.'],
                ],
                'cta' => ['label' => 'Telephone and email', 'href' => '/contact'],
            ],
            'Team' => [
                'variant' => 'team-capability',
                'layout' => 'proof-board',
                'eyebrow' => 'Who works here',
                'title' => 'The people you will meet',
                'intro' => 'Ask any of us. If we do not know, we know who does.',
                'items' => [
                    ['label' => 'Front desk', 'title' => 'Maggie Orme', 'copy' => 'Opens up at 8am and knows every regular by name. Started this place with Ruth in 2017.'],
                    ['label' => 'Rooms and bookings', 'title' => 'Tom Adeyemi', 'copy' => 'Sets out the chairs, finds the right cable and answers most of the messages.'],
                    ['label' => 'Computer help', 'title' => 'Sunil Pathak', 'copy' => 'Taught at the college for twenty years. Has heard your question before and does not mind.'],
                    ['label' => 'Accounts and repairs', 'title' => 'Ruth Calder', 'copy' => 'Sends the receipts, and mends the taps.'],
                ],
                'cta' => ['label' => 'Say hello', 'href' => '/contact'],
            ],
            'Testimonials' => [
                'variant' => 'testimonial-proof',
                'layout' => 'quote-board',
                'eyebrow' => 'In their words',
                'title' => 'What people tell us',
                'intro' => 'We changed the chairs because of the third one.',
                'items' => [
                    ['label' => 'Nadia, translator', 'title' => '“I get more done in one day here”', 'copy' => 'At home there is always washing. Here I sit down at nine and look up at noon.'],
                    ['label' => 'Owen, runs a small charity', 'title' => '“Twelve of us, and it just worked”', 'copy' => 'We had the large room for a morning. The screen was on before we arrived.'],
                    ['label' => 'Priya, student', 'title' => '“Lovely place, hard chairs”', 'copy' => 'I said so in March. By May there were new ones.'],
                    ['label' => 'Frank, retired', 'title' => '“Sunil found my photographs”', 'copy' => 'Eleven years of them. I came for the free help and stayed for the coffee.'],
                ],
                'cta' => ['label' => 'Book a visit', 'href' => '/contact'],
            ],
            default => null,
        };
    }
}
