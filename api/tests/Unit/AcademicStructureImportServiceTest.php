<?php

namespace Tests\Unit;

use App\Models\AcademicYear;
use App\Models\Area;
use App\Models\SchoolClass;
use App\Models\Section;
use App\Services\Roster\AcademicStructureImportService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AcademicStructureImportServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_resolve_class_maps_grade_to_seeded_area_band(): void
    {
        $year = AcademicYear::query()->create([
            'name' => '2026-27',
            'starts_on' => '2026-04-01',
            'ends_on' => '2027-03-31',
            'is_current' => true,
        ]);

        $matricBoys = Area::query()->create(['academic_year_id' => $year->id, 'name' => 'Matric Boys']);
        $schoolClass = SchoolClass::query()->create([
            'area_id' => $matricBoys->id,
            'name' => '10TH',
            'grade_level' => '10TH',
        ]);
        $section = Section::query()->create([
            'school_class_id' => $schoolClass->id,
            'name' => 'WHITE',
        ]);

        $resolved = app(AcademicStructureImportService::class)
            ->resolveClass('10TH WHITE BOYS', $year);

        $this->assertSame($matricBoys->id, $resolved['area']->id);
        $this->assertSame($schoolClass->id, $resolved['school_class']->id);
        $this->assertSame($section->id, $resolved['section']->id);
        $this->assertSame('Matric Boys', $resolved['area']->name);
        $this->assertSame(1, Area::query()->count());
    }

    public function test_resolve_class_does_not_create_plain_boys_area(): void
    {
        $year = AcademicYear::query()->create([
            'name' => '2026-27',
            'starts_on' => '2026-04-01',
            'ends_on' => '2027-03-31',
            'is_current' => true,
        ]);

        $resolved = app(AcademicStructureImportService::class)
            ->resolveClass('6TH GREEN BOYS', $year);

        $this->assertSame('Middle Boys', $resolved['area']->name);
        $this->assertSame('6TH', $resolved['school_class']->name);
        $this->assertSame('GREEN', $resolved['section']->name);
        $this->assertDatabaseMissing('areas', ['name' => 'Boys']);
        $this->assertDatabaseHas('areas', ['name' => 'Middle Boys']);
    }
}
