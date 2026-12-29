<?php

namespace Tests\Feature;

use App\Models\AcademicYear;
use App\Models\Area;
use App\Models\SchoolClass;
use App\Models\Section;
use App\Models\StudyGroup;
use App\Models\Subject;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class AcademicStructureCaseTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private Area $area;

    private SchoolClass $schoolClass;

    protected function setUp(): void
    {
        parent::setUp();

        Role::findOrCreate('superadmin', 'web');
        Permission::findOrCreate('manage_academic_structure', 'web');
        Role::findByName('superadmin', 'web')->givePermissionTo('manage_academic_structure');

        $this->admin = User::factory()->create();
        $this->admin->syncRoles(['superadmin']);

        $year = AcademicYear::query()->create([
            'name' => '2026-27',
            'starts_on' => '2026-04-01',
            'ends_on' => '2027-03-31',
            'is_current' => true,
        ]);
        $this->area = Area::query()->create(['academic_year_id' => $year->id, 'name' => 'Matric Boys']);
        $this->schoolClass = SchoolClass::query()->create([
            'area_id' => $this->area->id,
            'name' => '10TH',
        ]);
        Section::query()->create([
            'school_class_id' => $this->schoolClass->id,
            'name' => 'WHITE',
        ]);
        StudyGroup::query()->create(['name' => '10TH WHITE BOYS']);
        Subject::query()->create(['name' => 'Biology', 'code' => 'bio']);
    }

    public function test_class_section_and_group_names_cannot_duplicate_by_case(): void
    {
        Sanctum::actingAs($this->admin);

        $this->postJson('/api/efsc/academic/classes', [
            'area_id' => $this->area->id,
            'name' => '10th',
        ])->assertStatus(422);

        $this->postJson('/api/efsc/academic/sections', [
            'school_class_id' => $this->schoolClass->id,
            'name' => 'white',
        ])->assertStatus(422);

        $this->postJson('/api/efsc/academic/study-groups', [
            'name' => '10th White Boys',
        ])->assertStatus(422);

        $this->postJson('/api/efsc/academic/subjects', [
            'name' => 'BIOLOGY',
        ])->assertStatus(422);

        $this->assertSame(1, SchoolClass::query()->count());
        $this->assertSame(1, Section::query()->count());
        $this->assertSame(1, StudyGroup::query()->count());
        $this->assertSame(1, Subject::query()->count());
    }
}
