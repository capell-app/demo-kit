<?php

declare(strict_types=1);

namespace Capell\DemoKit\LayoutBuilder\Actions;

use Capell\Core\Contracts\Pageable;
use Capell\Core\Enums\ContainerWidthEnum;
use Capell\Core\Enums\LayoutEnum;
use Capell\Core\Models\Language;
use Capell\Core\Models\Layout;
use Capell\Core\Models\Page;
use Capell\Core\Models\Site;
use Capell\DemoKit\Actions\CreateFoundationShowcaseArticleAction;
use Capell\DemoKit\Actions\CreateFoundationShowcaseBookingAction;
use Capell\DemoKit\Actions\CreateFoundationShowcaseMediaAction;
use Capell\DemoKit\Actions\CreateFoundationShowcaseVisitAction;
use Capell\DemoKit\Actions\HasOwnSiteBesideDemoAction;
use Capell\DemoKit\Bridges\Navigation\DemoNavigationBridge;
use Capell\DemoKit\LayoutBuilder\Data\DemoSitePlanData;
use Capell\DemoKit\Support\Creator\DemoCreator;
use Capell\LayoutBuilder\Models\Widget;
use Capell\LayoutBuilder\Support\Creator\ContentCreator;
use Capell\LayoutBuilder\Support\Creator\DemoFingerprint;
use Capell\LayoutBuilder\Support\Creator\InstalledRecord;
use Capell\LayoutBuilder\Support\Creator\KeptRecords;
use Capell\LayoutBuilder\Support\Creator\TypeCreator;
use Exception;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Lorisleiva\Actions\Concerns\AsFake;
use Lorisleiva\Actions\Concerns\AsObject;

/**
 * @method static bool run(DemoSitePlanData $plan)
 */
class CreateLayoutBuilderDemoSiteAction
{
    use AsFake;
    use AsObject;

    /** @var list<string> Areas of an installed home layout that the demo has no use for. */
    private const array REPLACED_AREAS = ['main', 'faq-main', 'faq-col', 'secondary', 'split-two'];

    private DemoCreator $demoCreator;

    public function handle(DemoSitePlanData $plan): bool
    {
        $this->demoCreator = new DemoCreator(author: $plan->user);

        $typeCreator = resolve(TypeCreator::class);
        $typeCreator->createDefaultContentType();
        $typeCreator->createBuilderContentType();
        $typeCreator->createWidgetTypes();

        /** @var ContentCreator $contentCreator */
        $contentCreator = resolve(ContentCreator::class);

        $this->createSiteContents($contentCreator, $plan->contentTree, $plan->site);

        return $this->createDemoLayouts($plan->site);
    }

    private function createDemoLayouts(Site $site): bool
    {
        $languages = $site->languages;

        $homePage = $site->getHomePage();

        if (! $homePage instanceof Pageable) {
            return false;
        }

        if ($site->default) {
            if (! HasOwnSiteBesideDemoAction::run($site)) {
                // As one step: a first run that stopped halfway would look like a layout somebody had rearranged.
                DB::transaction(fn () => $this->setupHomepage($homePage));
            }

            CreateFoundationShowcaseArticleAction::run($site);
            CreateFoundationShowcaseVisitAction::run($site);
            CreateFoundationShowcaseMediaAction::run($site);
            CreateFoundationShowcaseBookingAction::run($site);
        }

        $this->setupSiteNavigations($site, $languages, $homePage);

        return true;
    }

    /** Puts the demo in the home layout while nobody has arranged that, the first time and on every later run. */
    private function setupHomepage(Pageable $page): void
    {
        $layout = $this->getHomeLayout();
        throw_unless($layout instanceof Layout, Exception::class, 'Unable to find homepage layout');

        if ($page->getAttribute('layout_id') === null) {
            $page->update(['layout_id' => $layout->id]);
        }

        // An earlier demo made this page, with more sections. New words in some of them would leave it half old, half new.
        if (! DemoFingerprint::isMarked($layout) && Widget::query()->where('key', 'capell-home-hero-command-center')->exists()) {
            KeptRecords::note($layout);

            return;
        }

        $orderedContainers = [];
        // Also when the layout stays: the sections in it that nobody changed are still refreshed.
        $this->populateAPWidgetsContainer($orderedContainers);
        $areas = [...array_keys($orderedContainers), ...self::REPLACED_AREAS];

        if (! InstalledRecord::mayArrangeHome($layout, $areas)) {
            return;
        }

        $containers = $layout->getAttribute('containers');
        $remainingContainers = array_diff_key(is_array($containers) ? $containers : [], array_flip($areas));

        InstalledRecord::record($layout->fill(['containers' => [...$orderedContainers, ...$remainingContainers]]));
    }

