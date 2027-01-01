<?php

namespace App\Services;

use App\Models\ModuleSetting;
use App\Models\User;
use App\Support\FeaturePermissionMap;
use Illuminate\Support\Collection;
use Spatie\Permission\Models\Role;

/**
 * Single source of truth for Prism staff/learner module nav enablement.
 * Defaults live in code; superadmin/developer overrides persist in module_settings.
 */
class ModuleCatalogService
{
    public const STATUSES = ['live', 'coming_soon', 'disabled'];

    public const ACCESS_NONE = FeaturePermissionMap::NONE;

    public const ACCESS_READ = FeaturePermissionMap::READ;

    public const ACCESS_WRITE = FeaturePermissionMap::WRITE;

    public const ACCESS_LEVELS = FeaturePermissionMap::LEVELS;

    private const STAFF_ROLES = [
        'superadmin',
        'admin',
        'principal',
        'vice_principal',
        'section_head',
        'class_incharge',
        'teacher',
        'computer_operator',
    ];

    private const APPROVE_ROLES = [
        'superadmin',
        'admin',
        'principal',
        'vice_principal',
        'section_head',
        'class_incharge',
    ];

    private const TIMETABLE_ROLES = [
        'superadmin',
        'admin',
        'computer_operator',
        'teacher',
    ];

    private const FEES_ROLES = [
        'superadmin',
        'admin',
        'accountant',
        'computer_operator',
    ];

    private const BROADCAST_ROLES = [
        'superadmin',
        'admin',
        'principal',
        'vice_principal',
        'section_head',
        'class_incharge',
        'teacher',
        'computer_operator',
    ];

    private const LEAVE_ROLES = [
        'superadmin',
        'admin',
        'section_head',
        'parent',
    ];

    private const MANAGE_USERS_ROLES = [
        'superadmin',
        'admin',
        'computer_operator',
    ];

    private const AIMS_IMPORT_ROLES = [
        'superadmin',
        'developer',
        'admin',
        'vice_principal',
        'computer_operator',
        'accountant',
    ];

    private const ACADEMIC_ROLES = [
        'superadmin',
        'admin',
        'developer',
        'computer_operator',
    ];

    private const ROSTER_ROLES = [
        'computer_operator',
        'section_head',
        'class_incharge',
    ];

    private const LEARNER_ROLES = ['parent', 'student'];

    private const LEARNER_MODULE_IDS = [
        'homework',
        'marks',
        'attendance',
        'timetable',
        'notifications',
        'fees',
        'online',
        'leave',
    ];

    private const ALL_ROLES = [
        'superadmin',
        'developer',
        'admin',
        'principal',
        'vice_principal',
        'section_head',
        'class_incharge',
        'teacher',
        'computer_operator',
        'accountant',
        'parent',
        'student',
        'guest',
    ];

    private const ROLE_ORDER = [
        'superadmin',
        'admin',
        'developer',
        'principal',
        'vice_principal',
        'section_head',
        'class_incharge',
        'teacher',
        'computer_operator',
        'accountant',
        'parent',
        'student',
        'guest',
    ];

    private const ROLE_LABELS = [
        'superadmin' => 'Super Admin',
        'admin' => 'Admin',
        'developer' => 'Developer',
        'principal' => 'Principal',
        'vice_principal' => 'Vice Principal',
        'section_head' => 'Section Head',
        'class_incharge' => 'Class Incharge',
        'teacher' => 'Teacher',
        'computer_operator' => 'Computer Operator',
        'accountant' => 'Accountant',
        'parent' => 'Parent',
        'student' => 'Student',
        'guest' => 'Guest',
    ];

    /** @var Collection<string, ModuleSetting>|null */
    private ?Collection $settingsById = null;

    /**
     * @return list<array{
     *   id: string,
     *   label: string,
     *   enabled: bool,
     *   platforms: list<string>,
     *   route_web: string|null,
     *   route_mobile: string|null
     * }>
     */
    public function forUser(User $user, ?string $platform = null): array
    {
        $roles = $user->getRoleNames()
            ->map(fn (string $name) => strtolower($name))
            ->values()
            ->all();

        $isLearner = $this->hasAnyRole($roles, self::LEARNER_ROLES)
            && ! $this->hasAnyRole($roles, self::STAFF_ROLES)
            && ! $this->hasAnyRole($roles, ['developer', 'accountant']);

        $modules = $isLearner
            ? $this->learnerModules($roles)
            : $this->staffModules($user, $roles);

        if ($platform !== null && $platform !== '') {
            $platform = strtolower($platform);
            $modules = array_values(array_filter(
                $modules,
                fn (array $module) => in_array($platform, $module['platforms'], true)
            ));
        }

        return $modules;
    }

    public function userCanAccessModule(User $user, string $moduleId, ?string $platform = null): bool
    {
        foreach ($this->forUser($user, $platform) as $module) {
            if ($module['id'] === $moduleId) {
                return true;
            }
        }

        return false;
    }

