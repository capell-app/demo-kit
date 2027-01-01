<?php

declare(strict_types=1);

namespace Capell\DemoKit\Console\Commands;

use Capell\Core\Actions\SiteDomains\NormalizeSiteDomainInputAction;
use Capell\Core\Console\Commands\Concerns\PromptsWithOptionFallback;
use Capell\Core\Facades\CapellCore;
use Capell\Core\Models\Language;
use Capell\Core\Models\Page;
use Capell\Core\Models\Site;
use Capell\Core\Models\SiteDomain;
use Capell\Core\Support\Creator\PageCreator;
use Capell\DemoKit\Actions\BuildDemoGenerationPlanAction;
use Capell\DemoKit\Actions\CreateDemoLanguagesAction;
use Capell\DemoKit\Actions\CreateDemoSiteAction;
use Capell\DemoKit\Actions\CreateDemoUsersAction;
use Capell\DemoKit\Actions\RedactDemoKitErrorMessageAction;
use Capell\DemoKit\Actions\ResetDemoSitesAction;
use Capell\DemoKit\Console\Commands\Concerns\GuardsAgainstProduction;
use Capell\DemoKit\Console\Commands\Concerns\HasLanguagesOption;
use Capell\DemoKit\Console\Commands\Concerns\HasSitesOption;
use Capell\DemoKit\Data\DemoGenerationPlanData;
use Capell\DemoKit\Data\DemoPagePlanData;
use Capell\DemoKit\Data\DemoSiteGenerationPlanData;
use Capell\DemoKit\LayoutBuilder\Actions\CreateLayoutBuilderDemoSiteAction;
use Capell\DemoKit\LayoutBuilder\Data\DemoSitePlanData;
use Capell\DemoKit\Support\Creator\DemoCreator;
use Capell\DemoKit\Support\DemoPageCare;
use Capell\LayoutBuilder\Support\Creator\KeptRecords;
use Illuminate\Console\Command;
use Illuminate\Contracts\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Foundation\Auth\User;
use Illuminate\Support\Str;
use InvalidArgumentException;

use function Laravel\Prompts\text;

use Symfony\Component\Console\Helper\ProgressBar;
use Throwable;

class AdminDemoCommand extends Command
{
    use GuardsAgainstProduction;
    use HasLanguagesOption;
    use HasSitesOption;
    use PromptsWithOptionFallback;

    private const int PROGRESS_MESSAGE_WIDTH = 32;

    private const string LAYOUT_BUILDER_PACKAGE = 'capell-app/layout-builder';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Inserts example demo sites and pages';

    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'capell:admin-demo
        {--user=}
        {--languages=}
        {--url=}
        {--sites=}
        {--site-count=}
        {--page-count=}
        {--seed=}
        {--reset}
        {--adopt-existing-site}
        {--skip-demo-users}
        {--allow-production} {--allow-non-local}';

    private DemoCreator $demoCreator;

    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        if (! $this->passesProductionGuard()) {
            return Command::FAILURE;
        }

        if (! CapellCore::isPackageInstalled('capell-app/admin')) {
            $this->warn('Capell Admin is not installed, skipping admin example site content.');

            return Command::SUCCESS;
        }

        try {
            /** @var array{sites?: list<string>, site_count?: int, pages?: int, languages?: list<string>, seed?: int|null} $options */
            $options = [
                'sites' => $this->resolveSites(),
                'languages' => $this->resolveLanguages(),
                'seed' => $this->resolveSeedOption(),
            ];

            $siteCount = $this->resolvePositiveIntegerOption('site-count');
            if ($siteCount !== null) {
                $options['site_count'] = $siteCount;
            }

            $pageCount = $this->resolvePositiveIntegerOption('page-count');
            if ($pageCount !== null) {
                $options['pages'] = $pageCount;
            }

            $plan = BuildDemoGenerationPlanAction::run($options);
            $siteUrl = $this->resolveSiteUrl();
            $user = $this->resolveUser();

            $this->outputDemoSetupInfo($plan);
            $this->resetDemoSites($plan);
            $this->demoCreator = app()->make(DemoCreator::class, [
                'url' => $siteUrl,
                'author' => $user,
            ]);

            $pageCreator = resolve(PageCreator::class);

            $this->line('Adding demo languages');
            CreateDemoLanguagesAction::run($plan->languageCodes);

            $kept = KeptRecords::during(function () use ($plan, $siteUrl, $pageCreator, $user): void {
                $this->createDemoSites($plan, $siteUrl, $pageCreator, $user);
                $this->ensureDemoSitesSupportAllLanguages($plan);
            });

            $this->line('Setting up related sites');
            $this->demoCreator->setupRelatedSites();
        } catch (Throwable $throwable) {
            report($throwable);

            $this->error(sprintf(
                'Demo command failed: %s in %s:%d',
                RedactDemoKitErrorMessageAction::run($throwable),
                $throwable->getFile(),
                $throwable->getLine(),
            ));
            throw_if(app()->environment('testing'), $throwable);

            return Command::FAILURE;
        }

