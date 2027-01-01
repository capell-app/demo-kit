<?php

declare(strict_types=1);

use Capell\Core\Facades\CapellCore;
use Capell\Core\Models\Page;
use Capell\Core\Models\Site;
use Capell\Core\Support\Creator\PageCreator;
use Capell\DemoKit\Support\Creator\DemoCreator;
use Capell\Tests\Fixtures\Models\User;
use Illuminate\Contracts\Foundation\Application;

it('finishes a staging demo without the people whose password is public', function (): void {
    CapellCore::forcePackageInstalled('capell-app/layout-builder', false);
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
    $originalEnvironment = app()->make('env');
    app()->detectEnvironment(static fn (): string => 'staging');

    try {
        capell_artisan('capell:admin-demo', [
            '--url' => 'https://staging.example.test',
            '--languages' => 'en',
            '--sites' => 'Harbour Digital,Summit Works',
            '--allow-non-local' => true,
        ])->assertExitCode(0);
    } finally {
        app()->detectEnvironment(static fn (): string => is_string($originalEnvironment) ? $originalEnvironment : 'testing');
    }

    expect(Site::query()->whereIn('name', ['Harbour Digital', 'Summit Works'])->count())->toBe(2)
        ->and(User::query()->where('email', 'demo@example.com')->exists())->toBeFalse();
});
