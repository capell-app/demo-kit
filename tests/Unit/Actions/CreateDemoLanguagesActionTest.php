<?php

declare(strict_types=1);

use Capell\Core\Models\Language;
use Capell\DemoKit\Actions\CreateDemoLanguagesAction;

it('leaves a language the installation already has as its owner set it', function (): void {
    $german = Language::factory()
        ->forCountry('Deutsch (Österreich)', 'de_AT', 'de', 'at')
        ->create(['meta' => ['note' => 'ours']]);

    $languages = CreateDemoLanguagesAction::run(['de', 'fr']);

    expect($languages->pluck('code')->sort()->values()->all())->toBe(['de', 'fr'])
        ->and($german->refresh())
        ->name->toBe('Deutsch (Österreich)')
        ->locale->toBe('de_AT')
        ->flag->toBe('at')
        ->meta->toBe(['note' => 'ours']);
});
