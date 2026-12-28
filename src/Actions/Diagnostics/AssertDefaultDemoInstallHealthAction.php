<?php

declare(strict_types=1);

namespace Capell\DemoKit\Actions\Diagnostics;

use Capell\Core\Actions\Packages\BuildPackageCapabilityGraphAction;
use Capell\Core\Data\Diagnostics\DoctorCheckResultData;
use Capell\Core\Enums\PackageCapability;
use Capell\Core\Models\Layout;
use Capell\Core\Models\Page;
use Capell\Core\Models\Site;
use Capell\Core\Models\Translation;
use Capell\DemoKit\Bridges\HtmlCache\DemoHtmlCacheBridge;
use Capell\DemoKit\Data\DemoProfileData;
use Capell\Frontend\Actions\AssertPublicRenderContractAction;
use Capell\LayoutBuilder\Models\Widget;
use Capell\LayoutBuilder\Support\Creator\InstalledRecord;
use Illuminate\Database\ConnectionResolverInterface;
use Illuminate\Support\Facades\Schema;
use Lorisleiva\Actions\Concerns\AsFake;
use Lorisleiva\Actions\Concerns\AsObject;
use Throwable;

/**
 * @method static DemoInstallHealthData run()
 */
final class AssertDefaultDemoInstallHealthAction
{
    use AsFake;
    use AsObject;

    private const string LAYOUT_BUILDER_ELEMENT_MODEL = Widget::class;

    private DemoProfileData $profile;

    public function handle(): DemoInstallHealthData
    {
        $this->profile = DemoProfileData::default();

        $checks = collect([
            $this->layoutBuilderWidgetModelExists(),
            $this->homepageExists(),
            $this->homepageLayoutHasWidgets(),
            $this->homepageStartsWithHero(),
            $this->homepageUsesShowcaseOrder(),
            $this->minimumWidgetCount(),
            ...($this->hasLayoutBuilderWidgetModel() ? [
                $this->configuredShowcaseWidgetsExist(),
                $this->apWidgetsHaveAssets(),
                $this->placeholderLabelsAreAbsent(),
            ] : []),
            $this->minimumMediaCount(),
            $this->capabilityGraphIncludesDemoPackages(),
            $this->cacheEligibilityDiagnosticsAreAvailable(),
            $this->publicRenderContractIsAvailable(),
        ]);

        return new DemoInstallHealthData($checks);
    }

    private function layoutBuilderWidgetModelExists(): DoctorCheckResultData
    {
        if ($this->hasLayoutBuilderWidgetModel()) {
            return new DoctorCheckResultData(
                label: 'Demo Kit: Layout Builder installed',
                passed: true,
                message: 'Layout Builder widget model is available.',
                id: 'legacy.layout.builder.demo.dependency',
            );
        }

        return new DoctorCheckResultData(
            label: 'Demo Kit: Layout Builder installed',
            passed: false,
            message: 'Layout Builder is not available to Demo Kit.',
            remediation: 'Install capell-app/layout-builder before running the default demo health check.',
            id: 'legacy.layout.builder.demo.dependency',
        );
    }

    private function homepageExists(): DoctorCheckResultData
    {
        try {
            $site = Site::query()->default()->with('language')->first() ?? Site::query()->with('language')->first();
            $homepage = $site instanceof Site ? Page::getSiteHomePage($site) : null;
        } catch (Throwable) {
            $homepage = null;
        }

        if (! $homepage instanceof Page) {
            return new DoctorCheckResultData(
                label: 'Demo Kit: home page present',
                passed: false,
                message: 'No published homepage was found for the default site.',
                remediation: 'Rerun php artisan capell:install --force --demo and confirm the theme demo step completes.',
                id: 'legacy.default.demo.homepage.exists',
            );
        }

        return new DoctorCheckResultData(
            label: 'Demo Kit: home page present',
            passed: true,
            message: sprintf('Homepage #%d is published.', $homepage->getKey()),
            id: 'legacy.default.demo.homepage.exists',
        );
    }

    private function homepageLayoutHasWidgets(): DoctorCheckResultData
    {
        $layout = $this->homepageLayout();
        $widgets = $this->layoutWidgetKeys($layout);

        if ($widgets === []) {
            return new DoctorCheckResultData(
                label: 'Demo Kit: home page has widgets',
                passed: false,
                message: 'The homepage layout does not contain any widget keys.',
                remediation: 'Run the selected theme setup/demo command after package setup has completed.',
                id: 'legacy.homepage.layout.has.widgets',
            );
        }

        return new DoctorCheckResultData(
            label: 'Demo Kit: home page has widgets',
            passed: true,
            message: sprintf('Homepage layout references %d widget occurrence(s).', count($widgets)),
            id: 'legacy.homepage.layout.has.widgets',
        );
    }

