<?php

namespace App\Services;

use App\Models\User;
use App\Support\FeaturePermissionMap;
use Spatie\Permission\Models\Permission;

class FeatureAccess
{
    public function __construct(
        private readonly ModuleCatalogService $catalog,
    ) {}

    public function level(User $user, string $moduleId): string
    {
        $level = $this->catalog->accessForUser($user, $moduleId);
        if ($level === FeaturePermissionMap::NONE) {
            return $level;
        }

        try {
            foreach ($user->getDirectPermissions() as $permission) {
                $mapped = FeaturePermissionMap::for($permission->name);
                if ($mapped === null || ! in_array($moduleId, $mapped['modules'], true)) {
                    continue;
                }
                $level = FeaturePermissionMap::highest($level, $mapped['level']);
            }
        } catch (\Throwable) {
            // Direct permissions can raise read to write, but cannot unhide a feature.
        }

        return $level;
    }

    /**
     * @return array<string, bool>
     */
    public function actions(User $user, string $moduleId): array
    {
        $actions = $this->catalog->actionsForUser($user, $moduleId);
        if ($this->catalog->accessForUser($user, $moduleId) === FeaturePermissionMap::NONE) {
            return $actions;
        }

        try {
            foreach ($user->getDirectPermissions() as $permission) {
                $mapped = FeaturePermissionMap::for($permission->name);
                if ($mapped === null || ! in_array($moduleId, $mapped['modules'], true)) {
                    continue;
                }
                $action = $mapped['action'] ?? null;
                if (is_string($action) && array_key_exists($action, $actions)) {
                    $actions[$action] = true;
                } elseif (($mapped['level'] ?? '') === FeaturePermissionMap::WRITE && $actions === []) {
                    // Simple write features have no action map.
                }
            }
        } catch (\Throwable) {
            // Direct permissions can grant an action, but cannot unhide a feature.
        }

        return $actions;
    }

    public function canAction(User $user, string $moduleId, string $action): bool
    {
        if (! $this->canRead($user, $moduleId)) {
            return false;
        }

        if (! FeaturePermissionMap::isSplit($moduleId)) {
            return $this->canWrite($user, $moduleId);
        }

        return (bool) ($this->actions($user, $moduleId)[$action] ?? false);
    }

    public function canRead(User $user, string $moduleId): bool
    {
        return FeaturePermissionMap::meets($this->level($user, $moduleId), FeaturePermissionMap::READ);
    }

    public function canWrite(User $user, string $moduleId): bool
    {
        return FeaturePermissionMap::meets($this->level($user, $moduleId), FeaturePermissionMap::WRITE);
    }

    /**
     * @return bool|null Null when the ability is not mapped to a feature.
     */
    public function allowsAbility(User $user, string $ability): ?bool
    {
        $mapped = FeaturePermissionMap::for($ability);
        if ($mapped === null) {
            return null;
        }

        $direct = $this->hasDirectPermission($user, $ability);

        $roles = $this->roleNames($user);
        if (! $direct && isset($mapped['roles']) && count(array_intersect($roles, $mapped['roles'])) === 0) {
            return false;
        }

        foreach ($mapped['modules'] as $moduleId) {
            if (! $this->canRead($user, $moduleId)) {
                continue;
            }
            if (($mapped['level'] ?? '') === FeaturePermissionMap::READ) {
                return true;
            }
            if ($direct) {
                return true;
            }
            if (isset($mapped['action'])) {
                if ($this->canAction($user, $moduleId, $mapped['action'])) {
                    return true;
                }
                continue;
            }
            if (FeaturePermissionMap::meets($this->level($user, $moduleId), $mapped['level'])) {
                return true;
            }
        }

        return false;
    }

    /**
     * @return list<string>
     */
    public function effectivePermissionNames(User $user): array
    {
        $names = [];
        foreach (array_keys(FeaturePermissionMap::MAP) as $ability) {
            if ($this->allowsAbility($user, $ability) === true) {
                $names[] = $ability;
            }
        }

        foreach ($user->getDirectPermissions() as $permission) {
            $names[] = $permission->name;
        }

        foreach ($user->getPermissionsViaRoles() as $permission) {
            if (! FeaturePermissionMap::handles($permission->name)) {
                $names[] = $permission->name;
            }
        }

        $names = array_values(array_unique($names));
        sort($names);

        return $names;
    }

    public function attachEffectivePermissions(User $user): User
    {
        $names = $this->effectivePermissionNames($user);
        $permissions = $names === []
            ? collect()
            : Permission::query()->whereIn('name', $names)->where('guard_name', 'web')->get();

        $user->setRelation('permissions', $permissions);

        return $user;
    }

    /**
     * @return list<string>
     */
    public function effectivePermissionNamesForRole(string $roleName): array
    {
        $names = [];
        foreach (FeaturePermissionMap::MAP as $ability => $mapped) {
            if (isset($mapped['roles']) && ! in_array($roleName, $mapped['roles'], true)) {
                continue;
            }
            foreach ($mapped['modules'] as $moduleId) {
                $level = $this->catalog->accessForRole($roleName, $moduleId);
                if (($mapped['level'] ?? '') === FeaturePermissionMap::READ) {
                    if (FeaturePermissionMap::meets($level, FeaturePermissionMap::READ)) {
                        $names[] = $ability;
                        break;
                    }
                    continue;
                }
                if (isset($mapped['action'])) {
                    if ($this->catalog->roleCanAction($roleName, $moduleId, $mapped['action'])) {
                        $names[] = $ability;
                        break;
                    }
                    continue;
                }
                if (FeaturePermissionMap::meets($level, $mapped['level'])) {
                    $names[] = $ability;
                    break;
                }
            }
        }

        $names = array_values(array_unique($names));
        sort($names);

        return $names;
    }

    /**
     * @return list<string>
     */
    public function roleNames(User $user): array
    {
        return $user->getRoleNames()
            ->map(fn (string $name) => strtolower($name))
            ->values()
            ->all();
    }

    private function hasDirectPermission(User $user, string $ability): bool
    {
        try {
            return $user->hasDirectPermission($ability);
        } catch (\Throwable) {
            return false;
        }
    }
}