    /**
     * @param  array<array-key, mixed>  $containers
     */
    private function populateAPWidgetsContainer(array &$containers): void
    {
        $heroWidget = $this->demoCreator->createHomepageHeroCommandCenterWidget();
        $proofWidget = $this->demoCreator->createHomepageProofStripWidget();
        $showcaseWidget = $this->demoCreator->createHomepageDemoShowcaseWidget();
        $pipelineWidget = $this->demoCreator->createHomepageTechnicalPipelineWidget();
        $finalCtaWidget = $this->demoCreator->createHomepageFinalCtaWidget();

        $containers['hero'] = [
            'meta' => [
                'colspan' => 12,
                'container' => ContainerWidthEnum::Full,
            ],
            'widgets' => [
                ['widget_key' => $heroWidget->key],
            ],
        ];

        $containers['ap-widgets'] = [
            'meta' => [
                'colspan' => 12,
            ],
            'widgets' => [
                ['widget_key' => $proofWidget->key],
                ['widget_key' => $showcaseWidget->key],
                ['widget_key' => $pipelineWidget->key],
            ],
        ];

        $containers['final-cta'] = [
            'meta' => [
                'colspan' => 12,
                'container' => ContainerWidthEnum::Full,
                'html_class' => 'bg-slate-950',
            ],
            'widgets' => [
                ['widget_key' => $finalCtaWidget->key],
            ],
        ];
    }

    /**
     * @param  EloquentCollection<int, Language>  $languages
     * @param  array<array-key, mixed>  $contentNode
     */
    private function createSiteContents(
        ContentCreator $contentCreator,
        array $contentNode,
        Site $site,
        ?EloquentCollection $languages = null,
        ?Model $parent = null,
    ): void {
        $languages ??= $site->languages;
        $contentNames = is_array($contentNode['name'] ?? null) ? $contentNode['name'] : [];

        $contentData = [
            'name' => $this->preferredTranslatedValue($contentNames, $languages),
        ];

        if ($parent instanceof Model) {
            $contentData['parent_id'] = $parent->getKey();
        }

        foreach ($languages as $language) {
            $code = $language->getAttribute('code');
            $name = is_string($code) ? ($contentNames[$code] ?? null) : null;

            if ($name === null) {
                continue;
            }

            $contentData['translations'][$code] = [
                'title' => $name,
                'content' => $name,
            ];
        }

        $content = $contentCreator->createContent($contentData, $site, $languages);

        if (! isset($contentNode['children'])) {
            return;
        }

        foreach ($contentNode['children'] as $childNode) {
            $this->createSiteContents($contentCreator, $childNode, $site, $languages, $content);
        }
    }

    /**
     * @param  array<array-key, mixed>  $values
     * @param  EloquentCollection<int, Language>  $languages
     */
    private function preferredTranslatedValue(array $values, EloquentCollection $languages): string
    {
        foreach ($languages as $language) {
            $value = $values[$language->code] ?? null;

            if (is_string($value) && $value !== '') {
                return $value;
            }
        }

        $englishValue = $values['en'] ?? null;

        if (is_string($englishValue) && $englishValue !== '') {
            return $englishValue;
        }

        foreach ($values as $value) {
            if (is_string($value) && $value !== '') {
                return $value;
            }
        }

        throw new Exception('Demo content data must include at least one translated name.');
    }

    /**
     * @param  EloquentCollection<int, Language>  $languages
     */
    private function setupSiteNavigations(Site $site, EloquentCollection $languages, Page $homePage): void
    {
        DemoNavigationBridge::setupSiteNavigations($site, $languages, $homePage);
    }

    private function getHomeLayout(): ?Layout
    {
        $layout = Layout::query()->firstWhere('key', LayoutEnum::Home);

        return $layout instanceof Layout ? $layout : null;
    }
}