    /**
     * Full catalog for Apps admin UI (defaults merged with persisted overrides).
     *
     * @return list<array<string, mixed>>
     */
    public function adminCatalog(): array
    {
        $out = [];
        foreach ($this->definitions() as $definition) {
            $resolved = $this->resolveDefinition($definition);
            $out[] = [
                'id' => $resolved['id'],
                'label' => $resolved['label'],
                'status' => $resolved['status'],
                'coming_soon' => $resolved['status'] === 'coming_soon',
                'platforms' => $resolved['platforms'],
                'route_web' => $resolved['route_web'],
                'route_mobile' => $resolved['route_mobile'],
                'visible_roles' => $resolved['visible_roles'],
                'role_access' => $resolved['role_access'],
                'default_status' => $this->defaultStatus($definition),
                'default_visible_roles' => $definition['visible_roles'],
                'locked_roles' => $definition['locked_roles'] ?? [],
                'read_only' => (bool) ($definition['read_only'] ?? false),
                'editable' => (bool) ($definition['editable'] ?? true),
            ];
        }

        return $out;
    }

    /**
     * @param  list<array{id: string, status?: string, visible_roles?: list<string>|null}>  $items
     * @return list<array<string, mixed>>
     */
    public function syncSettings(array $items): array
    {
        $byId = collect($this->definitions())->keyBy('id');

        foreach ($items as $item) {
            $id = (string) ($item['id'] ?? '');
            $definition = $byId->get($id);
            if (! $definition || ($definition['editable'] ?? true) === false) {
                continue;
            }

            $status = $item['status'] ?? null;
            if (! is_string($status) || ! in_array($status, self::STATUSES, true)) {
                $status = $this->defaultStatus($definition);
            }

            $roles = $item['visible_roles'] ?? null;
            if (! is_array($roles)) {
                $roles = $definition['visible_roles'];
            }
            $roles = $this->normalizeRoles($roles, $definition['locked_roles'] ?? []);

            $resolved = $this->resolveDefinition($definition);
            $roleAccess = $resolved['role_access'];
            foreach ($this->matrixRoles() as $role) {
                if (in_array($role, $roles, true)) {
                    if ($this->cellAccess($roleAccess[$role] ?? self::ACCESS_NONE) === self::ACCESS_NONE) {
                        $roleAccess[$role] = $this->defaultCellWhenVisible($definition, $role);
                    }
                } else {
                    $roleAccess[$role] = $this->noneCell((string) $definition['id']);
                }
            }
            $roleAccess = $this->normalizeRoleAccess($roleAccess, $definition);
            $roles = $this->visibleRolesFromAccess($roleAccess, $definition['locked_roles'] ?? []);

            ModuleSetting::query()->updateOrCreate(
                ['module_id' => $id],
                [
                    'status' => $status,
                    'visible_roles' => $roles,
                    'role_access' => $roleAccess,
                ]
            );
        }

        $this->settingsById = null;

        return $this->adminCatalog();
    }

    /**
     * @return list<string>
     */
    public function assignableRoles(): array
    {
        return self::ALL_ROLES;
    }

    /**
     * @return list<string>
     */
    public function matrixRoles(): array
    {
        $existing = [];
        try {
            $existing = Role::query()->pluck('name')->map(fn ($name) => strtolower((string) $name))->all();
        } catch (\Throwable) {
            $existing = self::ALL_ROLES;
        }

        $ordered = [];
        foreach (self::ROLE_ORDER as $role) {
            if (in_array($role, $existing, true) || in_array($role, self::ALL_ROLES, true)) {
                $ordered[] = $role;
            }
        }
        foreach ($existing as $role) {
            if (! in_array($role, $ordered, true)) {
                $ordered[] = $role;
            }
        }

        return $ordered;
    }

    public function roleLabel(string $role): string
    {
        return self::ROLE_LABELS[$role] ?? ucwords(str_replace('_', ' ', $role));
    }

    /**
     * @return array{
     *   roles: list<array{name: string, label: string}>,
     *   features: list<array<string, mixed>>,
     *   access: array<string, array<string, string>>
     * }
     */
    public function permissionsMatrix(): array
    {
        $roles = array_map(fn (string $name) => [
            'name' => $name,
            'label' => $this->roleLabel($name),
        ], $this->matrixRoles());

        $features = [];
        $access = [];
        foreach ($this->definitions() as $definition) {
            $resolved = $this->resolveDefinition($definition);
            $features[] = [
                'id' => $resolved['id'],
                'label' => $resolved['label'],
                'read_only' => (bool) ($definition['read_only'] ?? false),
                'editable' => (bool) ($definition['editable'] ?? true),
                'locked_roles' => $definition['locked_roles'] ?? [],
                'actions' => array_map(
                    fn (array $action) => ['id' => $action['id'], 'label' => $action['label']],
                    FeaturePermissionMap::actionsFor($resolved['id'])
                ),
            ];
            $access[$resolved['id']] = $resolved['role_access'];
        }

        return [
            'roles' => $roles,
            'features' => $features,
            'access' => $access,
        ];
    }