    private function minimumWidgetCount(): DoctorCheckResultData
    {
        $count = $this->homepageWidgetCount();

        if ($count < $this->profile->minimumWidgetCount) {
            return new DoctorCheckResultData(
                label: 'Demo Kit: expected widgets present',
                passed: false,
                message: sprintf('Homepage has %d widget(s); expected at least %d.', $count, $this->profile->minimumWidgetCount),
                remediation: 'Rerun the demo package step and confirm the demo package runs after setup packages.',
                id: 'legacy.default.demo.widget.count',
            );
        }

        return new DoctorCheckResultData(
            label: 'Demo Kit: expected widgets present',
            passed: true,
            message: sprintf('Homepage has %d widget(s).', $count),
            id: 'legacy.default.demo.widget.count',
        );
    }

    private function homepageUsesShowcaseOrder(): DoctorCheckResultData
    {
        $layout = $this->homepageLayout();
        $widgets = $this->layoutWidgetKeys($layout);
        $actual = array_slice($widgets, 0, count($this->profile->showcaseWidgetOrder));

        if ($actual !== $this->profile->showcaseWidgetOrder && $layout instanceof Layout && $this->demoLeavesAsItIs($layout, $widgets)) {
            return new DoctorCheckResultData(
                label: 'Demo Kit: showcase widgets in order',
                passed: true,
                message: 'The home page was changed after the demo made it, or an earlier demo made it. It is left as it is.',
                id: 'legacy.default.demo.showcase.widget.order',
            );
        }

        if ($actual !== $this->profile->showcaseWidgetOrder) {
            return new DoctorCheckResultData(
                label: 'Demo Kit: showcase widgets in order',
                passed: false,
                message: sprintf(
                    'Homepage starts with [%s]; expected [%s].',
                    implode(', ', $actual),
                    implode(', ', $this->profile->showcaseWidgetOrder),
                ),
                remediation: 'Rerun the demo package step so the curated Foundation showcase homepage layout is rebuilt.',
                id: 'legacy.default.demo.showcase.widget.order',
            );
        }

        return new DoctorCheckResultData(
            label: 'Demo Kit: showcase widgets in order',
            passed: true,
            message: 'Homepage uses the configured showcase widget order.',
            id: 'legacy.default.demo.showcase.widget.order',
        );
    }

    /**
     * Running the demo again does not change such a page, so its order is no fault to report.
     *
     * @param  array<int, string>  $widgets
     */
    private function demoLeavesAsItIs(Layout $layout, array $widgets): bool
    {
        $holdsDemoSections = array_filter($widgets, static fn (string $key): bool => str_starts_with($key, 'capell-home-')) !== [];

        return $holdsDemoSections && ! InstalledRecord::mayWrite($layout);
    }

    private function configuredShowcaseWidgetsExist(): DoctorCheckResultData
    {
        $widgetModel = self::LAYOUT_BUILDER_ELEMENT_MODEL;
        $expectedKeys = array_values(array_unique([
            ...$this->profile->homepageOpeningWidgetKeys,
            ...$this->profile->showcaseWidgetOrder,
            ...array_keys($this->profile->widgetAssetMinimums),
        ]));

        $existingKeys = $widgetModel::query()
            ->whereIn('key', $expectedKeys)
            ->pluck('key')
            ->all();

        $missingKeys = array_values(array_diff($expectedKeys, array_filter($existingKeys, is_string(...))));

        if ($missingKeys !== []) {
            return new DoctorCheckResultData(
                label: 'Demo Kit: showcase widget types valid',
                passed: false,
                message: sprintf('Missing configured demo widget key(s): %s.', implode(', ', $missingKeys)),
                remediation: 'Update capell-demo-kit health config or rerun the Foundation showcase demo so configured widget keys exist.',
                id: 'legacy.default.demo.showcase.widget.keys',
            );
        }

        return new DoctorCheckResultData(
            label: 'Demo Kit: showcase widget types valid',
            passed: true,
            message: sprintf('All %d configured showcase widget key(s) exist.', count($expectedKeys)),
            id: 'legacy.default.demo.showcase.widget.keys',
        );
    }

