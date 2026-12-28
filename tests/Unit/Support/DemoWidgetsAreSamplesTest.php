<?php

declare(strict_types=1);

use Capell\Core\Models\Layout;
use Capell\DemoKit\Support\Creator\DemoCreator;
use Capell\LayoutBuilder\Actions\InstallPackageAction as LayoutBuilderInstallPackageAction;
use Capell\LayoutBuilder\Models\Widget;
use Capell\LayoutBuilder\Support\Widgets\SampleWidget;

it('records the widgets of the demo pages as samples and no others', function (): void {
    // Catches: the Add widget window offering "Capell Homepage Proof Strip" for every page of an owner's site.
    LayoutBuilderInstallPackageAction::run();
    $plain = Widget::query()->count();
    $creator = new class extends DemoCreator
    {
        public function layoutFor(string $name): ?Layout
        {
            return $this->layoutForDemoPage($name);
        }
    };
    $creator->createHomepageHeroCommandCenterWidget();
    $creator->createHomepageProofStripWidget();
    $creator->createHomepageDemoShowcaseWidget();
    $creator->createHomepageDemoWidgetsCarouselWidget();
    $creator->createHomepageMarketplaceWidget();
    $creator->createHomepageTechnicalPipelineWidget();
    $creator->createHomepageRouteSplitWidget();
    $creator->createHomepageFinalCtaWidget();
    $creator->layoutFor('Pricing');
    $creator->layoutFor('Contact');

    $widgets = Widget::query()->get();
    $samples = $widgets->filter(SampleWidget::is(...));

    expect($samples->pluck('key')->all())->toEqualCanonicalizing([
        'capell-home-hero-command-center', 'capell-home-proof-strip', 'capell-home-demo-showcase', 'capell-home-demo-widgets-carousel',
        'capell-extension-marketplace-showcase', 'capell-home-technical-pipeline', 'capell-home-route-split', 'capell-home-final-cta',
        'demo-page-hero', 'demo-page-content', 'page-bottom-banner',
    ])->and($widgets->count() - $samples->count())->toBeGreaterThanOrEqual($plain)
        ->and($plain)->toBeGreaterThan(0);
});