        $this->newLine();
        $this->info('Demo data inserted successfully');

        foreach ($kept->lines() as $line) {
            $this->line($line);
        }

        return Command::SUCCESS;
    }

    /**
     * @return list<string>
     */
    private function resolveSites(): array
    {
        if ($this->option('sites') !== null) {
            $sites = is_string($this->option('sites'))
                ? explode(',', $this->option('sites'))
                : (is_array($this->option('sites')) ? $this->option('sites') : []);

            return array_values(array_unique(array_filter(
                array_map(static fn (mixed $site): string => trim((string) $site), $sites),
                static fn (string $site): bool => $site !== '',
            )));
        }

        return array_values($this->getDemoSites());
    }

    /**
     * @return list<string>
     */
    private function resolveLanguages(): array
    {
        if ($this->hasOption('languages') && $this->option('languages') !== null) {
            $languages = is_string($this->option('languages'))
                ? explode(',', $this->option('languages'))
                : (is_array($this->option('languages')) ? $this->option('languages') : []);

            return array_values(array_filter(
                array_map(static fn (mixed $language): string => trim((string) $language), $languages),
                static fn (string $language): bool => $language !== '',
            ));
        }

        return array_values($this->getDemoLanguages());
    }

    private function resolveSiteUrl(): string
    {
        $siteUrl = $this->option('url');
        if ($siteUrl === null || $siteUrl === '') {
            $this->requireInteractiveOrFail('Site URL', 'Pass --url=<url>.');

            return text(
                label: 'Enter a base URL for the demo sites',
                default: SiteDomain::query()->first()->full_url ?? config('app.url'),
                required: true,
                validate: ['siteUrl' => 'url'],
            );
        }

        return is_scalar($siteUrl) ? (string) $siteUrl : '';
    }

    private function resolveUser(): ?User
    {
        $user = $this->option('user');
        if ($user !== null) {
            if (! is_scalar($user)) {
                return null;
            }

            $userModel = config('auth.providers.users.model');

            if (! is_string($userModel) || ! is_subclass_of($userModel, User::class)) {
                return null;
            }

            $userIdentifier = (string) $user;
            $user = str_contains($userIdentifier, '@')
                ? $userModel::query()->where('email', $userIdentifier)->first()
                : $userModel::query()->whereKey($userIdentifier)->first();
        }

        if (! $user && auth()->check()) {
            $maybeUser = auth()->user();

            return $maybeUser instanceof User ? $maybeUser : null;
        }

        return $user instanceof User ? $user : null;
    }

    private function resolvePositiveIntegerOption(string $option): ?int
    {
        $value = $this->option($option);

        if (! is_scalar($value) || in_array((string) $value, ['', '0'], true)) {
            return null;
        }

        if (! ctype_digit((string) $value)) {
            throw new InvalidArgumentException(sprintf('The --%s option must be a positive integer.', $option));
        }

        $maximum = $option === 'site-count'
            ? BuildDemoGenerationPlanAction::MAX_SITE_COUNT
            : BuildDemoGenerationPlanAction::MAX_PAGE_COUNT;

        return min((int) $value, $maximum);
    }

    private function resolveSeedOption(): ?int
    {
        $seed = $this->option('seed');

        return is_scalar($seed) && (string) $seed !== '' ? (int) $seed : null;
    }

    private function outputDemoSetupInfo(DemoGenerationPlanData $plan): void
    {
        $this->newLine();
        $this->comment('Inserting generated demo data for sites: ' . implode(', ', array_map(
            static fn (DemoSiteGenerationPlanData $site): string => $site->name,
            $plan->sites,
        )));

        if ($plan->seed !== null) {
            $this->comment('Demo seed: ' . $plan->seed);
        }

        $this->newLine();
    }

    private function createDemoUsers(Site $site): void
    {
        if ($this->option('skip-demo-users') === true) {
            $this->line('Skipping default demo users');

            return;
        }

        if (! CreateDemoUsersAction::isAllowedHere()) {
            $this->line('Skipping default demo users: their password is public, so they are only made in local and testing.');

            return;
        }

        $this->line('Creating demo users');
        CreateDemoUsersAction::run($site);
        $this->info('Demo admin created with super admin role: demo@example.com');
        $this->info('Editor user created with editor role');
    }

    private function resetDemoSites(DemoGenerationPlanData $plan): void
    {
        if ($this->option('reset') !== true) {
            return;
        }

        $reset = ResetDemoSitesAction::run(array_map(
            static fn (DemoSiteGenerationPlanData $site): string => $site->name,
            $plan->sites,
        ));

        $this->info(sprintf('Reset %d existing demo site(s).', $reset->deleted));

        foreach ($reset->lines() as $line) {
            $this->line($line);
        }
    }

    private function createDemoSites(DemoGenerationPlanData $plan, string $siteUrl, PageCreator $pageCreator, ?User $user): void
    {
        $sitesCount = count($plan->sites);

        $siteNumber = 0;

        foreach ($plan->sites as $siteIndex => $sitePlan) {
            $siteNumber++;

            /** @var Collection<int, Language> $siteLanguages */
            $siteLanguages = Language::query()
                ->whereIn('code', $sitePlan->languageCodes)
                ->get();
            $defaultLanguage = $siteLanguages->first();

            if (! $defaultLanguage instanceof Language) {
                continue;
            }

            $name = Str::title($sitePlan->name);
            $this->newLine();
            $this->info(sprintf('%d/%d. Site %s...', $siteNumber, $sitesCount, $name));

            $site = CreateDemoSiteAction::run(
                $sitePlan->name,
                url: $this->addressFor($sitePlan->name, $siteUrl, isFirst: $siteIndex === 0),
                language: $defaultLanguage,
                languages: $siteLanguages,
                adoptExistingSite: $this->option('adopt-existing-site') === true,
            );

            if ($siteNumber === 1) {
                $this->createDemoUsers($site);
            }

            $bar = $this->output->createProgressBar($sitePlan->pageCount() + 4);

            /** @var ProgressBar $bar */
            $bar->setFormat(' %current%/%max% [%bar%] %percent:3s%% — %message%');
            $bar->setMessage($this->formatProgressMessage('Home page'));

            $this->runProgressStep($bar, 'Home page', fn (): ?Page => DemoPageCare::orLeaveOut('Home page', static fn (): Page => $pageCreator->createHomePage($site, $siteLanguages)));
            $this->runProgressStep($bar, 'Error page', fn (): ?Page => DemoPageCare::orLeaveOut('Error page', static fn (): Page => $pageCreator->createErrorPage($site, $siteLanguages)));
            $this->runProgressStep($bar, sprintf(
                'Site setup: %s (%s)',
                $defaultLanguage->code,
                $siteLanguages->pluck('code')->implode(', '),
            ), fn () => $this->setupSite(
                demoData: $sitePlan,
                site: $site,
                languages: $siteLanguages,
                defaultLanguage: $defaultLanguage,
                bar: $bar,
            ));
            if ($this->shouldRunLayoutBuilderDemo()) {
                $this->runProgressStep($bar, 'Layout builder demo', fn () => CreateLayoutBuilderDemoSiteAction::run(
                    new DemoSitePlanData(
                        site: $site,
                        contentTree: $sitePlan->toContentTree(),
                        user: $user,
                    ),
                ));
            }

            $bar->finish();
            $this->newLine();
        }
    }

    /** The first demo site stands at the address itself, unless that is the home of a site of the owner's. */
    private function addressFor(string $siteName, string $siteUrl, bool $isFirst): string
    {
        $siteUrl = rtrim($siteUrl, '/');

        if ($isFirst && ! $this->isHomeOfAnotherSite($siteUrl, $siteName)) {
            return $siteUrl;
        }

        return $siteUrl . '/' . str()->slug($siteName);
    }

    private function isHomeOfAnotherSite(string $siteUrl, string $siteName): bool
    {
        $address = NormalizeSiteDomainInputAction::run($siteUrl);

        return SiteDomain::query()
            ->where('path', $address->persistencePath())
            ->where(static fn (Builder $query): Builder => $query
                // A site without a host of its own answers at every host.
                ->whereNull('domain')
                ->orWhere(static fn (Builder $query): Builder => $query
                    ->where('domain', $address->host)
                    ->where('port', $address->port)))
            ->whereDoesntHave('site', static fn (Builder $query): Builder => $query->where('name', $siteName))
            ->exists();
    }

    private function ensureDemoSitesSupportAllLanguages(DemoGenerationPlanData $plan): void
    {
        /** @var Collection<int, Language> $languages */
        $languages = Language::query()
            ->whereIn('code', $plan->languageCodes)
            ->get();

        if ($languages->isEmpty()) {
            return;
        }

        foreach ($plan->sites as $sitePlan) {
            $site = Site::query()->where('name', $sitePlan->name)->first();

            if (! $site instanceof Site) {
                continue;
            }

            $this->demoCreator->setupSite($site, $languages);
        }
    }

    private function shouldRunLayoutBuilderDemo(): bool
    {
        return CapellCore::isPackageInstalled(self::LAYOUT_BUILDER_PACKAGE)
            && class_exists(CreateLayoutBuilderDemoSiteAction::class);
    }

    private function runProgressStep(ProgressBar $bar, string $message, callable $callback): void
    {
        $bar->setMessage($this->formatProgressMessage($message));

        $callback();

        $bar->advance();
    }

    /**
     * @param  Collection<int, Language>  $languages
     */
    private function setupSite(
        DemoSiteGenerationPlanData $demoData,
        Site $site,
        Collection $languages,
        Language $defaultLanguage,
        ProgressBar $bar,
    ): void {
        $this->demoCreator->setupSite($site, $languages);

        foreach ($demoData->pages as $pageData) {
            $this->createPagesWithProgress($pageData, $site, $languages, $defaultLanguage, bar: $bar);
        }
    }

    /**
     * @param  Collection<int, Language>  $languages
     */
    private function createPagesWithProgress(
        DemoPagePlanData $pageData,
        Site $site,
        Collection $languages,
        Language $defaultLanguage,
        ?Page $parent = null,
        ?string $parentName = '',
        ?ProgressBar $bar = null,
    ): void {
        $pageNameSource = $pageData->name[$defaultLanguage->code] ?? $pageData->name['en'] ?? '';
        $pageName = Str::title($pageNameSource);
        $fullName = in_array($parentName, [null, '', '0'], true) ? $pageName : sprintf('%s » %s', $parentName, $pageName);

        if ($bar instanceof ProgressBar) {
            $bar->setMessage($this->formatProgressMessage($fullName));
        }

        $parent = $this->demoCreator->createPage(
            $pageData->toContentTreeNode(),
            $site,
            $languages,
            $parent,
            createMedia: $pageData->mediaCount > 0,
        );

        throw_unless($parent instanceof Page);

        if ($bar instanceof ProgressBar) {
            $bar->advance();
        }

        // What somebody put in the bin takes the pages below it along, and so does a page that was left out.
        if (! $parent->exists || $parent->trashed()) {
            return;
        }

        foreach ($pageData->children as $childData) {
            $this->createPagesWithProgress($childData, $site, $languages, $defaultLanguage, $parent, $fullName, $bar);
        }
    }

    private function formatProgressMessage(string $message): string
    {
        if (Str::length($message) <= self::PROGRESS_MESSAGE_WIDTH) {
            return $message;
        }

        return Str::substr($message, 0, self::PROGRESS_MESSAGE_WIDTH - 3) . '...';
    }
}
