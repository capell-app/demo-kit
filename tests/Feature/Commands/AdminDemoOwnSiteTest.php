<?php

declare(strict_types=1);

use Capell\Core\Facades\CapellCore;
use Capell\Core\Models\Page;
use Capell\Core\Models\Site;
use Capell\Core\Support\Creator\PageCreator;
use Capell\DemoKit\Actions\HasDemoSiteProvenanceAction;
use Capell\DemoKit\Support\Creator\DemoCreator;
use Illuminate\Contracts\Foundation\Application;

it('makes the demo beside a site of the owner that already stands at the address', function (?string $scheme, ?string $domain): void {
    CapellCore::forcePackageInstalled('capell-app/layout-builder', false);
    $ownSite = Site::factory()->withTranslations(siteDomainData: [
        'domain' => $domain, 'scheme' => $scheme, 'path' => null, 'status' => true,
    ])->create(['name' => 'Our Own Site']);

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

    capell_artisan('capell:admin-demo', [
        '--url' => 'https://example.test',
        '--languages' => 'en',
        '--sites' => 'Harbour Digital',
        '--skip-demo-users' => true,
    ])->assertExitCode(0);

    $demoSite = Site::query()->where('name', 'Harbour Digital')->sole();

    expect(HasDemoSiteProvenanceAction::run($demoSite))->toBeTrue()
        ->and($demoSite->siteDomains()->exists())->toBeTrue()
        ->and($demoSite->siteDomains()->whereNull('path')->exists())->toBeFalse()
        ->and($ownSite->siteDomains()->whereNull('path')->exists())->toBeTrue();
})->with([
    'at the same host' => ['https', 'example.test'],
    'at every host' => [null, null],
]);