    /**
     * @param  array<string, array<string, mixed>>  $access
     * @return array<string, mixed>
     */
    public function syncPermissionsMatrix(array $access): array
    {
        $byId = collect($this->definitions())->keyBy('id');

        foreach ($access as $moduleId => $roleMap) {
            if (! is_string($moduleId) || ! is_array($roleMap)) {
                continue;
            }
            $definition = $byId->get($moduleId);
            if (! $definition || ($definition['editable'] ?? true) === false) {
                continue;
            }

            $resolved = $this->resolveDefinition($definition);
            $roleAccess = $this->normalizeRoleAccess($roleMap, $definition);
            $visible = $this->visibleRolesFromAccess($roleAccess, $definition['locked_roles'] ?? []);

            ModuleSetting::query()->updateOrCreate(
                ['module_id' => $moduleId],
                [
                    'status' => $resolved['status'],
                    'visible_roles' => $visible,
                    'role_access' => $roleAccess,
                ]
            );
        }

        $this->settingsById = null;

        return $this->permissionsMatrix();
    }

    public function accessForUser(User $user, string $moduleId): string
    {
        $roles = $user->getRoleNames()
            ->map(fn (string $name) => strtolower($name))
            ->values()
            ->all();

        return $this->accessForRoles($roles, $moduleId);
    }

    /**
     * @param  list<string>|string  $rolesOrModule
     */
    public function accessForRole(string $role, string $moduleId): string
    {
        return $this->accessForRoles([strtolower($role)], $moduleId);
    }

    /**
     * @param  list<string>  $roles
     * @param  array<string, mixed>|string  $resolvedOrId
     */
    public function accessForRoles(array $roles, array|string $resolvedOrId): string
    {
        $resolved = is_array($resolvedOrId)
            ? $resolvedOrId
            : $this->resolvedById($resolvedOrId);

        if ($resolved === null) {
            return self::ACCESS_NONE;
        }

        if (($resolved['status'] ?? null) === 'disabled') {
            return self::ACCESS_NONE;
        }

        $highest = self::ACCESS_NONE;
        $roleAccess = $resolved['role_access'] ?? [];
        foreach ($roles as $role) {
            $level = $this->cellLevel($roleAccess[strtolower($role)] ?? self::ACCESS_NONE, (string) ($resolved['id'] ?? ''));
            $highest = FeaturePermissionMap::highest($highest, $level);
        }

        if (! empty($resolved['read_only']) && $highest === self::ACCESS_WRITE) {
            return self::ACCESS_READ;
        }

        return $highest;
    }

    /**
     * @param  list<string>  $roles
     * @return array<string, bool>
     */
    public function actionsForRoles(array $roles, array|string $resolvedOrId): array
    {
        $resolved = is_array($resolvedOrId)
            ? $resolvedOrId
            : $this->resolvedById($resolvedOrId);

        $moduleId = is_array($resolved) ? (string) ($resolved['id'] ?? '') : (string) $resolvedOrId;
        $actions = $this->emptyActions($moduleId);
        if ($resolved === null || ($resolved['status'] ?? null) === 'disabled') {
            return $actions;
        }

        $roleAccess = $resolved['role_access'] ?? [];
        foreach ($roles as $role) {
            $cell = $this->normalizeCell($roleAccess[strtolower($role)] ?? self::ACCESS_NONE, $resolved, strtolower($role));
            if (($cell['access'] ?? self::ACCESS_NONE) === self::ACCESS_NONE) {
                continue;
            }
            foreach ($cell['actions'] as $actionId => $enabled) {
                if ($enabled) {
                    $actions[$actionId] = true;
                }
            }
        }

        return $actions;
    }

    /**
     * @return array<string, bool>
     */
    public function actionsForUser(User $user, string $moduleId): array
    {
        $roles = $user->getRoleNames()
            ->map(fn (string $name) => strtolower($name))
            ->values()
            ->all();

        return $this->actionsForRoles($roles, $moduleId);
    }

    public function roleCanAction(string $role, string $moduleId, string $action): bool
    {
        return (bool) ($this->actionsForRoles([strtolower($role)], $moduleId)[$action] ?? false);
    }

    /**
     * @return array<string, mixed>|null
     */
    private function resolvedById(string $moduleId): ?array
    {
        foreach ($this->definitions() as $definition) {
            if ($definition['id'] === $moduleId) {
                return $this->resolveDefinition($definition);
            }
        }

        if ($moduleId === 'dashboard') {
            return $this->resolveDefinition([
                'id' => 'dashboard',
                'label' => 'Dashboard',
                'platforms' => ['web', 'mobile'],
                'route_web' => '/dashboard',
                'route_mobile' => 'dashboard',
                'coming_soon' => false,
                'visible_roles' => self::LEARNER_ROLES,
                'editable' => false,
                'read_only' => true,
            ]);
        }

        return null;
    }

    /**
     * @param  list<string>  $roles
     * @return list<array<string, mixed>>
     */
    private function staffModules(User $user, array $roles): array
    {
        $enabled = [];

        foreach ($this->definitions() as $definition) {
            $resolved = $this->resolveDefinition($definition);
            if ($resolved['status'] === 'disabled') {
                continue;
            }
            if (! $this->isAllowed($user, $roles, $resolved)) {
                continue;
            }

            $enabled[] = $this->toModulePayload(
                $resolved,
                $this->accessForRoles($roles, $resolved),
                $this->actionsForRoles($roles, $resolved),
            );
        }

        return $enabled;
    }

