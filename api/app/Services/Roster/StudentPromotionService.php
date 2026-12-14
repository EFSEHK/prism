<?php

namespace App\Services\Roster;

use App\Models\AcademicYear;
use App\Models\Student;
use App\Models\StudentEnrollment;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Year-end promotion, detain/repeat, graduation, and mid-year section transfer.
 *
 * Refresh the AIMS source export and re-import it before promotion day so
 * students.section_id and students.study_group_id match AIMS. Those columns stay
 * the current mirror AIMS writes. student_enrollments is admin-only history.
 * Do not call this service from Aims* importers.
 */
class StudentPromotionService
{
    /**
     * @param  list<array<string, mixed>>  $items
     * @return array<string, mixed>
     */
    public function preview(int $toAcademicYearId, array $items): array
    {
        return $this->present(true, null, $this->plan($toAcademicYearId, $items));
    }

    /**
     * Close each student's current enrollment and open the next one.
     * Graduation closes history as graduated, deactivates the student, and revokes tokens.
     *
     * Rollback reactivates a graduated student but does not restore revoked tokens.
     *
     * @param  list<array<string, mixed>>  $items
     * @return array<string, mixed>
     */
    public function apply(int $toAcademicYearId, array $items): array
    {
        // Refresh the AIMS source before promotion day. This write is admin history only.
        return DB::transaction(function () use ($toAcademicYearId, $items) {
            $ids = collect($items)->pluck('student_id')->map(fn ($id) => (int) $id)->all();
            Student::query()->whereIn('id', $ids)->lockForUpdate()->get();

            $plan = $this->plan($toAcademicYearId, $items);
            $batchUuid = (string) Str::uuid();
            $batchSort = $this->nextBatchSort();

            foreach ($plan as $change) {
                $this->applyChange($change, $batchUuid, $batchSort);
            }

            return $this->present(false, $batchUuid, $plan);
        });
    }

    /**
     * @return array{batch_uuid: string, removed: int, reopened: int}
     */
    public function rollback(?string $batchUuid = null): array
    {
        return DB::transaction(function () use ($batchUuid) {
            $latest = $this->latestBatchUuid();
            if ($latest === null) {
                throw ValidationException::withMessages([
                    'batch_uuid' => 'No promotion batch to roll back.',
                ]);
            }
            if ($batchUuid !== null && $batchUuid !== '' && $batchUuid !== $latest) {
                throw ValidationException::withMessages([
                    'batch_uuid' => 'Only the latest promotion batch can be rolled back.',
                ]);
            }

            $opened = StudentEnrollment::query()
                ->where('batch_uuid', $latest)
                ->lockForUpdate()
                ->get();
            $closed = StudentEnrollment::query()
                ->where('closed_batch_uuid', $latest)
                ->lockForUpdate()
                ->orderBy('id')
                ->get();

            if ($opened->isEmpty() && $closed->isEmpty()) {
                throw ValidationException::withMessages([
                    'batch_uuid' => 'Batch not found.',
                ]);
            }

            $snapshots = [];
            foreach ($opened as $row) {
                $snapshots[$row->student_id] = [
                    'section_id' => $row->prior_section_id,
                    'study_group_id' => $row->prior_study_group_id,
                    'is_active' => $row->prior_is_active,
                ];
                $row->delete();
            }

            $mirror = [];
            foreach ($closed as $row) {
                $wasGraduated = $row->status === StudentEnrollment::STATUS_GRADUATED;
                $row->update([
                    'status' => StudentEnrollment::STATUS_ACTIVE,
                    'ended_at' => null,
                    'closed_batch_uuid' => null,
                    'closed_batch_sort' => null,
                ]);
                $mirror[$row->student_id] = [
                    'section_id' => $row->section_id,
                    'study_group_id' => $row->study_group_id,
                    'reactivate' => ($mirror[$row->student_id]['reactivate'] ?? false) || $wasGraduated,
                ];
            }

            foreach ($mirror as $studentId => $prior) {
                $this->restoreStudent($studentId, $prior['section_id'], $prior['study_group_id'], $prior['reactivate'] ? true : null);
            }

            foreach ($snapshots as $studentId => $prior) {
                if (isset($mirror[$studentId])) {
                    continue;
                }
                $this->restoreStudent(
                    $studentId,
                    $prior['section_id'],
                    $prior['study_group_id'],
                    $prior['is_active']
                );
            }

            return [
                'batch_uuid' => $latest,
                'removed' => $opened->count(),
                'reopened' => $closed->count(),
            ];
        });
    }

