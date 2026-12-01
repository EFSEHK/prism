<?php

namespace Database\Seeders;

use App\Models\AcademicYear;
use App\Models\Area;
use App\Models\SchoolClass;
use App\Models\Section;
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
        $year = AcademicYear::query()->firstOrCreate(
            ['name' => '2026-27'],
            [
                'starts_on' => '2026-04-01',
                'ends_on' => '2027-03-31',
                'is_current' => true,
            ]
        );

        if (! $year->is_current) {
            AcademicYear::query()->where('is_current', true)->update(['is_current' => false]);
            $year->update(['is_current' => true]);
        }

        $areaSequence = 0;
        foreach (self::STRUCTURE as $areaName => $classes) {
            $areaSequence++;
            $area = Area::query()->updateOrCreate(
                ['academic_year_id' => $year->id, 'name' => $areaName],
                ['sequence' => $areaSequence, 'section_head_user_id' => null]
            );

            $classSequence = 0;
            foreach ($classes as $className => $sections) {
                $classSequence++;
                $schoolClass = SchoolClass::query()->updateOrCreate(
                    ['area_id' => $area->id, 'name' => $className],
                    ['sequence' => $classSequence]
                );

                $sectionSequence = 0;
                foreach ($sections as $sectionName) {
                    $sectionSequence++;
                    Section::query()->updateOrCreate(
                        ['school_class_id' => $schoolClass->id, 'name' => $sectionName],
                        ['sequence' => $sectionSequence]
                    );
                }
            }
        }
    }
}
