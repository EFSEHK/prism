<?php

namespace App\Support;

/**
 * Maps Spatie permission names onto feature modules and the minimum access
 * level required: read (see the feature) or write (add/edit).
 */
class FeaturePermissionMap
{
    public const NONE = 'none';

    public const READ = 'read';

    public const WRITE = 'write';

    public const LEVELS = [self::NONE, self::READ, self::WRITE];

    /**
     * @var array<string, array{modules: list<string>, level: 'read'|'write', roles?: list<string>}>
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
        'mark_attendance' => ['modules' => ['attendance'], 'level' => self::WRITE],
        'verify_attendance' => ['modules' => ['attendance'], 'level' => self::WRITE],
        'view_attendance_reports' => ['modules' => ['attendance', 'reports'], 'level' => self::READ],
        'view_own_attendance' => ['modules' => ['attendance'], 'level' => self::READ, 'roles' => ['parent', 'student']],
        'manage_assessments' => ['modules' => ['marks'], 'level' => self::WRITE],
        'enter_marks' => ['modules' => ['marks'], 'level' => self::WRITE],
        'verify_marks' => ['modules' => ['marks'], 'level' => self::WRITE],
        'view_marks_reports' => ['modules' => ['marks', 'reports'], 'level' => self::READ],
        'view_own_marks' => ['modules' => ['marks'], 'level' => self::READ, 'roles' => ['parent', 'student']],
        'post_homework' => ['modules' => ['homework'], 'level' => self::WRITE],
        'approve_homework' => ['modules' => ['homework', 'approvals'], 'level' => self::WRITE],
        'view_own_homework' => ['modules' => ['homework'], 'level' => self::READ, 'roles' => ['parent', 'student']],
        'manage_timetable' => ['modules' => ['timetable'], 'level' => self::WRITE],
        'manage_online_classes' => ['modules' => ['online'], 'level' => self::WRITE],
        'approve_online_classes' => ['modules' => ['online', 'approvals'], 'level' => self::WRITE],
        'view_own_online_classes' => ['modules' => ['online'], 'level' => self::READ, 'roles' => ['parent', 'student']],
        'manage_fee_vouchers' => ['modules' => ['fees'], 'level' => self::WRITE],
        'view_fee_accounting' => ['modules' => ['fees', 'reports'], 'level' => self::READ],
        'publish_user_broadcasts' => ['modules' => ['notifications'], 'level' => self::WRITE],
        'manage_leave_requests' => ['modules' => ['leave'], 'level' => self::WRITE, 'roles' => ['superadmin', 'admin', 'developer', 'section_head', 'principal', 'vice_principal', 'class_incharge', 'teacher', 'computer_operator']],
        'approve_notification_dispatches' => ['modules' => ['approvals'], 'level' => self::WRITE],
    ];

    public static function handles(string $ability): bool
    {
        return isset(self::MAP[$ability]);
    }

    /**
     * @return array{modules: list<string>, level: 'read'|'write', roles?: list<string>}|null
     */
    public static function for(string $ability): ?array
    {
        return self::MAP[$ability] ?? null;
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
