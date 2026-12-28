<?php

declare(strict_types=1);

namespace Capell\DemoKit\Console\Commands;

use Capell\DemoKit\Actions\InstallKitchenSinkDemoPageAction;
use Capell\DemoKit\Console\Commands\Concerns\GuardsAgainstProduction;
use Capell\LayoutBuilder\Support\Creator\KeptRecords;
use Illuminate\Console\Command;

final class KitchenSinkDemoCommand extends Command
{
    use GuardsAgainstProduction;

    protected $signature = 'capell:demo-kit-kitchen-sink
        {--allow-production} {--allow-non-local}';

    protected $description = 'Install the Kitchen Sink Demo Page CMS reference fixture.';

    public function handle(): int
    {
        if (! $this->passesProductionGuard()) {
            return Command::FAILURE;
        }

        $page = null;
        $kept = KeptRecords::during(static function () use (&$page): void {
            $page = InstallKitchenSinkDemoPageAction::run();
        });

        $this->info(sprintf('Installed Kitchen Sink Demo Page: %s', $page?->name));

        foreach ($kept->lines() as $line) {
            $this->line($line);
        }

        return Command::SUCCESS;
    }
}