    /**
     * @param  list<string>  $roles
     * @return list<array<string, mixed>>
     */
    private function learnerModules(array $roles): array
    {
        $byId = collect($this->definitions())->keyBy('id');

        $dashboard = $this->resolveDefinition([
            'id' => 'dashboard',
            'label' => 'Dashboard',
            'platforms' => ['web', 'mobile'],
            'route_web' => '/dashboard',
            'route_mobile' => 'dashboard',
            'coming_soon' => false,
            'visible_roles' => self::LEARNER_ROLES,
            'editable' => false,
            'read_only' => true,
            'write_roles' => [],
        ]);

        $modules = [$this->toModulePayload(
            $dashboard,
            $this->accessForRoles($roles, $dashboard),
            $this->actionsForRoles($roles, $dashboard),
        )];

        foreach (self::LEARNER_MODULE_IDS as $id) {
            $definition = $byId->get($id);
            if (! $definition) {
                continue;
            }
            $resolved = $this->resolveDefinition($definition);
            if ($resolved['status'] === 'disabled') {
                continue;
            }
            $access = $this->accessForRoles($roles, $resolved);
            if ($access === self::ACCESS_NONE) {
                continue;
            }
            $modules[] = $this->toModulePayload($resolved, $access, $this->actionsForRoles($roles, $resolved));
        }

        return $modules;
    }

    /**
     * @param  array<string, mixed>  $definition
     * @return array{
     *   id: string,
     *   label: string,
     *   enabled: bool,
     *   status: 'live'|'coming_soon'|'disabled',
     *   coming_soon: bool,
     *   platforms: list<string>,
     *   route_web: string|null,
     *   route_mobile: string|null
     * }
     */
    private function toModulePayload(array $definition, string $access = self::ACCESS_READ, array $actions = []): array
    {
        $status = $definition['status'] ?? $this->defaultStatus($definition);
        if (! in_array($status, self::STATUSES, true)) {
            $status = $this->defaultStatus($definition);
        }

        return [
            'id' => $definition['id'],
            'label' => $definition['label'],
            'enabled' => $status !== 'disabled',
            'status' => $status,
            'coming_soon' => $status === 'coming_soon',
            'platforms' => $definition['platforms'],
            'route_web' => $definition['route_web'],
            'route_mobile' => $definition['route_mobile'],
            'access' => $access,
            'actions' => $actions,
        ];
    }

    /**
     * @param  array<string, mixed>  $definition
     * @return array<string, mixed>
     */
    private function resolveDefinition(array $definition): array
    {
        $setting = $this->settings()->get($definition['id']);
        $status = $setting?->status;
        if (! is_string($status) || ! in_array($status, self::STATUSES, true)) {
            $status = $this->defaultStatus($definition);
        }

        $visible = $setting?->visible_roles;
        if (! is_array($visible)) {
            $visible = $definition['visible_roles'];
        }
        $visible = $this->normalizeRoles($visible, $definition['locked_roles'] ?? []);

        $storedAccess = $setting?->role_access;
        $roleAccess = is_array($storedAccess)
            ? $this->normalizeRoleAccess($storedAccess, $definition)
            : $this->defaultRoleAccess($definition, $visible);

        $definition['status'] = $status;
        $definition['coming_soon'] = $status === 'coming_soon';
        $definition['role_access'] = $roleAccess;
        $definition['visible_roles'] = $this->visibleRolesFromAccess($roleAccess, $definition['locked_roles'] ?? []);

        return $definition;
    }

    /**
     * @param  array<string, mixed>  $resolved
     * @param  list<string>  $roles
     */
    private function isAllowed(User $user, array $roles, array $resolved): bool
    {
        return $this->accessForRoles($roles, $resolved) !== self::ACCESS_NONE;
    }

    /**
     * @param  array<string, mixed>  $definition
     */
    private function defaultStatus(array $definition): string
    {
        if (isset($definition['status']) && in_array($definition['status'], self::STATUSES, true)) {
            return $definition['status'];
        }

        return ! empty($definition['coming_soon']) ? 'coming_soon' : 'live';
    }

    /**
     * @param  list<mixed>  $roles
     * @param  list<string>  $locked
     * @return list<string>
     */
    private function normalizeRoles(array $roles, array $locked): array
    {
        $normalized = [];
        foreach ($roles as $role) {
            if (! is_string($role)) {
                continue;
            }
            $role = strtolower(trim($role));
            if ($role === '' || ! in_array($role, self::ALL_ROLES, true)) {
                continue;
            }
            $normalized[] = $role;
        }

        foreach ($locked as $role) {
            $normalized[] = strtolower($role);
        }

        return array_values(array_unique($normalized));
    }

    /**
     * @return Collection<string, ModuleSetting>
     */
    private function settings(): Collection
    {
        if ($this->settingsById === null) {
            try {
                $this->settingsById = ModuleSetting::query()->get()->keyBy('module_id');
            } catch (\Throwable) {
                $this->settingsById = collect();
            }
        }

        return $this->settingsById;
    }

