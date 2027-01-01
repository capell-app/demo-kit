@props(['sections'])

@foreach ($sections as $section)
    @php
        $layout = $section['layout'] ?? $section['variant'];
        $items = $section['items'] ?? [];
        $metrics = $section['metrics'] ?? [];
        $steps = $section['steps'] ?? [];
        $stepsTitle = $section['steps_title'] ?? '';
        $image = $section['image'] ?? null;
        $cta = $section['cta'] ?? [];
        $areQuestions = $layout === 'faq-support';
        // An earlier demo's list of articles, which can be filtered, comes with its own button.
        $isLibrary = $layout === 'resources-library';
        // Prices, questions and the address have the full width, and so have three cards, which fill a row of their own.
        // The rest stands beside its heading.
        $isSplit = count($items) !== 3 && ! in_array($layout, ['pricing-matrix', 'faq-support', 'contact-routing', 'case-study', 'resources-library'], true);
    @endphp

    <section
        @class([
            'capell-demo-page-section',
            'capell-demo-page-section--' . $section['variant'],
            'is-split' => $isSplit,
        ])
    >
        <div class="capell-demo-page-intro">
            @if (($section['eyebrow'] ?? '') !== '')
                <p class="capell-demo-page-label">{{ $section['eyebrow'] }}</p>
            @endif

            <h2>{{ $section['title'] }}</h2>

            @if (($section['intro'] ?? '') !== '')
                <p>{{ $section['intro'] }}</p>
            @endif

            @if ($image !== null)
                <img
                    class="capell-demo-page-picture"
                    src="{{ $image['url'] }}"
                    alt="{{ $image['alt'] }}"
                    width="1200"
                    height="800"
                    loading="lazy"
                    decoding="async"
                />
            @endif
        </div>

        @if ($isLibrary)
            <livewire:capell-demo-kit.resources-library
                :items="$items"
                :filters="$section['filters'] ?? []"
                :cta="$cta"
            />
        @else
            <div class="capell-demo-page-body">
                @if ($areQuestions)
                    <div class="capell-demo-page-questions">
                        @foreach ($items as $item)
                            <details @if ($loop->first) open @endif>
                                <summary>{{ $item['title'] }}</summary>
                                <p>{{ $item['copy'] }}</p>
                            </details>
                        @endforeach
                    </div>
                @elseif ($items !== [])
                    <ul class="capell-demo-page-cards">
                        @foreach ($items as $item)
                            <li class="capell-demo-page-card">
                                <p class="capell-demo-page-label">{{ $item['label'] }}</p>
                                @if (($item['href'] ?? '') !== '')
                                    <h3 class="is-address">
                                        <a
                                            href="{{ $item['href'] }}"
                                            >{{ $item['title'] }}</a
                                        >
                                    </h3>
                                @else
                                    <h3>{{ $item['title'] }}</h3>
                                @endif
                                <p>{{ $item['copy'] }}</p>
                            </li>
                        @endforeach
                    </ul>
                @endif

                @if ($cta !== [] && $steps === [])
                    <a
                        class="capell-demo-page-button"
                        href="{{ $cta['href'] }}"
                        >{{ $cta['label'] }}</a
                    >
                @endif
            </div>

            @if ($metrics !== [])
                <dl class="capell-demo-page-facts">
                    @foreach ($metrics as $metric)
                        <div>
                            <dt>{{ $metric['label'] }}</dt>
                            <dd>{{ $metric['value'] }}</dd>
                        </div>
                    @endforeach
                </dl>
            @endif

            @if ($steps !== [])
                <div class="capell-demo-page-steps">
                    @if ($stepsTitle !== '')
                        <h2>{{ $stepsTitle }}</h2>
                    @endif

                    <ol class="capell-demo-page-cards">
                        @foreach ($steps as $step)
                            <li class="capell-demo-page-card">
                                <p class="capell-demo-page-label">{{ $step['label'] }}</p>
                                <h3>{{ $step['title'] }}</h3>
                                <p>{{ $step['copy'] }}</p>
                            </li>
                        @endforeach
                    </ol>

                    @if ($cta !== [])
                        <a
                            class="capell-demo-page-button"
                            href="{{ $cta['href'] }}"
                            >{{ $cta['label'] }}</a
                        >
                    @endif
                </div>
            @endif
        @endif
    </section>
@endforeach
