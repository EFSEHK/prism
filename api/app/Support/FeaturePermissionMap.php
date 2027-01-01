<?php

namespace App\Support;

/**
 * Maps Spatie permission names onto feature modules and the minimum access
 * level required: read (see the feature) or write (add/edit). Split features
 * also name the action a write permission unlocks.
 */
class FeaturePermissionMap
{
    public const NONE = 'none';

    public const READ = 'read';

    public const WRITE = 'write';

    public const LEVELS = [self::NONE, self::READ, self::WRITE];

    /**
     * Write actions for features that need more than a single Write flag.
     *
     * @var array<string, list<array{id: string, label: string, permission: string}>>
     */
    public const ACTIONS = [
        'attendance' => [
            ['id' => 'mark', 'label' => 'Mark', 'permission' => 'mark_attendance'],
            ['id' => 'approve', 'label' => 'Approve', 'permission' => 'verify_attendance'],
        ],
        'marks' => [
            ['id' => 'assessments', 'label' => 'Assessments', 'permission' => 'manage_assessments'],
            ['id' => 'enter', 'label' => 'Enter', 'permission' => 'enter_marks'],
            ['id' => 'verify', 'label' => 'Verify', 'permission' => 'verify_marks'],
        ],
        'homework' => [
            ['id' => 'post', 'label' => 'Post', 'permission' => 'post_homework'],
            ['id' => 'approve', 'label' => 'Approve', 'permission' => 'approve_homework'],
        ],
        'online' => [
            ['id' => 'create', 'label' => 'Create', 'permission' => 'manage_online_classes'],
            ['id' => 'approve', 'label' => 'Approve', 'permission' => 'approve_online_classes'],
        ],
        'leave' => [
            ['id' => 'submit', 'label' => 'Submit', 'permission' => ''],
            ['id' => 'decide', 'label' => 'Decide', 'permission' => 'manage_leave_requests'],
        ],
    ];

    /**
     * @var array<string, array{modules: list<string>, level: 'read'|'write', action?: string, roles?: list<string>}>
     */
    public const MAP = [
        'view_dashboard' => ['modules' => ['dashboard'], 'level' => self::READ],
        'view_parent_dashboard' => ['modules' => ['dashboard'], 'level' => self::READ, 'roles' => ['parent']],
        'view_student_dashboard' => ['modules' => ['dashboard'], 'level' => self::READ, 'roles' => ['student']],
        'manage_users' => ['modules' => ['users'], 'level' => self::WRITE],
        'manage_roles' => ['modules' => ['permissions'], 'level' => self::WRITE],
        'manage_permissions' => ['modules' => ['permissions'], 'level' => self::WRITE],
        'manage_academic_structure' => ['modules' => ['configuration'], 'level' => self::WRITE],
        'manage_student_roster' => ['modules' => ['configuration'], 'level' => self::WRITE],
        'import_aims_data' => ['modules' => ['aims-import'], 'level' => self::WRITE],
        'mark_attendance' => ['modules' => ['attendance'], 'level' => self::WRITE, 'action' => 'mark'],
        'verify_attendance' => ['modules' => ['attendance'], 'level' => self::WRITE, 'action' => 'approve'],
        'view_attendance_reports' => ['modules' => ['attendance', 'reports'], 'level' => self::READ],
        'view_own_attendance' => ['modules' => ['attendance'], 'level' => self::READ, 'roles' => ['parent', 'student']],
        'manage_assessments' => ['modules' => ['marks'], 'level' => self::WRITE, 'action' => 'assessments'],
        'enter_marks' => ['modules' => ['marks'], 'level' => self::WRITE, 'action' => 'enter'],
        'verify_marks' => ['modules' => ['marks'], 'level' => self::WRITE, 'action' => 'verify'],
        'view_marks_reports' => ['modules' => ['marks', 'reports'], 'level' => self::READ],
        'view_own_marks' => ['modules' => ['marks'], 'level' => self::READ, 'roles' => ['parent', 'student']],
        'post_homework' => ['modules' => ['homework'], 'level' => self::WRITE, 'action' => 'post'],
        'approve_homework' => ['modules' => ['homework'], 'level' => self::WRITE, 'action' => 'approve'],
        'view_own_homework' => ['modules' => ['homework'], 'level' => self::READ, 'roles' => ['parent', 'student']],
        'manage_timetable' => ['modules' => ['timetable'], 'level' => self::WRITE],
        'manage_online_classes' => ['modules' => ['online'], 'level' => self::WRITE, 'action' => 'create'],
        'approve_online_classes' => ['modules' => ['online'], 'level' => self::WRITE, 'action' => 'approve'],
        'view_own_online_classes' => ['modules' => ['online'], 'level' => self::READ, 'roles' => ['parent', 'student']],
        'manage_fee_vouchers' => ['modules' => ['fees'], 'level' => self::WRITE],
        'view_fee_accounting' => ['modules' => ['fees', 'reports'], 'level' => self::READ],
        'publish_user_broadcasts' => ['modules' => ['notifications'], 'level' => self::WRITE],
        'manage_leave_requests' => ['modules' => ['leave'], 'level' => self::WRITE, 'action' => 'decide', 'roles' => ['superadmin', 'admin', 'developer', 'section_head', 'principal', 'vice_principal', 'class_incharge', 'teacher', 'computer_operator']],
        'approve_notification_dispatches' => ['modules' => ['approvals'], 'level' => self::WRITE],
    ];

    public static function handles(string $ability): bool
    {
        return isset(self::MAP[$ability]);
    }

    /**
     * @return array{modules: list<string>, level: 'read'|'write', action?: string, roles?: list<string>}|null
     */
    public static function for(string $ability): ?array
    {
        return self::MAP[$ability] ?? null;
    }

    public static function isSplit(string $moduleId): bool
    {
        return isset(self::ACTIONS[$moduleId]);
    }

    /**
     * @return list<array{id: string, label: string, permission: string}>
     */
    public static function actionsFor(string $moduleId): array
    {
        return self::ACTIONS[$moduleId] ?? [];
    }

    /**
     * @return list<string>
     */
    public static function actionIds(string $moduleId): array
    {
        return array_map(fn (array $action) => $action['id'], self::actionsFor($moduleId));
    }

    public static function actionForPermission(string $permission): ?string
    {
        $mapped = self::for($permission);

        return $mapped['action'] ?? null;
    }

    public static function rank(string $level): int
    {
        return match ($level) {
            self::WRITE => 2,
            self::READ => 1,
            default => 0,
        };
    }

    public static function meets(string $actual, string $required): bool
    {
        return self::rank($actual) >= self::rank($required);
    }

    public static function highest(string $a, string $b): string
    {
        return self::rank($a) >= self::rank($b) ? $a : $b;
    }
}
