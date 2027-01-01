<?php

declare(strict_types=1);

namespace Capell\DemoKit\Data;

/** What a reset did: how many sites went to the bin, and which ones stayed. */
final readonly class DemoSitesResetData
{
    /**
     * @param  list<string>  $adopted  Sites that were somebody's own before the demo.
     * @param  list<string>  $unrecorded  Sites that nothing says the demo made.
     */
    public function __construct(
        public int $deleted,
        public array $adopted = [],
        public array $unrecorded = [],
    ) {}

    /** @return list<string> One line for each site that stayed. */
    public function lines(): array
    {
        return [
            ...array_map(static fn (string $name): string => (string) __('capell-demo-kit::actions.reset_left_adopted', ['name' => $name]), $this->adopted),
            ...array_map(static fn (string $name): string => (string) __('capell-demo-kit::actions.reset_left_unrecorded', ['name' => $name]), $this->unrecorded),
        ];
    }
}
