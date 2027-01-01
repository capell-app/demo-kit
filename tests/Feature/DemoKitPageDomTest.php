<?php

declare(strict_types=1);

use Capell\Core\Models\Site;
use Capell\DemoKit\Actions\BuildDemoGenerationReviewAction;
use Capell\DemoKit\Filament\Pages\DemoKitPage;
use Capell\DemoKit\Jobs\RunDemoKitGenerationJob;
use Capell\DemoKit\Models\DemoKitGenerationRun;
use Capell\DemoKit\Tests\Fixtures\GlobalDemoKitActor;
use Capell\Tests\Fixtures\Models\User;
use Filament\Facades\Filament;
use Filament\Panel;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Queue;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;

it('reclaims an inactive run in the page journey without queueing again', function (string $status, string $entryPoint): void {
    Gate::before(fn (): bool => true);
    test()->actingAs(User::factory()->create());
    Queue::fake();
    $this->freezeTime();

    $panel = Panel::make()->id('admin')->path('admin')->default();
    Filament::registerPanel($panel);
    Filament::setCurrentPanel($panel);
    Filament::bootCurrentPanel();
    Filament::setServingStatus();

    $run = DemoKitGenerationRun::query()->create([
        'status' => $status,
        'parameters' => [],
    ]);

    $page = Livewire::test(DemoKitPage::class)
        ->assertSet('generationStatus', $status)
        ->assertActionDisabled('planGeneration');

    $this->travel(20)->minutes();
    $page->call('refreshGenerationRun')->assertActionDisabled('planGeneration');
    $run->touch();
    $this->travel(1)->minutes();
    $page->call('refreshGenerationRun')->assertSet('generationStatus', $status)
        ->assertActionDisabled('planGeneration');
    $this->travel(20)->minutes();

    $page = $entryPoint === 'mount' ? Livewire::test(DemoKitPage::class) : $page->call('refreshGenerationRun');
    $page->assertSet('generationStatus', DemoKitGenerationRun::STATUS_STALLED)
        ->assertActionEnabled('planGeneration')
        ->assertSee(__('capell-demo-kit::actions.example_site_data_stalled'));

    expect($run->refresh()->status)->toBe(DemoKitGenerationRun::STATUS_STALLED)
        ->and($run->finished_at)->not->toBeNull()
        ->and(DemoKitGenerationRun::query()->count())->toBe(1);
    Queue::assertNothingPushed();
})->with([DemoKitGenerationRun::STATUS_QUEUED, DemoKitGenerationRun::STATUS_RUNNING])
    ->with(['mount', 'poll']);

it('replaces a completed run with a visible fresh review before queueing again', function (): void {
    Gate::before(fn (): bool => true);
    test()->actingAs(User::factory()->create());

    $panel = Panel::make()->id('admin')->path('admin')->default();
    Filament::registerPanel($panel);
    Filament::setCurrentPanel($panel);
    Filament::bootCurrentPanel();
    Filament::setServingStatus();

    $run = DemoKitGenerationRun::query()->create([
        'status' => DemoKitGenerationRun::STATUS_COMPLETED,
        'parameters' => [],
        'review' => ['counts' => ['pages' => 1]],
        'fingerprint' => str_repeat('a', 64),
        'created_content' => [],
    ]);

    Livewire::test(DemoKitPage::class)
        ->assertSet('generationRunId', $run->getKey())
        ->assertActionHidden('queueGeneration')
        ->callAction('planGeneration', data: ['profile' => 'recommended'])
        ->assertHasNoActionErrors()
        ->assertSet('generationRunId', null)
        ->assertSet('generationStatus', null)
        ->assertSee(__('capell-demo-kit::page.review_heading'))
        ->assertActionVisible('queueGeneration');
});

