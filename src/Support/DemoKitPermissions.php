<?php

declare(strict_types=1);

namespace Capell\DemoKit\Support;

use Capell\Admin\Filament\Pages\ExtensionsPage;
use Capell\Admin\Support\Permissions\CapellAbility;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Auth\Authenticatable;

final class DemoKitPermissions
{
    public static function canManage(?Authenticatable $actor): bool
    {
        return CapellAbility::allowsFor($actor, ExtensionsPage::MANAGE_PERMISSION);
    }

    public static function authorize(?Authenticatable $actor): void
    {
        throw_unless(
            self::canManage($actor),
            AuthorizationException::class,
            __('capell-demo-kit::actions.manage_permission_required'),
        );
    }
}
