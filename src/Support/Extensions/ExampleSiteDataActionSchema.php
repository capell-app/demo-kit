<?php

declare(strict_types=1);

namespace Capell\DemoKit\Support\Extensions;

use Capell\DemoKit\Support\DemoContentPool;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TagsInput;
use Filament\Forms\Components\TextInput;
use Illuminate\Support\Str;
use Locale;

final class ExampleSiteDataActionSchema
{
    /**
     * @return array<int, mixed>
     */
    public function schema(): array
    {
        return [
            Radio::make('profile')
                ->label(__('capell-demo-kit::actions.profile'))
                ->options([
                    'recommended' => __('capell-demo-kit::actions.profile_recommended'),
                    'custom' => __('capell-demo-kit::actions.profile_custom'),
                ])
                ->default('recommended')
                ->live(),
            TextInput::make('url')
                ->label(__('capell-admin::form.url'))
                ->default(config('app.url'))
                ->visible(fn (callable $get): bool => $get('profile') === 'custom')
                ->required(fn (callable $get): bool => $get('profile') === 'custom')
                ->url(),
            Select::make('languages')
                ->label(__('capell-admin::form.languages'))
                ->helperText(__('capell-demo-kit::actions.demo_languages_help'))
                ->options($this->demoLanguages())
                ->multiple()
                ->visible(fn (callable $get): bool => $get('profile') === 'custom'),
            TagsInput::make('sites')
                ->label(__('capell-demo-kit::actions.site_names'))
                ->placeholder(__('capell-demo-kit::actions.site_names_placeholder'))
                ->helperText(__('capell-demo-kit::actions.site_names_help'))
                // The demo commands take the names as one list with commas, so a comma ends a name here too.
                ->splitKeys([','])
                ->nestedRecursiveRules(['string', 'max:100', 'not_regex:/,/'])
                ->visible(fn (callable $get): bool => $get('profile') === 'custom'),
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public function options(array $data): array
    {
        if (($data['profile'] ?? 'recommended') !== 'custom') {
            return [];
        }

        return collect($data)->except('profile')->all();
    }

    /** @return array<string, string> */
    private function demoLanguages(): array
    {
        return collect(array_keys(new DemoContentPool()->languages()))
            ->mapWithKeys(static fn (string $code): array => [$code => Str::ucfirst((string) Locale::getDisplayLanguage($code, app()->getLocale()))])
            ->all();
    }
}