    private function apWidgetsHaveAssets(): DoctorCheckResultData
    {
        $widgetModel = self::LAYOUT_BUILDER_ELEMENT_MODEL;

        foreach ($this->profile->widgetAssetMinimums as $widgetKey => $minimum) {
            $widget = $widgetModel::query()
                ->where('key', $widgetKey)
                ->withCount('assets')
                ->first();

            $assetCount = $widget instanceof $widgetModel ? (int) $widget->getAttribute('assets_count') : 0;

            if ($assetCount < $minimum) {
                return new DoctorCheckResultData(
                    label: 'Demo Kit: showcase widget assets present',
                    passed: false,
                    message: sprintf('Widget "%s" has %d asset(s); expected at least %d.', $widgetKey, $assetCount, $minimum),
                    remediation: 'Rerun the default demo fixtures so AP widgets receive their editable content and media assets.',
                    id: 'legacy.default.demo.ap.widget.assets',
                );
            }
        }

        return new DoctorCheckResultData(
            label: 'Demo Kit: showcase widget assets present',
            passed: true,
            message: 'AP showcase widgets have the expected editable assets.',
            id: 'legacy.default.demo.ap.widget.assets',
        );
    }

    private function homepageStartsWithHero(): DoctorCheckResultData
    {
        $firstWidgetKey = $this->firstHomepageWidgetKey();

        if ($firstWidgetKey === null || ! in_array($firstWidgetKey, $this->profile->homepageOpeningWidgetKeys, true)) {
            return new DoctorCheckResultData(
                label: 'Demo Kit: home page starts with a hero',
                passed: false,
                message: $firstWidgetKey === null
                    ? 'The homepage layout has no first widget.'
                    : sprintf(
                        'The homepage starts with "%s"; expected one of [%s].',
                        $firstWidgetKey,
                        implode(', ', $this->profile->homepageOpeningWidgetKeys),
                    ),
                remediation: 'Rerun the demo package step after the selected theme setup so the homepage layout order is rebuilt.',
                id: 'legacy.homepage.starts.with.a.hero.widget',
            );
        }

        return new DoctorCheckResultData(
            label: 'Demo Kit: home page starts with a hero',
            passed: true,
            message: sprintf('Homepage starts with configured opening widget "%s".', $firstWidgetKey),
            id: 'legacy.homepage.starts.with.a.hero.widget',
        );
    }

    private function minimumMediaCount(): DoctorCheckResultData
    {
        if (! Schema::hasTable('media')) {
            return new DoctorCheckResultData(
                label: 'Demo Kit: expected media present',
                passed: false,
                message: 'The media table does not exist.',
                remediation: 'Run php artisan migrate and rerun the demo package step.',
                id: 'legacy.default.demo.media.count',
            );
        }

        $count = resolve(ConnectionResolverInterface::class)->table('media')->count();

        if ($count < $this->profile->minimumMediaCount) {
            return new DoctorCheckResultData(
                label: 'Demo Kit: expected media present',
                passed: false,
                message: sprintf('Demo has %d media record(s); expected at least %d.', $count, $this->profile->minimumMediaCount),
                remediation: 'Rerun php artisan capell:install --force --demo and confirm media fixtures publish successfully.',
                id: 'legacy.default.demo.media.count',
            );
        }

        return new DoctorCheckResultData(
            label: 'Demo Kit: expected media present',
            passed: true,
            message: sprintf('Demo has %d media record(s).', $count),
            id: 'legacy.default.demo.media.count',
        );
    }

    private function placeholderLabelsAreAbsent(): DoctorCheckResultData
    {
        $widgetModel = self::LAYOUT_BUILDER_ELEMENT_MODEL;

        $homepageWidgetIds = $widgetModel::query()
            ->whereIn('key', $this->layoutWidgetKeys($this->homepageLayout()))
            ->pluck('id');

        $found = Translation::query()
            ->where('translatable_type', resolve($widgetModel)->getMorphClass())
            ->whereIn('translatable_id', $homepageWidgetIds)
            ->where(function ($query): void {
                foreach ($this->profile->placeholderLabels as $label) {
                    $query->orWhere('title', 'like', sprintf('%%%s%%', $label))
                        ->orWhere('content', 'like', sprintf('%%%s%%', $label));
                }
            })
            ->exists();

        if ($found) {
            return new DoctorCheckResultData(
                label: 'Demo Kit: placeholder labels replaced',
                passed: false,
                message: 'The demo still contains placeholder or generic homepage labels.',
                remediation: 'Rerun the default demo fixtures and ensure the Foundation showcase copy replaces generic AP/lorem content.',
                id: 'legacy.default.demo.placeholder.labels',
            );
        }

        return new DoctorCheckResultData(
            label: 'Demo Kit: placeholder labels replaced',
            passed: true,
            message: 'No known placeholder homepage labels were found.',
            id: 'legacy.default.demo.placeholder.labels',
        );
    }

