<?php

declare(strict_types=1);

use Illuminate\Config\Repository;
use Illuminate\Container\Container;
use Illuminate\Contracts\View\Factory as ViewFactory;
use Illuminate\Events\Dispatcher;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Foundation\Application;
use Illuminate\Support\Facades\Facade;
use Illuminate\View\Compilers\BladeCompiler;
use Illuminate\View\DynamicComponent;
use Illuminate\View\Engines\CompilerEngine;
use Illuminate\View\Engines\EngineResolver;
use Illuminate\View\Factory;
use Illuminate\View\FileViewFinder;

require dirname(__DIR__, 4) . '/vendor/autoload.php';

// The shipped views of the demo without a database, so that a browser test can measure them. The frame and the picture
// are the bare elements a site prints.
$files = new Filesystem;
$cache = sys_get_temp_dir() . '/demo-kit-blade-' . bin2hex(random_bytes(8));
$files->makeDirectory($cache . '/stubs', recursive: true);
$files->put($cache . '/stubs/frame.blade.php', <<<'BLADE'
@props(['container', 'containerKey', 'containerWidth' => null, 'index', 'widget'])
<section {{ $attributes->class(['@container widget widget-' . $widget->key]) }}><div class="px-[6%] container">{{ $slot }}</div></section>
BLADE);
$files->put($cache . '/stubs/picture.blade.php', <<<'BLADE'
@props(['image', 'alt' => ''])
<img {{ $attributes }} alt="{{ $alt }}">
BLADE);

$files->put($cache . '/stubs/words.blade.php', '<div>{!! $content ?? \'\' !!}</div>');
register_shutdown_function(static fn (): bool => $files->deleteDirectory($cache));

$container = new Application(dirname(__DIR__, 4));
Container::setInstance($container);
$container->instance('config', new Repository(['app' => ['locale' => 'en', 'fallback_locale' => 'en']]));
Facade::setFacadeApplication($container);
$compiler = new BladeCompiler($files, $cache);
$compiler->component('stubs.frame', 'capell-theme-foundation::widget.wrapper');
$compiler->component('stubs.picture', 'capell::image-source');
$compiler->component('stubs.words', 'capell::content');
$compiler->component('dynamic-component', DynamicComponent::class);
$container->instance('blade.compiler', $compiler);
$engines = new EngineResolver;
$engines->register('blade', static fn (): CompilerEngine => new CompilerEngine($compiler));
$finder = new FileViewFinder($files, [$cache]);
$finder->addNamespace('capell-demo-kit', dirname(__DIR__, 2) . '/resources/views');
$views = new Factory($engines, $finder, new Dispatcher($container));
$views->setContainer($container);
$views->share('__env', $views);
$container->instance('view', $views);
$container->instance(ViewFactory::class, $views);

return $views;
