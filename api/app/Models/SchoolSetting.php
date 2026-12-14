<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SchoolSetting extends Model
{
    protected $fillable = [
        'school_name',
        'address',
        'attendance_threshold_percent',
        'pass_mark',
        'contact',
    ];

    protected function casts(): array
    {
        return [
            'attendance_threshold_percent' => 'integer',
            'pass_mark' => 'integer',
        ];
    }

    /**
     * The single settings row, or an unsaved model of code defaults when the table is empty.
     * Reports use these defaults until an admin saves a row.
     */
    public static function current(): self
    {
        $row = static::query()->orderBy('id')->first();
        if ($row) {
            return $row;
        }

        return new static(static::codeDefaults());
    }

    /**
     * @return array{school_name: null, address: null, attendance_threshold_percent: int, pass_mark: int, contact: null}
     */
    public static function codeDefaults(): array
    {
        return [
            'school_name' => null,
            'address' => null,
            'attendance_threshold_percent' => 75,
            'pass_mark' => 40,
            'contact' => null,
        ];
    }
}