    /**
     * @return array<string, mixed>
     */
    public function transfer(Student $student, int $sectionId, int $studyGroupId, ?string $note = null): array
    {
        $placement = $this->currentPlacement($student->load(['enrollments' => function ($q) {
            $q->where('status', StudentEnrollment::STATUS_ACTIVE)->orderByDesc('id');
        }]));

        if ($placement['academic_year_id'] === null) {
            throw ValidationException::withMessages([
                'academic_year_id' => 'Set a current academic year before transferring a student with no enrollment history.',
            ]);
        }

        return $this->apply((int) $placement['academic_year_id'], [[
            'student_id' => $student->id,
            'action' => 'transfer',
            'section_id' => $sectionId,
            'study_group_id' => $studyGroupId,
            'note' => $note,
        ]]);
    }

    /**
     * Students whose section or study group mirror disagrees with the latest active enrollment.
     * A mismatch usually means AIMS (or another writer) changed the mirror after admin history was recorded.
     * Refresh the AIMS source before promotion day; do not "fix" this inside Aims* importers.
     *
     * @return array{count: int, rows: list<array<string, mixed>>}
     */
    public function drift(): array
    {
        $latestIds = StudentEnrollment::query()
            ->selectRaw('max(id) as id')
            ->where('status', StudentEnrollment::STATUS_ACTIVE)
            ->groupBy('student_id');

        $enrollments = StudentEnrollment::query()
            ->with(['student:id,first_name,last_name,admission_no,section_id,study_group_id'])
            ->whereIn('id', $latestIds)
            ->whereHas('student')
            ->orderBy('student_id')
            ->get();

        $rows = [];
        foreach ($enrollments as $enrollment) {
            $student = $enrollment->student;
            if ($student === null) {
                continue;
            }
            $sectionDrift = ! $this->sameId($student->section_id, $enrollment->section_id);
            $groupDrift = ! $this->sameId($student->study_group_id, $enrollment->study_group_id);
            if (! $sectionDrift && ! $groupDrift) {
                continue;
            }

            $rows[] = [
                'student_id' => $student->id,
                'admission_no' => $student->admission_no,
                'name' => trim($student->first_name.' '.$student->last_name),
                'student_section_id' => $student->section_id,
                'student_study_group_id' => $student->study_group_id,
                'enrollment_id' => $enrollment->id,
                'enrollment_section_id' => $enrollment->section_id,
                'enrollment_study_group_id' => $enrollment->study_group_id,
                'academic_year_id' => $enrollment->academic_year_id,
            ];
        }

        return [
            'count' => count($rows),
            'rows' => $rows,
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $items
     * @return list<array<string, mixed>>
     */
    private function plan(int $toAcademicYearId, array $items): array
    {
        $ids = collect($items)->pluck('student_id')->map(fn ($id) => (int) $id)->unique()->values();
        $students = Student::query()
            ->with(['enrollments' => function ($q) {
                $q->where('status', StudentEnrollment::STATUS_ACTIVE)->orderByDesc('id');
            }])
            ->whereIn('id', $ids)
            ->get()
            ->keyBy('id');

        $plan = [];
        $seen = [];

        foreach ($items as $index => $item) {
            $studentId = (int) $item['student_id'];
            if (isset($seen[$studentId])) {
                throw ValidationException::withMessages([
                    "items.$index.student_id" => 'Student is listed more than once.',
                ]);
            }
            $seen[$studentId] = true;

            $student = $students->get($studentId);
            if ($student === null) {
                throw ValidationException::withMessages([
                    "items.$index.student_id" => 'Student not found.',
                ]);
            }

            $action = (string) $item['action'];
            if (! $student->is_active) {
                throw ValidationException::withMessages([
                    "items.$index.student_id" => $action === 'graduate'
                        ? 'Student is already inactive.'
                        : 'Only active students can be moved.',
                ]);
            }

            $placement = $this->currentPlacement($student);
            $fromYear = $placement['academic_year_id'];
            $fromSection = $placement['section_id'];
            $fromGroup = $placement['study_group_id'];

            if (in_array($action, ['promote', 'detain'], true)) {
                if ($fromYear === null) {
                    throw ValidationException::withMessages([
                        "items.$index.student_id" => 'Student has no academic year. Set a current session year or an active enrollment before promotion.',
                    ]);
                }
                if ((int) $fromYear === $toAcademicYearId) {
                    throw ValidationException::withMessages([
                        "items.$index.action" => 'Choose a different target session year. Use transfer to move section within the same year.',
                    ]);
                }
            }

            $toSection = $fromSection;
            $toGroup = $fromGroup;
            $targetYear = $toAcademicYearId;

            if ($action === 'promote') {
                if (empty($item['section_id']) || empty($item['study_group_id'])) {
                    throw ValidationException::withMessages([
                        "items.$index.section_id" => 'Promote requires a target section and study group.',
                    ]);
                }
                $toSection = (int) $item['section_id'];
                $toGroup = (int) $item['study_group_id'];
            } elseif ($action === 'detain') {
                if ($fromGroup === null) {
                    throw ValidationException::withMessages([
                        "items.$index.study_group_id" => 'Student has no study group to repeat.',
                    ]);
                }
                // Repeat option: same class section and study group, new year row.
                $toSection = $fromSection;
                $toGroup = $fromGroup;
            } elseif ($action === 'graduate') {
                $targetYear = $fromYear ?? $toAcademicYearId;
            } elseif ($action === 'transfer') {
                if ($fromYear === null) {
                    throw ValidationException::withMessages([
                        'academic_year_id' => 'Set a current academic year before transferring a student with no enrollment history.',
                    ]);
                }
                if ((int) $fromYear !== $toAcademicYearId) {
                    throw ValidationException::withMessages([
                        'academic_year_id' => 'Transfer stays in the current academic year.',
                    ]);
                }
                if (empty($item['section_id']) || empty($item['study_group_id'])) {
                    throw ValidationException::withMessages([
                        'section_id' => 'Transfer requires a section and study group.',
                    ]);
                }
                $toSection = (int) $item['section_id'];
                $toGroup = (int) $item['study_group_id'];
                $targetYear = (int) $fromYear;
                if ($this->sameId($fromSection, $toSection) && $this->sameId($fromGroup, $toGroup)) {
                    throw ValidationException::withMessages([
                        'section_id' => 'Student is already in that section and study group.',
                    ]);
                }
            } else {
                throw ValidationException::withMessages([
                    "items.$index.action" => 'Unknown action.',
                ]);
            }

            $note = $item['note'] ?? null;
            if ($note === '') {
                $note = null;
            }

            $plan[] = [
                'student_id' => $studentId,
                'action' => $action,
                'from_academic_year_id' => $fromYear,
                'to_academic_year_id' => $targetYear,
                'from_section_id' => $fromSection,
                'to_section_id' => $toSection,
                'from_study_group_id' => $fromGroup,
                'to_study_group_id' => $toGroup,
                'close_status' => $this->closeStatus($action),
                'closes_enrollment' => $placement['enrollment'] !== null,
                'student_is_active' => $action !== 'graduate',
                'mirror_drift' => ! $this->sameId($student->section_id, $fromSection)
                    || ! $this->sameId($student->study_group_id, $fromGroup),
                'note' => $note,
            ];
        }

        return $plan;
    }

    /**
     * @param  array<string, mixed>  $change
     */
    private function applyChange(array $change, string $batchUuid, int $batchSort): void
    {
        $student = Student::query()->findOrFail($change['student_id']);
        $activeRows = StudentEnrollment::query()
            ->where('student_id', $student->id)
            ->where('status', StudentEnrollment::STATUS_ACTIVE)
            ->lockForUpdate()
            ->orderBy('id')
            ->get();

        foreach ($activeRows as $row) {
            $payload = [
                'status' => $change['close_status'],
                'ended_at' => now(),
                'closed_batch_uuid' => $batchUuid,
                'closed_batch_sort' => $batchSort,
            ];
            if ($change['action'] === 'graduate' && $change['note'] !== null) {
                $payload['note'] = $change['note'];
            }
            $row->update($payload);
        }

        if ($change['action'] === 'graduate') {
            if ($activeRows->isEmpty()) {
                StudentEnrollment::query()->create([
                    'student_id' => $student->id,
                    'academic_year_id' => $change['to_academic_year_id'],
                    'section_id' => $student->section_id,
                    'study_group_id' => $student->study_group_id,
                    'status' => StudentEnrollment::STATUS_GRADUATED,
                    'started_at' => now(),
                    'ended_at' => now(),
                    'note' => $change['note'],
                    'batch_uuid' => $batchUuid,
                    'batch_sort' => $batchSort,
                    'prior_section_id' => $student->section_id,
                    'prior_study_group_id' => $student->study_group_id,
                    'prior_is_active' => $student->is_active,
                ]);
            }

            $student->update(['is_active' => false]);
            $student->loadMissing('user');
            // Linked login is revoked with the same helper used when a student is deactivated.
            if ($student->user && method_exists($student->user, 'revokeSessionsAndDevices')) {
                $student->user->revokeSessionsAndDevices();
            }

            return;
        }

        if ($change['to_study_group_id'] === null) {
            throw ValidationException::withMessages([
                'study_group_id' => 'A study group is required.',
            ]);
        }

        StudentEnrollment::query()->create([
            'student_id' => $student->id,
            'academic_year_id' => $change['to_academic_year_id'],
            'section_id' => $change['to_section_id'],
            'study_group_id' => $change['to_study_group_id'],
            'status' => StudentEnrollment::STATUS_ACTIVE,
            'started_at' => now(),
            'note' => $change['note'],
            'batch_uuid' => $batchUuid,
            'batch_sort' => $batchSort,
            'prior_section_id' => $student->section_id,
            'prior_study_group_id' => $student->study_group_id,
            'prior_is_active' => $student->is_active,
        ]);

        $student->update([
            'section_id' => $change['to_section_id'],
            'study_group_id' => $change['to_study_group_id'],
        ]);
    }

    private function restoreStudent(int $studentId, mixed $sectionId, mixed $studyGroupId, mixed $isActive): void
    {
        $student = Student::query()->find($studentId);
        if ($student === null) {
            return;
        }

        $updates = ['section_id' => $sectionId];
        if ($studyGroupId !== null) {
            $updates['study_group_id'] = $studyGroupId;
        }
        if ($isActive !== null) {
            $updates['is_active'] = (bool) $isActive;
        }
        $student->update($updates);
    }

    private function currentPlacement(Student $student): array
    {
        $active = $student->relationLoaded('enrollments')
            ? $student->enrollments->first()
            : StudentEnrollment::query()
                ->where('student_id', $student->id)
                ->where('status', StudentEnrollment::STATUS_ACTIVE)
                ->orderByDesc('id')
                ->first();

        if ($active) {
            return [
                'enrollment' => $active,
                'academic_year_id' => (int) $active->academic_year_id,
                'section_id' => $active->section_id !== null ? (int) $active->section_id : null,
                'study_group_id' => $active->study_group_id !== null ? (int) $active->study_group_id : null,
            ];
        }

        $yearId = AcademicYear::query()->where('is_current', true)->value('id');

        return [
            'enrollment' => null,
            'academic_year_id' => $yearId !== null ? (int) $yearId : null,
            'section_id' => $student->section_id !== null ? (int) $student->section_id : null,
            'study_group_id' => $student->study_group_id !== null ? (int) $student->study_group_id : null,
        ];
    }

    private function closeStatus(string $action): string
    {
        return match ($action) {
            'promote' => StudentEnrollment::STATUS_PROMOTED,
            'detain' => StudentEnrollment::STATUS_DETAINED,
            'graduate' => StudentEnrollment::STATUS_GRADUATED,
            'transfer' => StudentEnrollment::STATUS_TRANSFERRED,
            default => StudentEnrollment::STATUS_ENDED,
        };
    }

    private function nextBatchSort(): int
    {
        $open = (int) StudentEnrollment::query()->max('batch_sort');
        $closed = (int) StudentEnrollment::query()->max('closed_batch_sort');

        return max($open, $closed) + 1;
    }

    private function latestBatchUuid(): ?string
    {
        $opened = StudentEnrollment::query()
            ->whereNotNull('batch_uuid')
            ->orderByDesc('batch_sort')
            ->orderByDesc('id')
            ->first();
        $closed = StudentEnrollment::query()
            ->whereNotNull('closed_batch_uuid')
            ->orderByDesc('closed_batch_sort')
            ->orderByDesc('id')
            ->first();

        $openSort = (int) ($opened->batch_sort ?? 0);
        $closeSort = (int) ($closed->closed_batch_sort ?? 0);
        if ($openSort === 0 && $closeSort === 0) {
            return null;
        }
        if ($openSort >= $closeSort) {
            return $opened?->batch_uuid;
        }

        return $closed?->closed_batch_uuid;
    }

    /**
     * @param  list<array<string, mixed>>  $plan
     * @return array<string, mixed>
     */
    private function present(bool $dryRun, ?string $batchUuid, array $plan): array
    {
        $summary = ['promote' => 0, 'detain' => 0, 'graduate' => 0, 'transfer' => 0];
        foreach ($plan as $change) {
            $summary[$change['action']] = ($summary[$change['action']] ?? 0) + 1;
        }

        return [
            'dry_run' => $dryRun,
            'batch_uuid' => $batchUuid,
            'summary' => $summary,
            'changes' => array_map(fn (array $change) => [
                'student_id' => $change['student_id'],
                'action' => $change['action'],
                'from_academic_year_id' => $change['from_academic_year_id'],
                'to_academic_year_id' => $change['to_academic_year_id'],
                'from_section_id' => $change['from_section_id'],
                'to_section_id' => $change['to_section_id'],
                'from_study_group_id' => $change['from_study_group_id'],
                'to_study_group_id' => $change['to_study_group_id'],
                'close_status' => $change['close_status'],
                'closes_enrollment' => $change['closes_enrollment'],
                'student_is_active' => $change['student_is_active'],
                'mirror_drift' => $change['mirror_drift'],
            ], $plan),
        ];
    }

    private function sameId(mixed $left, mixed $right): bool
    {
        if ($left === null && $right === null) {
            return true;
        }
        if ($left === null || $right === null) {
            return false;
        }

        return (int) $left === (int) $right;
    }
}