it('renders the review counts, collision warning, created links, and every durable status', function (): void {
    Gate::before(fn (): bool => true);
    $user = User::factory()->create();
    test()->actingAs($user);

    $panel = Panel::make()->id('admin')->path('admin')->default();
    Filament::registerPanel($panel);
    Filament::setCurrentPanel($panel);
    Filament::bootCurrentPanel();
    Filament::setServingStatus();

    $review = [
        'counts' => ['sites' => 1, 'languages' => 2, 'pages' => 3, 'media' => 4],
        'collisions' => [['name' => 'Collision Site', 'outcome' => 'blocked']],
    ];

    Livewire::test(DemoKitPage::class)
        ->set('generationReview', $review)
        ->set('generationReviewFingerprint', str_repeat('b', 64))
        ->assertSee(__('capell-demo-kit::page.review_heading'))
        ->assertSee('Collision Site')
        ->assertSee('3');

    foreach ([
        DemoKitGenerationRun::STATUS_QUEUED,
        DemoKitGenerationRun::STATUS_RUNNING,
        DemoKitGenerationRun::STATUS_FAILED,
        DemoKitGenerationRun::STATUS_STALLED,
    ] as $status) {
        Livewire::test(DemoKitPage::class)
            ->set('generationStatus', $status)
            ->set('generationReview', $review)
            ->assertSee(__('capell-demo-kit::page.generation_status.' . $status))
            ->assertDontSee(__('capell-demo-kit::page.review_description'));
    }

    Livewire::test(DemoKitPage::class)
        ->set('generationStatus', DemoKitGenerationRun::STATUS_COMPLETED)
        ->set('generationReview', [
            'created_content' => [['name' => 'Generated Site', 'url' => '/admin/sites/1/edit']],
        ])
        ->set('generationReviewFingerprint', str_repeat('c', 64))
        ->assertSee(__('capell-demo-kit::page.generation_status.completed'))
        ->assertSee('Generated Site')
        ->assertDontSee('/admin/sites/1/edit')
        ->assertSee(__('capell-demo-kit::page.public_page_unavailable'));
});

it('says why a generation was not started', function (): void {
    Gate::before(fn (): bool => true);
    // Demo sites belong to the whole installation, so with a site there it takes somebody who looks after every one.
    Relation::morphMap(['demo_kit_actor' => GlobalDemoKitActor::class], merge: true);
    $user = GlobalDemoKitActor::query()->whereKey(User::factory()->create()->getKey())->firstOrFail();
    test()->actingAs($user);
    Queue::fake();

    $panel = Panel::make()->id('admin')->path('admin')->default();
    Filament::registerPanel($panel);
    Filament::setCurrentPanel($panel);
    Filament::bootCurrentPanel();
    Filament::setServingStatus();

    Site::factory()->create(['name' => 'Our Own Site']);
    $review = BuildDemoGenerationReviewAction::run(['sites' => ['Our Own Site'], 'languages' => ['en']], $user);

    Livewire::test(DemoKitPage::class)
        ->set('generationReview', $review->toArray())
        ->set('generationReviewFingerprint', $review->fingerprint)
        ->callAction('queueGeneration')
        ->assertNotified(__('capell-demo-kit::actions.generation_collision'))
        ->assertSet('generationStatus', null);

    expect(DemoKitGenerationRun::query()->count())->toBe(0);
    Queue::assertNotPushed(RunDemoKitGenerationJob::class);
});

function demoKitPageForEverySite(): Testable
{
    Gate::before(fn (): bool => true);
    Relation::morphMap(['demo_kit_actor' => GlobalDemoKitActor::class], merge: true);
    test()->actingAs(GlobalDemoKitActor::query()->whereKey(User::factory()->create()->getKey())->firstOrFail());

    $panel = Panel::make()->id('admin')->path('admin')->default();
    Filament::registerPanel($panel);
    Filament::setCurrentPanel($panel);
    Filament::bootCurrentPanel();
    Filament::setServingStatus();

    return Livewire::test(DemoKitPage::class);
}

it('lets the owner name the demo sites and choose their languages', function (): void {
    demoKitPageForEverySite()
        ->callAction('planGeneration', data: [
            'profile' => 'custom', 'url' => 'https://demo.example.test', 'sites' => ['Rose Bakery'], 'languages' => ['de'],
        ])
        ->assertHasNoActionErrors()
        ->assertSet('generationReview.options.sites', ['Rose Bakery'])
        ->assertSet('generationReview.options.languages', ['de'])
        ->assertSet('generationReview.counts.sites', 1);
});

it('says in the summary that the home page stays when the owner has a site', function (bool $hasOwnSite): void {
    if ($hasOwnSite) {
        Site::factory()->create(['name' => 'Our Own Site']);
    }

    $page = demoKitPageForEverySite()->callAction('planGeneration', data: ['profile' => 'recommended']);
    $sentence = (string) __('capell-demo-kit::page.home_page_stays');

    $hasOwnSite ? $page->assertSee($sentence) : $page->assertDontSee($sentence);
})->with(['a site of the owner' => true, 'no site yet' => false]);

it('shows no internal code of the plan', function (): void {
    $page = demoKitPageForEverySite()->callAction('planGeneration', data: ['profile' => 'recommended']);
    $code = $page->get('generationReviewFingerprint');
    $html = (string) preg_replace('/wire:snapshot="[^"]*"/', '', $page->html());

    expect($code)->toBeString()->toHaveLength(64)
        ->and($html)->not->toContain((string) $code);

    $component = $page->mountAction('queueGeneration')->instance();
    $question = $component instanceof DemoKitPage ? $component->getMountedAction()?->getModalDescription() : null;

    expect($question)->toBeString()->not->toBe('')->not->toContain((string) $code);
});
