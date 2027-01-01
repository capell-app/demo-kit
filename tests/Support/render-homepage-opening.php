<?php

declare(strict_types=1);

use Capell\DemoKit\Support\HomepageDemoContent;

// Prints the opening section of the demo's home page, from the shipped view and the shipped words.
$views = require __DIR__ . '/demo-views.php';

$widget = new class
{
    public int $id = 1;

    public string $key = 'capell-home-hero-command-center';

    public function getMeta(string $key, mixed $default = null): mixed
    {
        return $key === 'content' ? HomepageDemoContent::forWidget($this->key) : $default;
    }

    public function designKey(): string
    {
        return $this->key;
    }
};

echo $views->make('capell-demo-kit::components.widget.homepage-section', [
    'widget' => $widget, 'container' => [], 'containerKey' => 'hero', 'loop' => (object) ['index' => 0],
])->render();