    /**
     * @return list<array{
     *   id: string,
     *   label: string,
     *   platforms: list<string>,
     *   route_web: string|null,
     *   route_mobile: string|null,
     *   coming_soon: bool,
     *   visible_roles: list<string>,
     *   locked_roles?: list<string>,
     *   editable?: bool,
     *   gate?: callable
     * }>
     */
    private function definitions(): array
    {
        $configRoles = array_values(array_unique([...self::ACADEMIC_ROLES, ...self::ROSTER_ROLES]));

        return [
            [
                'id' => 'dashboard',
                'label' => 'Dashboard',
                'platforms' => ['web', 'mobile'],
                'route_web' => '/home',
                'route_mobile' => 'dashboard',
                'coming_soon' => false,
                'visible_roles' => array_values(array_unique([...self::STAFF_ROLES, 'developer', 'accountant', ...self::LEARNER_ROLES, 'guest'])),
                'locked_roles' => [],
                'editable' => false,
                'read_only' => true,
                'write_roles' => [],
                'gate' => fn (User $user, array $roles, array $allowed): bool => true,
            ],
            [
                'id' => 'users',
                'label' => 'Users',
                'platforms' => ['web', 'mobile'],
                'route_web' => '/admin/users',
                'route_mobile' => 'users',
                'coming_soon' => false,
                'visible_roles' => self::MANAGE_USERS_ROLES,
                'locked_roles' => ['superadmin'],
                'write_roles' => ['superadmin', 'admin'],
            ],
            [
                'id' => 'configuration',
                'label' => 'Configuration',
                'platforms' => ['web', 'mobile'],
                'route_web' => '/admin/academic',
                'route_mobile' => 'configuration',
                'coming_soon' => false,
                'visible_roles' => $configRoles,
                'locked_roles' => ['superadmin'],
                'write_roles' => ['superadmin', 'admin', 'developer'],
                'gate' => function (User $user, array $roles, array $allowed): bool {
                    return $this->rolesHavePermission($roles, 'manage_academic_structure')
                        || $this->rolesHavePermission($roles, 'manage_student_roster')
                        || $this->hasAnyRole($roles, $allowed);
                },
            ],
            [
                'id' => 'permissions',
                'label' => 'Permissions',
                'platforms' => ['web', 'mobile'],
                'route_web' => '/admin/permissions',
                'route_mobile' => 'permissions',
                'coming_soon' => false,
                'visible_roles' => ['superadmin'],
                'locked_roles' => ['superadmin'],
                'editable' => false,
                'write_roles' => ['superadmin'],
            ],
            [
                'id' => 'apps',
                'label' => 'Apps',
                'platforms' => ['web'],
                'route_web' => '/admin/apps',
                'route_mobile' => null,
                'coming_soon' => false,
                'visible_roles' => ['superadmin', 'developer'],
                'locked_roles' => ['superadmin', 'developer'],
                'editable' => false,
                'write_roles' => ['superadmin', 'developer'],
            ],
            [
                'id' => 'aims-import',
                'label' => 'AIMS Import',
                'platforms' => ['web'],
                'route_web' => '/admin/aims-import',
                'route_mobile' => null,
                'coming_soon' => false,
                'visible_roles' => self::AIMS_IMPORT_ROLES,
                'locked_roles' => ['superadmin'],
                'write_roles' => self::AIMS_IMPORT_ROLES,
                'gate' => function (User $user, array $roles, array $allowed): bool {
                    return $this->rolesHavePermission($roles, 'import_aims_data')
                        || $this->hasAnyRole($roles, $allowed);
                },
            ],
            [
                'id' => 'approvals',
                'label' => 'Approvals',
                'platforms' => ['web', 'mobile'],
                'route_web' => '/approvals',
                'route_mobile' => 'approvals',
                'coming_soon' => false,
                'visible_roles' => self::APPROVE_ROLES,
                'locked_roles' => ['superadmin'],
                'write_roles' => ['superadmin', 'admin'],
            ],
            [
                'id' => 'attendance',
                'label' => 'Attendance',
                'platforms' => ['web', 'mobile'],
                'route_web' => '/attendance',
                'route_mobile' => 'attendance',
                'coming_soon' => false,
                'visible_roles' => array_values(array_unique([...self::STAFF_ROLES, ...self::LEARNER_ROLES])),
                'locked_roles' => [],
                'write_roles' => ['superadmin', 'admin', 'developer'],
            ],
            [
                'id' => 'marks',
                'label' => 'Marks',
                'platforms' => ['web', 'mobile'],
                'route_web' => '/marks',
                'route_mobile' => 'marks',
                'coming_soon' => false,
                'visible_roles' => array_values(array_unique([...self::STAFF_ROLES, ...self::LEARNER_ROLES])),
                'locked_roles' => [],
                'write_roles' => ['superadmin', 'admin', 'developer'],
            ],
            [
                'id' => 'homework',
                'label' => 'Homework',
                'platforms' => ['web', 'mobile'],
                'route_web' => '/homework',
                'route_mobile' => 'homework',
                'coming_soon' => false,
                'visible_roles' => array_values(array_unique([...self::STAFF_ROLES, ...self::LEARNER_ROLES])),
                'locked_roles' => [],
                'write_roles' => ['superadmin', 'admin', 'developer'],
            ],
            [
                'id' => 'timetable',
                'label' => 'Timetable',
                'platforms' => ['web', 'mobile'],
                'route_web' => '/timetable',
                'route_mobile' => 'timetable',
                'coming_soon' => false,
                'visible_roles' => array_values(array_unique([...self::TIMETABLE_ROLES, ...self::LEARNER_ROLES])),
                'locked_roles' => [],
                'write_roles' => ['superadmin', 'admin', 'developer'],
            ],
            [
                'id' => 'online',
                'label' => 'Online',
                'platforms' => ['web', 'mobile'],
                'route_web' => '/online-classes',
                'route_mobile' => 'online',
                'coming_soon' => false,
                'visible_roles' => array_values(array_unique([...self::STAFF_ROLES, ...self::LEARNER_ROLES])),
                'locked_roles' => [],
                'write_roles' => ['superadmin', 'admin', 'developer'],
            ],
            [
                'id' => 'fees',
                'label' => 'Fees',
                'platforms' => ['web', 'mobile'],
                'route_web' => '/fees',
                'route_mobile' => 'fees',
                'coming_soon' => false,
                'visible_roles' => array_values(array_unique([...self::FEES_ROLES, ...self::LEARNER_ROLES])),
                'locked_roles' => [],
                'write_roles' => ['superadmin', 'admin', 'developer'],
            ],
            [
                'id' => 'reports',
                'label' => 'Reports',
                'platforms' => ['web'],
                'route_web' => '/reports',
                'route_mobile' => null,
                'coming_soon' => false,
                'visible_roles' => [
                    'superadmin',
                    'admin',
                    'developer',
                    'principal',
                    'vice_principal',
                    'section_head',
                    'class_incharge',
                    'teacher',
                    'accountant',
                    'computer_operator',
                ],
                'locked_roles' => ['superadmin'],
                'read_only' => true,
                'write_roles' => [],
                'gate' => function (User $user, array $roles, array $allowed): bool {
                    return $this->rolesHavePermission($roles, 'view_attendance_reports')
                        || $this->rolesHavePermission($roles, 'view_marks_reports')
                        || $this->rolesHavePermission($roles, 'view_fee_accounting');
                },
            ],
            [
                'id' => 'settings',
                'label' => 'Settings',
                'platforms' => ['web'],
                'route_web' => '/admin/settings',
                'route_mobile' => null,
                'coming_soon' => false,
                'visible_roles' => ['superadmin', 'admin', 'developer', 'computer_operator'],
                'locked_roles' => ['superadmin'],
                'write_roles' => ['superadmin', 'admin'],
                'gate' => function (User $user, array $roles, array $allowed): bool {
                    return $this->rolesHavePermission($roles, 'manage_academic_structure')
                        || $this->hasAnyRole($roles, ['superadmin', 'admin']);
                },
            ],
            [
                'id' => 'audit',
                'label' => 'Audit log',
                'platforms' => ['web'],
                'route_web' => '/admin/audit-log',
                'route_mobile' => null,
                'coming_soon' => false,
                'visible_roles' => ['superadmin', 'admin'],
                'locked_roles' => ['superadmin', 'admin'],
                'editable' => false,
                'read_only' => true,
                'write_roles' => [],
            ],
            [
                'id' => 'notifications',
                'label' => 'Notifications',
                'platforms' => ['web', 'mobile'],
                'route_web' => '/notifications',
                'route_mobile' => 'notifications',
                'coming_soon' => false,
                'visible_roles' => array_values(array_unique([...self::BROADCAST_ROLES, ...self::LEARNER_ROLES])),
                'locked_roles' => [],
                'write_roles' => ['superadmin', 'admin', 'developer'],
            ],
            [
                'id' => 'leave',
                'label' => 'Leave',
                'platforms' => ['web', 'mobile'],
                'route_web' => '/leave',
                'route_mobile' => 'leave',
                'coming_soon' => false,
                'visible_roles' => array_values(array_unique([...self::LEAVE_ROLES, 'student'])),
                'locked_roles' => [],
                'write_roles' => ['superadmin', 'admin', 'developer', 'parent'],
            ],
        ];
    }

