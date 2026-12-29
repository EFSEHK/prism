<?php

namespace Database\Seeders;

use App\Models\AcademicYear;
use App\Models\Area;
use App\Models\SchoolClass;
use App\Models\Section;
use App\Support\CaseInsensitiveName;
use Illuminate\Database\Seeder;

class SchoolDataSeeder extends Seeder
{
    /**
     * Area → class → section names for the current academic year.
     *
     * @var array<string, array<string, list<string>>>
     */
    private const STRUCTURE = [
        'Middle Boys' => [
            '6TH' => ['GREEN', 'BLUE', 'ORANGE'],
            '7TH' => ['WHITE', 'GREEN', 'BLUE', 'ORANGE'],
            '8TH' => ['WHITE', 'GREEN', 'BLUE', 'ORANGE'],
        ],
        'Middle Girls' => [
            '6TH' => ['GREEN', 'BLUE'],
            '7TH' => ['GREEN', 'BLUE', 'ORANGE'],
            '8TH' => ['GREEN', 'BLUE', 'ORANGE'],
        ],
        'Matric Boys' => [
            '9TH' => ['WHITE', 'GREEN', 'BLUE', 'ORANGE'],
            '10TH' => ['WHITE', 'GREEN', 'ORANGE', 'BLUE'],
        ],
        'Matric Girls' => [
            '9TH' => ['WHITE', 'GREEN', 'BLUE'],
            '10TH' => ['GREEN', 'WHITE', 'BLUE'],
        ],
        'College Boys' => [
            '11TH' => ['WHITE', 'GREEN', 'BLUE'],
            '12TH' => ['WHITE', 'GREEN', 'BLUE'],
        ],
        'College Girls' => [
            '11TH' => ['WHITE', 'GREEN', 'BLUE', 'RED'],
            '12TH' => ['WHITE', 'GREEN', 'BLUE', 'RED'],
        ],
    ];

    public function run(): void
    {
        $year = CaseInsensitiveName::find(AcademicYear::query(), '2026-27')
            ?? AcademicYear::query()->create([
                'name' => '2026-27',
                'starts_on' => '2026-04-01',
                'ends_on' => '2027-03-31',
                'is_current' => true,
            ]);

        if (! $year->is_current) {
            AcademicYear::query()->where('is_current', true)->update(['is_current' => false]);
            $year->update(['is_current' => true]);
        }

        $areaSequence = 0;
        foreach (self::STRUCTURE as $areaName => $classes) {
            $areaSequence++;
            $area = CaseInsensitiveName::find(
                Area::query()->where('academic_year_id', $year->id),
                $areaName
            );
            if ($area) {
                $area->update(['sequence' => $areaSequence, 'section_head_user_id' => null]);
            } else {
                $area = Area::query()->create([
                    'academic_year_id' => $year->id,
                    'name' => $areaName,
                    'sequence' => $areaSequence,
                    'section_head_user_id' => null,
                ]);
            }

            $classSequence = 0;
            foreach ($classes as $className => $sections) {
                $classSequence++;
                $schoolClass = CaseInsensitiveName::find(
                    SchoolClass::query()->where('area_id', $area->id),
                    $className
                );
                if ($schoolClass) {
                    $schoolClass->update(['sequence' => $classSequence]);
                } else {
                    $schoolClass = SchoolClass::query()->create([
                        'area_id' => $area->id,
                        'name' => $className,
                        'sequence' => $classSequence,
                    ]);
                }

                $sectionSequence = 0;
                foreach ($sections as $sectionName) {
                    $sectionSequence++;
                    $section = CaseInsensitiveName::find(
                        Section::query()->where('school_class_id', $schoolClass->id),
                        $sectionName
                    );
                    if ($section) {
                        $section->update(['sequence' => $sectionSequence]);
                    } else {
                        Section::query()->create([
                            'school_class_id' => $schoolClass->id,
                            'name' => $sectionName,
                            'sequence' => $sectionSequence,
                        ]);
                    }
                }
            }
        }
    }
}
