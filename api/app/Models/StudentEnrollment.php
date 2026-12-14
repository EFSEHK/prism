<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StudentEnrollment extends Model
{
    public const STATUS_ACTIVE = 'active';

    public const STATUS_PROMOTED = 'promoted';

    public const STATUS_TRANSFERRED = 'transferred';

    public const STATUS_ENDED = 'ended';

    public const STATUS_GRADUATED = 'graduated';

    public const STATUS_DETAINED = 'detained';

    public const STATUSES = [
        self::STATUS_ACTIVE,
        self::STATUS_PROMOTED,
        self::STATUS_TRANSFERRED,
        self::STATUS_ENDED,
        self::STATUS_GRADUATED,
        self::STATUS_DETAINED,
    ];

    protected $fillable = [
        'student_id',
        'academic_year_id',
        'section_id',
        'study_group_id',
        'status',
        'started_at',
        'ended_at',
        'note',
        'batch_uuid',
        'batch_sort',
        'closed_batch_uuid',
        'closed_batch_sort',
        'prior_section_id',
        'prior_study_group_id',
        'prior_is_active',
    ];

    protected function casts(): array
    {
        return [
            'started_at' => 'datetime',
            'ended_at' => 'datetime',
            'prior_is_active' => 'boolean',
            'batch_sort' => 'integer',
            'closed_batch_sort' => 'integer',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (StudentEnrollment $enrollment) {
            if (! in_array($enrollment->status, self::STATUSES, true)) {
                throw new \InvalidArgumentException('Invalid enrollment status.');
            }
        });
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    public function academicYear(): BelongsTo
    {
        return $this->belongsTo(AcademicYear::class);
    }

    public function section(): BelongsTo
    {
        return $this->belongsTo(Section::class);
    }

    public function studyGroup(): BelongsTo
    {
        return $this->belongsTo(StudyGroup::class);
    }
}