    /**
     * @param  array<string, mixed>  $definition
     * @param  list<string>  $visible
     * @return array<string, array{access: string, actions: array<string, bool>}>
     */
    private function defaultRoleAccess(array $definition, array $visible): array
    {
        $access = [];
        foreach ($this->matrixRoles() as $role) {
            $access[$role] = $this->computeDefaultCell($definition, $role, $visible);
        }

        return $this->normalizeRoleAccess($access, $definition);
    }

    /**
     * @param  array<string, mixed>  $definition
     * @param  list<string>  $visible
     * @return array{access: string, actions: array<string, bool>}
     */
    private function computeDefaultCell(array $definition, string $role, array $visible): array
    {
        $role = strtolower($role);
        if ($role === 'superadmin') {
            return $this->maxCell($definition);
        }

        $locked = $definition['locked_roles'] ?? [];
        if (! in_array($role, $visible, true) && ! in_array($role, $locked, true)) {
            return $this->noneCell((string) $definition['id']);
        }

        return $this->defaultCellWhenVisible($definition, $role);
    }

    /**
     * @param  array<string, mixed>  $definition
     * @return array{access: string, actions: array<string, bool>}
     */
    private function defaultCellWhenVisible(array $definition, string $role): array
    {
        $moduleId = (string) $definition['id'];
        if (! empty($definition['read_only'])) {
            return $this->makeCell(self::ACCESS_READ, $moduleId);
        }

        $grantAll = $role === 'superadmin' || in_array($role, $definition['write_roles'] ?? [], true);
        if ($moduleId === 'leave' && $role === 'parent') {
            $grantAll = false;
        }
        if (! FeaturePermissionMap::isSplit($moduleId)) {
            if ($grantAll || $this->roleHasWritePermissionForModule($role, $moduleId)) {
                return $this->makeCell(self::ACCESS_WRITE, $moduleId);
            }

            return $this->makeCell(self::ACCESS_READ, $moduleId);
        }

        $actions = $this->emptyActions($moduleId);
        $any = false;
        foreach (FeaturePermissionMap::actionsFor($moduleId) as $action) {
            $enabled = $grantAll;
            if (! $enabled && $action['permission'] !== '' && $this->rolesHavePermission([$role], $action['permission'])) {
                $enabled = true;
            }
            if (! $enabled && $action['id'] === 'submit' && $role === 'parent') {
                $enabled = true;
            }
            $actions[$action['id']] = $enabled;
            $any = $any || $enabled;
        }

        return $this->makeCell(self::ACCESS_READ, $moduleId, $actions);
    }

