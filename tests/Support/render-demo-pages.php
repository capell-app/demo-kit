<?php

declare(strict_types=1);

use Capell\Core\Models\Page;
use Capell\DemoKit\Support\WorkspaceDemoPages;
use Capell\LayoutBuilder\Models\Widget;
use Capell\LayoutBuilder\Models\WidgetAsset;
use Illuminate\Database\Eloquent\Collection;

// Prints every page of the demo's firm as {"Pricing": "<section …>"}, from the shipped views and the shipped words.
$views = require __DIR__ . '/demo-views.php';
$pages = [];

foreach (WorkspaceDemoPages::PAGES as $parent => $children) {
    foreach ([$parent, ...$children] as $name) {
        $page = (new Page)->forceFill(['id' => 1, 'name' => $name, 'meta' => ['show_hero' => false]]);
        $asset = (new WidgetAsset)->forceFill([
            'pageable_type' => $page->getMorphClass(), 'pageable_id' => 1, 'container' => 'main', 'occurrence' => 1, 'order' => 1,
            'meta' => [...(array) WorkspaceDemoPages::section($name), 'demo_kit_seed' => true],
        ]);
        $widget = (new Widget)->forceFill(['id' => 1, 'key' => 'demo-page-content'])->setRelation('assets', new Collection([$asset]));

        $pages[$name] = $views->make('capell-demo-kit::components.widget.demo-page-content', [
            'pageRecord' => $page, 'widget' => $widget, 'container' => [], 'containerKey' => 'main', 'containerWidth' => null,
            'loop' => (object) ['index' => 0], 'widgetData' => [],
        ])->render();
    }
}

echo json_encode($pages, JSON_THROW_ON_ERROR);
