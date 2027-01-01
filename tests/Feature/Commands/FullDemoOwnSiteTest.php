<?php

declare(strict_types=1);

use Capell\Core\Models\Page;
use Capell\Core\Models\Site;
use Capell\Core\Support\Creator\PageCreator;
use Capell\DemoKit\LayoutBuilder\Actions\CreateLayoutBuilderDemoSiteAction;
use Capell\DemoKit\Support\Creator\DemoCreator;
use Illuminate\Contracts\Foundation\Application;

beforeEach(function (): void {
    config()->set('capell-demo-kit.kitchen_sink.target_widget_count', 12);
    config()->set('capell-demo-kit.kitchen_sink.eager_widget_limit', 11);
    config()->set('capell-demo-kit.kitchen_sink.context_page_count', 4);
    config()->set('capell-demo-kit.kitchen_sink.context_asset_limit', 4);
});

it('puts no page of the demo on the default site of the owner', function (): void {
    // Outcome: the site of the owner holds no page of the demo, which is on its own site
    $ownSite = Site::factory()->default()->withTranslations()->create(['name' => 'Our Own Site']);
    CreateLayoutBuilderDemoSiteAction::shouldRun()->once()->andReturn(true);
    app()->bind(PageCreator::class, function (): PageCreator {
        $mock = Mockery::mock(PageCreator::class . '[createHomePage,createErrorPage]');
        $mock->shouldReceive('createHomePage')->andReturnUsing(fn (): Page => new Page);
        $mock->shouldReceive('createErrorPage')->andReturnUsing(fn (): Page => new Page);

        return $mock;
    });
    app()->bind(DemoCreator::class, function (Application $app, array $params): DemoCreator {
        $mock = Mockery::mock(DemoCreator::class . '[setupRelatedSites,createPage,setupSite]', [$params['url'], $params['author']]);
        $mock->shouldReceive('setupRelatedSites')->andReturnNull();
        $mock->shouldReceive('createPage')->andReturnUsing(fn (): Page => new Page);
        $mock->shouldReceive('setupSite')->andReturnNull();

        return $mock;
    });

    capell_artisan('capell:demo-kit-full-demo', [
        '--url' => 'https://demo.example.test',
        '--languages' => 'en',
        '--sites' => 'Harbour Digital',
        '--skip-package-demos' => true,
        '--skip-demo-users' => true,
        '--force' => true,
    ])->assertExitCode(0);

    $demoSite = Site::query()->where('name', 'Harbour Digital')->sole();

    expect(Page::query()->where('site_id', $ownSite->getKey())->exists())->toBeFalse()
        ->and(Page::query()->where('site_id', $demoSite->getKey())->where('name', 'Kitchen Sink Demo Page')->exists())->toBeTrue();
});