    /**
     * @param  array<string, mixed>  $definition
     */
    private function maxAccess(array $definition): string
    {
        return ! empty($definition['read_only']) ? self::ACCESS_READ : self::ACCESS_WRITE;
    }

    /**
     * @param  array<string, mixed>  $definition
     * @return array{access: string, actions: array<string, bool>}
     */
    private function maxCell(array $definition): array
    {
        $moduleId = (string) $definition['id'];
        if (! empty($definition['read_only'])) {
            return $this->makeCell(self::ACCESS_READ, $moduleId);
        }
        if (FeaturePermissionMap::isSplit($moduleId)) {
            return $this->makeCell(self::ACCESS_READ, $moduleId, $this->allActions($moduleId));
        }

        return $this->makeCell(self::ACCESS_WRITE, $moduleId);
    }

    /**
     * @param  array<string, mixed>  $access
     * @param  array<string, mixed>  $definition
     * @return array<string, array{access: string, actions: array<string, bool>}>
     */
    private function normalizeRoleAccess(array $access, array $definition): array
    {
        $normalized = [];
        $editable = (bool) ($definition['editable'] ?? true);
        $visible = $definition['visible_roles'] ?? [];
        $moduleId = (string) $definition['id'];

        foreach ($this->matrixRoles() as $role) {
            $raw = $access[$role] ?? null;
            $cell = $this->normalizeCell($raw, $definition, $role);

            if ($role === 'superadmin') {
                $cell = $this->maxCell($definition);
            } elseif (! $editable) {
                $cell = $this->computeDefaultCell($definition, $role, is_array($visible) ? $visible : []);
            } elseif (in_array($role, $definition['locked_roles'] ?? [], true) && $cell['access'] === self::ACCESS_NONE) {
                $cell = $this->defaultCellWhenVisible($definition, $role);
            }

            if (! empty($definition['read_only'])) {
                $cell['access'] = $cell['access'] === self::ACCESS_NONE ? self::ACCESS_NONE : self::ACCESS_READ;
                $cell['actions'] = $this->emptyActions($moduleId);
            }

            if ($cell['access'] === self::ACCESS_NONE) {
                $cell = $this->noneCell($moduleId);
            } elseif (FeaturePermissionMap::isSplit($moduleId) && $cell['access'] === self::ACCESS_WRITE) {
                $cell['access'] = self::ACCESS_READ;
            }

            $normalized[$role] = $cell;
        }

        return $normalized;
    }

    /**
     * @param  array<string, mixed>  $roleAccess
     * @param  list<string>  $locked
     * @return list<string>
     */
    private function visibleRolesFromAccess(array $roleAccess, array $locked): array
    {
        $roles = [];
        foreach ($roleAccess as $role => $cell) {
            if ($this->cellAccess($cell) !== self::ACCESS_NONE) {
                $roles[] = $role;
            }
        }

        return $this->normalizeRoles($roles, $locked);
    }

