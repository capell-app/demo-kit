<?php

declare(strict_types=1);

use Capell\Core\Models\Language;
use Capell\Core\Models\Page;
use Capell\DemoKit\Support\KitchenSinkPublicLayoutWidgetPayloadContributor;
use Capell\LayoutBuilder\Models\Widget;
use Illuminate\Http\Response;
use Illuminate\Testing\TestResponse;

it('labels the kitchen sink email inputs with the shared glossary label', function (string $sectionKey): void {
    $widget = new Widget([
        'key' => 'kitchen-sink-forms',
        'meta' => ['sections' => [['key' => $sectionKey, 'heading' => 'Form example']]],
    ]);
    $html = resolve(KitchenSinkPublicLayoutWidgetPayloadContributor::class)
        ->html($widget, new Page, new Language, 'main', 1);

    TestResponse::fromBaseResponse(new Response($html))
        ->assertContainsElement('label[for="' . $sectionKey . '-email"]', ['text' => 'Email address'])
        ->assertContainsElement('input#' . $sectionKey . '-email', ['name' => 'email', 'type' => 'email']);
})->with(['form-field-demo', 'full-form']);
