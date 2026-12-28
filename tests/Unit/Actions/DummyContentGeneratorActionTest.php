<?php

declare(strict_types=1);

use Capell\DemoKit\Actions\DummyContentGeneratorAction;
use Capell\DemoKit\Support\WorkspaceDemoPages;

it('returns a non-empty html paragraph for supported languages', function (): void {
    $en = DummyContentGeneratorAction::run('en');
    $fr = DummyContentGeneratorAction::run('fr');
    $ar = DummyContentGeneratorAction::run('ar');

    expect($en)->toBeString()->not()->toBe('')
        ->and($en)->toStartWith('<p>')->toEndWith('</p>')
        ->and($fr)->toBeString()->not()->toBe('')
        ->and($fr)->toStartWith('<p>')->toEndWith('</p>')
        ->and($ar)->toBeString()->not()->toBe('')
        ->and($ar)->toStartWith('<p>')->toEndWith('</p>')
        ->and($en)->toContain('<strong>')->and($fr)->toContain('<strong>')
        ->and($ar)->toContain('<strong>')
        ->and(demoKitFirstSentence($fr))->not->toBe(demoKitFirstSentence($en))
        ->and(strip_tags($ar))->toMatch('/\p{Arabic}/u');

});

it('falls back to english for unknown languages', function (): void {
    $english = DummyContentGeneratorAction::run('en');
    $unknownHtml = DummyContentGeneratorAction::run('xx');

    $englishFirstSentence = demoKitFirstSentence($english);
    $unknownFirstSentence = demoKitFirstSentence($unknownHtml);

    expect($unknownHtml)->toBeString()->not()->toBe('')
        ->and($unknownHtml)->toStartWith('<p>')->toEndWith('</p>')
        ->and($unknownHtml)->toContain('<strong>')
        ->and($englishFirstSentence)->not->toBeFalse()
        ->and($unknownFirstSentence)->toBe($englishFirstSentence);
});

it('knows its own text from somebody else\'s', function (string $language): void {
    // Both the number of sentences and the word in bold are drawn by lot.
    foreach (range(1, 20) as $ignored) {
        expect(DummyContentGeneratorAction::wrote(DummyContentGeneratorAction::run($language)))->toBeTrue();
    }

    expect(DummyContentGeneratorAction::wrote(DummyContentGeneratorAction::run($language) . '<p>Ring us first.</p>'))->toBeFalse()
        ->and(DummyContentGeneratorAction::wrote('<p>Ring us first.</p>'))->toBeFalse()
        ->and(DummyContentGeneratorAction::wrote(''))->toBeFalse();
})->with(['en', 'fr', 'de', 'it', 'es', 'ar']);

it('knows what each earlier demo stored on its contact page', function (string $second): void {
    $first = '<p>Send a message about your CMS project, migration, integration work, or support needs.</p>';

    expect(WorkspaceDemoPages::wroteContactText($first . "\n<p>" . $second . '</p>'))->toBeTrue()
        ->and(WorkspaceDemoPages::wroteContactText($first . '<p>' . $second . '</p>'))->toBeTrue()
        ->and(WorkspaceDemoPages::wroteContactText($first . '<p>Ring us first.</p>'))->toBeFalse();
})->with([
    'The layout separates introduction copy, routing cards, and form fields so qualification can change without rebuilding the template.',
    'A clear contact page keeps the next step simple without sending visitors through child pages.',
]);

function demoKitFirstSentence(string $html): string|false
{
    return strtok(strip_tags($html), '.');
}