    /**
     * @param  array<string, mixed>  $definition
     * @return array{access: string, actions: array<string, bool>}
     */
    private function normalizeCell(mixed $raw, array $definition, string $role): array
    {
        $moduleId = (string) $definition['id'];
        if (is_string($raw) && in_array($raw, self::ACCESS_LEVELS, true)) {
            if ($raw === self::ACCESS_NONE) {
                return $this->noneCell($moduleId);
            }
            if ($raw === self::ACCESS_READ) {
                return $this->makeCell(self::ACCESS_READ, $moduleId);
            }

            if (FeaturePermissionMap::isSplit($moduleId)) {
                return $this->legacyWriteCell($definition, $role);
            }

            return $this->makeCell(self::ACCESS_WRITE, $moduleId);
        }

        if (! is_array($raw)) {
            return $this->computeDefaultCell($definition, $role, $definition['visible_roles'] ?? []);
        }

        $level = $raw['access'] ?? $raw['level'] ?? null;
        if (! is_string($level) || ! in_array($level, self::ACCESS_LEVELS, true)) {
            return $this->computeDefaultCell($definition, $role, $definition['visible_roles'] ?? []);
        }

        $actions = $this->emptyActions($moduleId);
        $incoming = is_array($raw['actions'] ?? null) ? $raw['actions'] : [];
        foreach (FeaturePermissionMap::actionIds($moduleId) as $actionId) {
            $actions[$actionId] = (bool) ($incoming[$actionId] ?? false);
        }

        if ($level === self::ACCESS_WRITE && FeaturePermissionMap::isSplit($moduleId) && $incoming === []) {
            return $this->legacyWriteCell($definition, $role);
        }

        return $this->makeCell($level, $moduleId, $actions);
    }

    /**
     * Previous matrices stored a single Write flag. Keep that grant, except
     * parent leave Write meant submit, not decide.
     *
     * @param  array<string, mixed>  $definition
     * @return array{access: string, actions: array<string, bool>}
     */
    private function legacyWriteCell(array $definition, string $role): array
    {
        $moduleId = (string) $definition['id'];
        if ($moduleId === 'leave' && $role === 'parent') {
            return $this->makeCell(self::ACCESS_READ, $moduleId, ['submit' => true, 'decide' => false]);
        }

        return $this->makeCell(self::ACCESS_READ, $moduleId, $this->allActions($moduleId));
    }

    /**
     * @param  array<string, bool>  $actions
     * @return array{access: string, actions: array<string, bool>}
     */
    private function makeCell(string $access, string $moduleId, array $actions = []): array
    {
        $normalized = $this->emptyActions($moduleId);
        foreach ($normalized as $actionId => $_) {
            $normalized[$actionId] = (bool) ($actions[$actionId] ?? false);
        }

        return [
            'access' => $access,
            'actions' => $normalized,
        ];
    }

    /**
     * @return array{access: string, actions: array<string, bool>}
     */
    private function noneCell(string $moduleId): array
    {
        return $this->makeCell(self::ACCESS_NONE, $moduleId);
    }

    /**
     * @return array<string, bool>
     */
    private function emptyActions(string $moduleId): array
    {
        $actions = [];
        foreach (FeaturePermissionMap::actionIds($moduleId) as $actionId) {
            $actions[$actionId] = false;
        }

        return $actions;
    }

    /**
     * @return array<string, bool>
     */
    private function allActions(string $moduleId): array
    {
        $actions = [];
        foreach (FeaturePermissionMap::actionIds($moduleId) as $actionId) {
            $actions[$actionId] = true;
        }

        return $actions;
    }

    private function cellAccess(mixed $cell): string
    {
        if (is_string($cell) && in_array($cell, self::ACCESS_LEVELS, true)) {
            return $cell;
        }
        if (is_array($cell) && isset($cell['access']) && is_string($cell['access'])) {
            return $cell['access'];
        }

        return self::ACCESS_NONE;
    }

    private function cellLevel(mixed $cell, string $moduleId): string
    {
        $access = $this->cellAccess($cell);
        if ($access === self::ACCESS_NONE) {
            return self::ACCESS_NONE;
        }
        if (! FeaturePermissionMap::isSplit($moduleId)) {
            return $access === self::ACCESS_WRITE ? self::ACCESS_WRITE : self::ACCESS_READ;
        }

        $actions = is_array($cell) ? ($cell['actions'] ?? []) : [];
        foreach ($actions as $enabled) {
            if ($enabled) {
                return self::ACCESS_WRITE;
            }
        }

        return self::ACCESS_READ;
    }

    /**
     * @param  list<string>  $roles
     * @param  list<string>  $allowed
     */
    private function hasAnyRole(array $roles, array $allowed): bool
    {
        return count(array_intersect($roles, $allowed)) > 0;
    }

    private function roleHasWritePermissionForModule(string $role, string $moduleId): bool
    {
        foreach (FeaturePermissionMap::MAP as $ability => $mapped) {
            if (($mapped['level'] ?? '') !== self::ACCESS_WRITE) {
                continue;
            }
            if (! in_array($moduleId, $mapped['modules'], true)) {
                continue;
            }
            if ($this->rolesHavePermission([$role], $ability)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  list<string>  $roles
     */
    private function rolesHavePermission(array $roles, string $permission): bool
    {
        foreach ($roles as $role) {
            if ($role === 'superadmin') {
                return true;
            }
            try {
                if (Role::findByName($role, 'web')->hasPermissionTo($permission)) {
                    return true;
                }
            } catch (\Throwable) {
                continue;
            }
        }

        return false;
    }
}