    private function capabilityGraphIncludesDemoPackages(): DoctorCheckResultData
    {
        $graph = BuildPackageCapabilityGraphAction::run();

        if ($graph->packageHas('capell-app/frontend', PackageCapability::PublicStatic)
            || $graph->packageHas('capell-app/theme-foundation', PackageCapability::FrontendAssets)) {
            return new DoctorCheckResultData(
                label: 'Demo Kit: package features available',
                passed: true,
                message: 'The package capability graph includes frontend demo capabilities.',
                id: 'legacy.default.demo.package.capabilities',
            );
        }

        return new DoctorCheckResultData(
            label: 'Demo Kit: package features available',
            passed: false,
            message: 'The package capability graph does not include expected frontend demo capabilities.',
            remediation: 'Confirm capell.json manifests are discovered and include typed frontend capabilities.',
            id: 'legacy.default.demo.package.capabilities',
        );
    }

    private function cacheEligibilityDiagnosticsAreAvailable(): DoctorCheckResultData
    {
        if (DemoHtmlCacheBridge::eligibilityReportAction() !== null) {
            return new DoctorCheckResultData(
                label: 'Demo Kit: cache eligibility available',
                passed: true,
                message: 'HTML cache eligibility diagnostics are available for demo routes.',
                id: 'legacy.default.demo.cache.eligibility.diagnostics',
            );
        }

        return new DoctorCheckResultData(
            label: 'Demo Kit: cache eligibility available',
            passed: false,
            message: 'HTML cache eligibility diagnostics are not available.',
            remediation: 'Install capell-app/html-cache with the demo package set.',
            id: 'legacy.default.demo.cache.eligibility.diagnostics',
        );
    }

    private function publicRenderContractIsAvailable(): DoctorCheckResultData
    {
        if (class_exists(AssertPublicRenderContractAction::class)) {
            return new DoctorCheckResultData(
                label: 'Demo Kit: public rendering ready',
                passed: true,
                message: 'The public render contract can validate demo frontend output.',
                id: 'legacy.default.demo.public.render.contract',
            );
        }

        return new DoctorCheckResultData(
            label: 'Demo Kit: public rendering ready',
            passed: false,
            message: 'The public render contract action is not available.',
            remediation: 'Update capell-app/frontend before running demo parity checks.',
            id: 'legacy.default.demo.public.render.contract',
        );
    }

    private function homepageWidgetCount(): int
    {
        $layout = $this->homepageLayout();
        if (! $layout instanceof Layout) {
            return 0;
        }

        return count(array_unique($this->layoutWidgetKeys($layout)));
    }

    private function homepageLayout(): ?Layout
    {
        try {
            $site = Site::query()->default()->with('language')->first() ?? Site::query()->with('language')->first();
            $homepage = $site instanceof Site ? Page::getSiteHomePage($site) : null;

            return $homepage?->layout;
        } catch (Throwable) {
            return null;
        }
    }

    private function firstHomepageWidgetKey(): ?string
    {
        $layout = $this->homepageLayout();
        if (! $layout instanceof Layout) {
            return null;
        }

        foreach ($layout->containers ?? [] as $container) {
            if (! is_array($container)) {
                continue;
            }

            $widgets = $container['widgets'] ?? [];
            if (! is_array($widgets)) {
                continue;
            }

            $widget = $widgets[array_key_first($widgets)] ?? null;

            if (! is_array($widget)) {
                continue;
            }

            $key = (string) ($widget['widget_key'] ?? $widget['key'] ?? '');

            return $key !== '' ? $key : null;
        }

        return null;
    }

    /**
     * @return array<int, string>
     */
    private function layoutWidgetKeys(?Layout $layout): array
    {
        if (! $layout instanceof Layout) {
            return [];
        }

        return collect($layout->containers ?? [])
            ->flatMap(function (mixed $container): array {
                if (! is_array($container)) {
                    return [];
                }

                $widgets = $container['widgets'] ?? [];

                return is_array($widgets) ? $widgets : [];
            })
            ->map(fn (mixed $widget): ?string => is_array($widget)
                ? (string) ($widget['widget_key'] ?? $widget['key'] ?? '')
                : (is_string($widget) ? $widget : null))
            ->filter(fn (?string $key): bool => $key !== null && $key !== '')
            ->values()
            ->all();
    }

    private function hasLayoutBuilderWidgetModel(): bool
    {
        return class_exists(self::LAYOUT_BUILDER_ELEMENT_MODEL);
    }
}
