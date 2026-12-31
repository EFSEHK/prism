<?php

namespace App\Support;

use App\Models\User;
use App\Services\FeatureAccess;

class AuthActor
{
    public static function user(): ?User
    {
        if (app()->bound('auth.actor')) {
            return app('auth.actor');
        }

        return auth()->user();
    }

    public static function canManageUsers(): bool
    {
        $actor = self::user();
        if (! $actor) {
            return false;
        }

        return app(FeatureAccess::class)->canRead($actor, 'users');
    }

    public static function canEditUsers(): bool
    {
        $actor = self::user();
        if (! $actor) {
            return false;
        }

        return app(FeatureAccess::class)->canWrite($actor, 'users');
    }

    public static function canImpersonateUsers(): bool
    {
        $actor = self::user();

        return $actor?->hasRole('superadmin') ?? false;
    }

    public static function canManageApps(): bool
    {
        $actor = self::user();

        return $actor?->hasAnyRole(['superadmin', 'developer']) ?? false;
    }
}
