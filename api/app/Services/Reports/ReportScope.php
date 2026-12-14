<?php

namespace App\Services\Reports;

use App\Models\StaffAssignment;
use App\Models\Student;
use App\Models\User;
use Illuminate\Support\Facades\Log;

class ReportScope
{
    private const UNSCOPED_ROLES = [
        'superadmin', 'admin', 'principal', 'vice_principal', 'developer',
    ];

    private const FEE_UNSCOPED_ROLES = [
        'superadmin', 'admin', 'principal', 'vice_principal', 'developer', 'accountant',
    ];

    public function enforceEnabled(): bool
    {
        return (bool) config('efsc.staff_scope_enforce', false);
    }

    public function isUnscoped(User $user, bool $forFees = false): bool
    {
        $roles = $forFees ? self::FEE_UNSCOPED_ROLES : self::UNSCOPED_ROLES;

        return $user->hasAnyRole($roles);
    }

    /**
     * @return list<int>
     */
    public function assignedSectionIds(User $user): array
    {
        return StaffAssignment::query()
            ->where('user_id', $user->id)
            ->whereNotNull('section_id')
            ->pluck('section_id')
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values()
            ->all();
    }

    /**
     * @return list<int>
     */
    public function assignedStudyGroupIds(User $user): array
    {
        return StaffAssignment::query()
            ->where('user_id', $user->id)
            ->whereNotNull('study_group_id')
            ->pluck('study_group_id')
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values()
            ->all();
    }

    /**
     * @return list<int>
     */
    public function assignedSchoolClassIds(User $user): array
    {
        return StaffAssignment::query()
            ->where('user_id', $user->id)
            ->whereNotNull('school_class_id')
            ->pluck('school_class_id')
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values()
            ->all();
    }

    /**
     * @return list<int>
     */
    public function assignedAreaIds(User $user): array
    {
        return StaffAssignment::query()
            ->where('user_id', $user->id)
            ->whereNotNull('area_id')
            ->pluck('area_id')
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values()
            ->all();
    }

    public function assertSectionAccess(User $user, ?int $sectionId, string $context = 'section'): void
    {
        if ($sectionId === null || $this->isUnscoped($user)) {
            return;
        }

        $allowed = in_array($sectionId, $this->assignedSectionIds($user), true);
        $this->resolveAccess($user, $allowed, $context, ['section_id' => $sectionId]);
    }

    public function assertStudyGroupAccess(User $user, ?int $studyGroupId, string $context = 'study_group'): void
    {
        if ($studyGroupId === null || $this->isUnscoped($user)) {
            return;
        }

        $allowed = in_array($studyGroupId, $this->assignedStudyGroupIds($user), true);
        if (! $allowed) {
            // Also allow if assignment is by section that owns students in this group — keep simple: study_group or section match
            $sectionIds = $this->assignedSectionIds($user);
            if ($sectionIds !== []) {
                $allowed = Student::query()
                    ->where('study_group_id', $studyGroupId)
                    ->whereIn('section_id', $sectionIds)
                    ->exists();
            }
        }

        $this->resolveAccess($user, $allowed, $context, ['study_group_id' => $studyGroupId]);
    }

    public function assertStudentAccess(User $user, int $studentId, string $context = 'student'): void
    {
        if ($user->hasRole('parent')) {
            abort_unless($user->children()->where('students.id', $studentId)->exists(), 403);

            return;
        }
        if ($user->hasRole('student')) {
            abort_unless($user->studentProfile?->id === $studentId, 403);

            return;
        }
        if ($this->isUnscoped($user)) {
            return;
        }

        $student = Student::query()->find($studentId);
        if (! $student) {
            abort(404);
        }

        $allowed = false;
        if ($student->section_id && in_array((int) $student->section_id, $this->assignedSectionIds($user), true)) {
            $allowed = true;
        }
        if (! $allowed && $student->study_group_id && in_array((int) $student->study_group_id, $this->assignedStudyGroupIds($user), true)) {
            $allowed = true;
        }

        $this->resolveAccess($user, $allowed, $context, ['student_id' => $studentId]);
    }

    public function assertAreaOrClassAccess(User $user, ?int $areaId, ?int $schoolClassId): void
    {
        if ($this->isUnscoped($user)) {
            return;
        }

        if ($schoolClassId) {
            $allowed = in_array($schoolClassId, $this->assignedSchoolClassIds($user), true)
                || StaffAssignment::query()
                    ->where('user_id', $user->id)
                    ->whereHas('section', fn ($q) => $q->where('school_class_id', $schoolClassId))
                    ->exists();
            $this->resolveAccess($user, $allowed, 'school_class', ['school_class_id' => $schoolClassId]);

            return;
        }

        if ($areaId) {
            $allowed = in_array($areaId, $this->assignedAreaIds($user), true)
                || StaffAssignment::query()
                    ->where('user_id', $user->id)
                    ->where(function ($q) use ($areaId) {
                        $q->where('area_id', $areaId)
                            ->orWhereHas('schoolClass', fn ($qq) => $qq->where('area_id', $areaId));
                    })
                    ->exists();
            $this->resolveAccess($user, $allowed, 'area', ['area_id' => $areaId]);
        }
    }

    /**
     * @param  array<string, mixed>  $meta
     */
    private function resolveAccess(User $user, bool $allowed, string $context, array $meta = []): void
    {
        if ($allowed) {
            return;
        }

        $payload = array_merge([
            'user_id' => $user->id,
            'context' => $context,
            'enforce' => $this->enforceEnabled(),
        ], $meta);

        if (! $this->enforceEnabled()) {
            Log::info('staff_scope.would_deny', $payload);

            return;
        }

        Log::warning('staff_scope.denied', $payload);
        abort(403, 'Not assigned to this '.$context.'.');
    }
}
