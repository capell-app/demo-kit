<?php

declare(strict_types=1);

use Capell\Admin\Actions\AssignPermissionsToRole;
use Capell\Admin\Actions\EnsureCapellPermissionsAction;
use Capell\Admin\Actions\SeedDefaultRolesAction;
use Capell\Admin\Enums\PageEnum;
use Capell\Admin\Enums\ResourceEnum;
use Capell\Admin\Filament\Resources\Pages\PageResource;
use Capell\Core\Contracts\Permissions\UserAccess;
use Capell\Core\Models\Page;
use Capell\Core\Models\Site;
use Capell\Core\Models\SiteDomain;
use Capell\DemoKit\Actions\CreateDemoUsersAction;
use Capell\Tests\Fixtures\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

it('refuses to mint known-credential demo users in production', function (): void {
    $originalEnvironment = app()->make('env');
    app()->detectEnvironment(static fn (): string => 'production');

    try {
        expect(function (): void {
            CreateDemoUsersAction::run(new Site);
        })
            ->toThrow(
                RuntimeException::class,
                'Refusing to create known-credential demo users outside the local or testing environment.',
            );

        expect(User::query()->where('email', 'demo@example.com')->exists())->toBeFalse()
            ->and(User::query()->where('email', 'editor@example.com')->exists())->toBeFalse();
    } finally {
        app()->detectEnvironment(static fn (): string => is_string($originalEnvironment) ? $originalEnvironment : 'testing');
    }
});

it('keeps the password somebody chose for a demo person', function (): void {
    $site = Site::factory()->create();
    CreateDemoUsersAction::run($site);
    $admin = User::query()->where('email', 'demo@example.com')->sole();
    $admin->forceFill(['password' => Hash::make('a password of our own')])->save();

    CreateDemoUsersAction::run($site);

    expect(Hash::check('a password of our own', $admin->refresh()->password))->toBeTrue();
});

it('assigns panel access to the demo editor', function (): void {
    config()->set('filament-shield.panel_user.enabled', true);
    config()->set('filament-shield.panel_user.name', 'panel_user');

    $site = Site::factory()->create();

    CreateDemoUsersAction::run($site);

    /** @var User $editor */
    $editor = User::query()->where('email', 'editor@example.com')->firstOrFail();

    expect(Role::query()->where('name', 'panel_user')->exists())->toBeTrue()
        ->and(userHasRole($editor, 'editor'))->toBeTrue()
        ->and(userHasRole($editor, 'panel_user'))->toBeTrue();
});

it('lets the demo editor sign in and open the pages of the demo site', function (bool $madeEarlier): void {
    // As an install comes: Shield hands out no sign-in role, and site teams are off.
    config()->set('filament-shield.panel_user', ['enabled' => false, 'name' => 'panel_user']);
    AssignPermissionsToRole::run(resources: ResourceEnum::cases(), pages: PageEnum::cases());
    EnsureCapellPermissionsAction::run();
    SeedDefaultRolesAction::run();
    $site = Site::factory()->withTranslations()->createOne();
    SiteDomain::factory()->site($site)->default()->createOne();
    $page = Page::factory()->site($site)->withTranslations()->createOne(['name' => 'Opening hours']);

    if ($madeEarlier) {
        // An earlier demo stored the editor's role without its site, and no sign-in role.
        User::factory()->createOne(['email' => 'editor@example.com'])->assignGlobalRole('editor');
    }

    CreateDemoUsersAction::run($site);

    $editor = User::query()->where('email', 'editor@example.com')->firstOrFail();
    expect($editor->getAllAssignedSiteIds()->all())->toBe([$site->getKey()]);

    $this->actingAs($editor)->get(PageResource::getUrl('index', panel: 'admin'))->assertOk()->assertSee('Opening hours');
    $this->get(PageResource::getUrl('edit', ['record' => $page], panel: 'admin'))->assertOk();
})->with(['a new demo' => [false], 'a demo made by an earlier release' => [true]]);

it("gives the demo people Capell roles inside an application's own panel and leaves its roles alone", function (): void {
    config(['capell.install.mode' => 'embedded']);
    $site = Site::factory()->create();
    $tables = static fn (): array => array_map(static fn (string $table): int => DB::table($table)->count(), ['roles', 'permissions', 'model_has_roles', 'model_has_permissions', 'role_has_permissions']);
    $before = $tables();

    CreateDemoUsersAction::run($site);

    $access = resolve(UserAccess::class);
    $admin = User::query()->where('email', 'demo@example.com')->firstOrFail();
    $editor = User::query()->where('email', 'editor@example.com')->firstOrFail();
    expect($access->isGlobalAdministrator($admin))->toBeTrue()
        ->and($access->isGlobalAdministrator($editor))->toBeFalse()
        ->and($access->assignedSiteIds($editor, acrossAllSites: true)->all())->toBe([$site->getKey()])
        ->and($tables())->toBe($before);
});

// Exercise the release configuration explicitly; Testbench also supports hosts without teams.
describe('with permission.teams enabled (post-cutover simulation)', function (): void {
    beforeEach(function (): void {
        config(['permission.teams' => true]);
        resolve(PermissionRegistrar::class)->teams = true;
        resolve(PermissionRegistrar::class)->forgetCachedPermissions();
    });

    afterEach(function (): void {
        resolve(PermissionRegistrar::class)->setPermissionsTeamId(null);
        resolve(PermissionRegistrar::class)->teams = false;
        resolve(PermissionRegistrar::class)->forgetCachedPermissions();
        config(['permission.teams' => false]);
    });

    it('scopes the editor role to its site, and keeps super_admin and panel access global', function (): void {
        config()->set('filament-shield.panel_user.enabled', true);
        config()->set('filament-shield.panel_user.name', 'panel_user');

        $site = Site::factory()->create();
        $otherSite = Site::factory()->create();
        resolve(PermissionRegistrar::class)->setPermissionsTeamId($otherSite->getKey());

        CreateDemoUsersAction::run($site);

        /** @var User $editor */
        $editor = User::query()->where('email', 'editor@example.com')->firstOrFail();
        /** @var User $admin */
        $admin = User::query()->where('email', 'demo@example.com')->firstOrFail();

        expect(userRoleTeamId($editor, 'editor'))->toBe($site->getKey())
            ->and(userRoleTeamId($editor, 'panel_user'))->toBeNull()
            ->and(userRoleTeamId($admin, 'super_admin'))->toBeNull()
            ->and($admin->isGlobalAdmin())->toBeTrue()
            ->and(resolve(PermissionRegistrar::class)->getPermissionsTeamId())->toBe($otherSite->getKey());
    });
});

function userHasRole(User $user, string $roleName): bool
{
    return DB::table('model_has_roles')
        ->join('roles', 'roles.id', '=', 'model_has_roles.role_id')
        ->where('roles.name', $roleName)
        ->where('model_has_roles.model_type', $user->getMorphClass())
        ->where('model_has_roles.model_id', $user->getKey())
        ->exists();
}

function userRoleTeamId(User $user, string $roleName): mixed
{
    return DB::table('model_has_roles')
        ->join('roles', 'roles.id', '=', 'model_has_roles.role_id')
        ->where('roles.name', $roleName)
        ->where('model_has_roles.model_type', $user->getMorphClass())
        ->where('model_has_roles.model_id', $user->getKey())
        ->value('model_has_roles.team_id');
}
