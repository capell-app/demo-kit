@php
    use Capell\DemoKit\Actions\BuildDemoPageContentViewDataAction;
@endphp

@props([
    'container',
    'containerKey',
    'containerWidth' => null,
    'loop',
    'pageRecord' => null,
    'widget',
    'widgetData' => [],
])

@php
    $demoPageContentData = BuildDemoPageContentViewDataAction::run($pageRecord, $widget, $containerKey, $widgetData);
@endphp

{{-- The frame gives the page its width, the same as the header and the footer, and the theme its background. --}}
<x-capell-theme-foundation::widget.wrapper
    :$container
    :$containerKey
    :$containerWidth
    :index="$loop->index"
    :$widget
    class="capell-widget-demo-page-content"
    tag="section"
>
    @once
        {{-- prettier-ignore-start --}}
        <style>
            .capell-demo-page {
                --demo-ink: var(--foundation-heading-fg, #1c1917);
                --demo-text: var(--foundation-body-fg, #44403c);
                --demo-line: var(--foundation-border, #e7e5e4);
                --demo-card: var(--foundation-card-bg, #ffffff);
                container-type: inline-size;
                color: var(--demo-text);
                font-size: 1rem;
                line-height: 1.7;
                overflow-wrap: break-word;
            }

            .capell-demo-page:not(:has(.capell-demo-page-section)) {
                padding-bottom: 3rem;
            }

            .capell-demo-page-section :where(h2, h3, p, ol, ul, dl, dd) {
                margin: 0;
                padding: 0;
            }

            .capell-demo-page-section :where(h2, h3, dt, summary) {
                color: var(--demo-ink);
                text-wrap: balance;
            }

            .capell-demo-page-section {
                display: grid;
                grid-template-columns: minmax(0, 1fr);
                gap: 2rem;
                padding-block: 2rem 3rem;
            }

            .capell-demo-page-intro {
                display: grid;
                align-content: start;
                gap: 0.75rem;
                min-width: 0;
                max-width: 42rem;
            }

            .capell-demo-page-intro h2 {
                font-size: clamp(1.75rem, 1.4rem + 1.6cqi, 2.5rem);
                font-weight: 700;
                line-height: 1.12;
            }

            .capell-demo-page-intro p:last-of-type {
                font-size: 1.125rem;
            }

            .capell-demo-page .capell-demo-page-label {
                color: var(--demo-text);
                font-size: 0.875rem;
                font-weight: 600;
                line-height: 1.4;
            }

            .capell-demo-page-picture {
                width: 100%;
                height: auto;
                aspect-ratio: 3 / 2;
                border-radius: var(--foundation-image-radius, 0.75rem);
                object-fit: cover;
            }

            .capell-demo-page-body {
                display: grid;
                align-content: start;
                gap: 1.5rem;
                min-width: 0;
            }

            .capell-demo-page-cards {
                display: grid;
                grid-template-columns: repeat(
                    auto-fit,
                    minmax(min(100%, 17rem), 1fr)
                );
                gap: 1rem;
                list-style: none;
            }

            /* Four cards stand in one row or in two, so that none is left over. */
            @container (min-width: 36rem) {
                .capell-demo-page-cards:has(> :nth-child(4):last-child) {
                    grid-template-columns: repeat(2, minmax(0, 1fr));
                }
            }

            @container (min-width: 52rem) {
                .capell-demo-page-steps
                    .capell-demo-page-cards:has(> :nth-child(4):last-child) {
                    grid-template-columns: repeat(4, minmax(0, 1fr));
                }
            }

            .capell-demo-page-card,
            .capell-demo-page details {
                min-width: 0;
                padding: 1.25rem;
                border: 1px solid var(--demo-line);
                border-radius: var(--foundation-radius, 0.5rem);
                background: var(--demo-card);
            }

            .capell-demo-page-card {
                display: grid;
                align-content: start;
                gap: 0.5rem;
            }

            .capell-demo-page-card h3 {
                font-size: 1.25rem;
                font-weight: 700;
                line-height: 1.3;
            }

            .capell-demo-page-card h3.is-address {
                font-size: 1.125rem;
                overflow-wrap: anywhere;
            }

            .capell-demo-page-card h3 a {
                color: inherit;
                text-decoration: underline;
                text-underline-offset: 0.25em;
            }

            .capell-demo-page--pricing .capell-demo-page-card h3 {
                font-size: 1.75rem;
            }

            .capell-demo-page--pricing .capell-demo-page-steps h3 {
                font-size: 1.25rem;
            }

            .capell-demo-page-facts {
                display: grid;
                grid-template-columns: repeat(
                    auto-fit,
                    minmax(min(100%, 9rem), 1fr)
                );
                gap: 1rem;
                padding-block: 1.25rem;
                border-block: 1px solid var(--demo-line);
            }

            .capell-demo-page-facts div {
                display: flex;
                flex-direction: column-reverse;
                justify-content: flex-end;
                min-width: 0;
            }

            .capell-demo-page-facts dd {
                color: var(--demo-ink);
                font-size: 2rem;
                font-weight: 700;
                line-height: 1.2;
            }

            .capell-demo-page-facts dt {
                color: var(--demo-text);
                font-size: 0.9375rem;
            }

            .capell-demo-page-questions {
                display: grid;
                gap: 0.75rem;
                max-width: 48rem;
            }

            .capell-demo-page summary {
                cursor: pointer;
                font-size: 1.125rem;
                font-weight: 700;
                line-height: 1.4;
            }

            .capell-demo-page details p {
                margin-top: 0.75rem;
            }

            .capell-demo-page-steps {
                display: grid;
                gap: 1rem;
            }

            .capell-demo-page-steps > h2 {
                font-size: 1.5rem;
                font-weight: 700;
                line-height: 1.2;
            }

            .capell-demo-page .capell-demo-page-button {
                display: inline-flex;
                align-items: center;
                justify-content: center;
                justify-self: start;
                min-height: 3rem;
                padding: 0.5rem 1.25rem;
                border-radius: var(--foundation-radius, 0.5rem);
                background: var(--foundation-primary-action, #1c1917);
                color: var(--foundation-primary-action-fg, #ffffff);
                font-weight: 700;
                text-decoration: none;
            }

            .capell-demo-page .capell-demo-page-button:hover {
                text-decoration: underline;
                text-underline-offset: 0.25em;
            }

            .capell-demo-page .capell-demo-page-button:focus-visible,
            .capell-demo-page summary:focus-visible {
                outline: 2px solid var(--foundation-focus-ring, currentColor);
                outline-offset: 3px;
            }

            /* Words and cards stand beside each other only where both have room. */
            @container (min-width: 64rem) {
                .capell-demo-page-section.is-split {
                    grid-template-columns: minmax(0, 2fr) minmax(0, 3fr);
                    column-gap: 3rem;
                    align-items: start;
                }

                .capell-demo-page-section.is-split
                    > .capell-demo-page-facts,
                .capell-demo-page-section.is-split
                    > .capell-demo-page-steps {
                    grid-column: 1 / -1;
                }
            }
        </style>
        {{-- prettier-ignore-end --}}
    @endonce

    <div
        class="capell-demo-page capell-demo-page--{{ $demoPageContentData->pageSlug }}"
    >
        @if (! $demoPageContentData->hasVisibleHero && $demoPageContentData->pageName !== '')
            <h1 class="sr-only">{{ $demoPageContentData->pageName }}</h1>
        @endif

        @if ($demoPageContentData->content)
            <x-capell::content
                class="pt-8"
                :content="$demoPageContentData->content"
                :content-type="$demoPageContentData->contentStructure"
                :title="null"
                width="content"
            />
        @endif

        @if ($demoPageContentData->hasAssetSections)
            @include('capell-demo-kit::components.widget.demo-page-content-assets', [
                'sections' => $demoPageContentData->assetSections,
            ])
        @endif
    </div>
</x-capell-theme-foundation::widget.wrapper>
