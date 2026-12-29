<?php

namespace Tests\Feature;

use App\Models\AcademicYear;
use App\Models\Area;
use App\Models\DataImportLog;
use App\Models\SchoolClass;
use App\Models\Section;
use App\Models\Student;
use App\Models\StudyGroup;
use App\Models\User;
use App\Services\Aims\AimsCsvImportService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class AimsImportTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Permission::findOrCreate('import_aims_data', 'web');
        Role::findOrCreate('student', 'web');
        Role::findOrCreate('parent', 'web');
        Role::findOrCreate('superadmin', 'web');
        Role::findOrCreate('accountant', 'web');
        Role::findOrCreate('vice_principal', 'web');
    }

    public function test_students_csv_import_via_api(): void
    {
        $year = AcademicYear::query()->create([
            'name' => '2026-27',
            'starts_on' => '2026-04-01',
            'ends_on' => '2027-03-31',
            'is_current' => true,
        ]);
        $area = Area::query()->create(['academic_year_id' => $year->id, 'name' => 'Middle Boys']);
        $schoolClass = SchoolClass::query()->create(['area_id' => $area->id, 'name' => '6TH', 'grade_level' => '6TH']);
        $section = Section::query()->create(['school_class_id' => $schoolClass->id, 'name' => 'GREEN']);
        StudyGroup::query()->create(['name' => '6TH GREEN BOYS']);

        $user = User::factory()->create();
        $user->assignRole('accountant');
        $user->givePermissionTo('import_aims_data');

        $csv = "admission_no,cnic,full_name,father_name,class_label,roll_no,status\n";
        $csv .= "10001,3520212345671,Ali Khan,Imran Khan,6TH GREEN BOYS,12,ADMITTED\n";

        $file = UploadedFile::fake()->createWithContent('students_prism.csv', $csv);

        $response = $this->actingAs($user)->postJson('/api/efsc/import/aims/students', [
            'file' => $file,
        ]);

        $response->assertOk();
        $response->assertJsonPath('stats.succeeded', 1);

        $this->assertDatabaseHas('students', [
            'admission_no' => '10001',
            'first_name' => 'Ali',
            'last_name' => 'Khan',
            'father_name' => 'Imran Khan',
            'section_id' => $section->id,
        ]);

        $this->assertSame(1, DataImportLog::query()->count());
    }

    public function test_students_csv_import_accepts_aims_native_headers(): void
    {
        $year = AcademicYear::query()->create([
            'name' => '2026-27',
            'starts_on' => '2026-04-01',
            'ends_on' => '2027-03-31',
            'is_current' => true,
        ]);
        $area = Area::query()->create(['academic_year_id' => $year->id, 'name' => 'Middle Boys']);
        $schoolClass = SchoolClass::query()->create(['area_id' => $area->id, 'name' => '6TH', 'grade_level' => '6TH']);
        $section = Section::query()->create(['school_class_id' => $schoolClass->id, 'name' => 'GREEN']);
        StudyGroup::query()->create(['name' => '6TH GREEN BOYS']);

        $user = User::factory()->create();
        $user->assignRole('accountant');
        $user->givePermissionTo('import_aims_data');

        $csv = "uid,cnic,student name,father,class,roll no,status\n";
        $csv .= "10003,3520212345673,Omar Ali,Ahmed Ali,6TH GREEN BOYS,14,ADMITTED\n";

        $file = UploadedFile::fake()->createWithContent('students_aims.csv', $csv);

        $this->actingAs($user)->postJson('/api/efsc/import/aims/students', [
            'file' => $file,
        ])
            ->assertOk()
            ->assertJsonPath('stats.succeeded', 1)
            ->assertJsonPath('stats.skipped', 0);

        $this->assertDatabaseHas('students', [
            'admission_no' => '10003',
            'first_name' => 'Omar',
            'last_name' => 'Ali',
            'father_name' => 'Ahmed Ali',
            'section_id' => $section->id,
        ]);
    }

    public function test_students_csv_import_normalizes_aims_class_labels(): void
    {
        $user = User::factory()->create();
        $user->assignRole('accountant');
        $user->givePermissionTo('import_aims_data');

        $csv = "admission_no,cnic,full_name,father_name,class_label,roll_no,status\n";
        $csv .= "10004,3520212345674,Zara Ali,Tariq Ali,10TH (OLD) WHITE GIRLS BIOLOGY,7,ADMITTED\n";
        $csv .= "10005,3520212345675,Hassan Ali,,11TH BLUE BOYS INTER-COMPUTER SCIENCES,8,ADMITTED\n";

        $file = UploadedFile::fake()->createWithContent('students_labels.csv', $csv);

        $this->actingAs($user)->postJson('/api/efsc/import/aims/students', [
            'file' => $file,
        ])
            ->assertOk()
            ->assertJsonPath('stats.succeeded', 2)
            ->assertJsonPath('stats.failed', 0);

        $this->assertDatabaseHas('study_groups', ['name' => '10TH WHITE GIRLS']);
        $this->assertDatabaseHas('study_groups', ['name' => '11TH BLUE BOYS']);
        $this->assertDatabaseHas('areas', ['name' => 'Matric Girls']);
        $this->assertDatabaseHas('areas', ['name' => 'College Boys']);
        $this->assertDatabaseMissing('areas', ['name' => 'Girls']);
        $this->assertDatabaseMissing('areas', ['name' => 'Boys']);
        $this->assertDatabaseHas('students', [
            'admission_no' => '10004',
            'father_name' => 'Tariq Ali',
        ]);
        $this->assertDatabaseHas('students', [
            'admission_no' => '10005',
            'father_name' => null,
        ]);
    }

    public function test_students_csv_import_treats_class_labels_as_case_insensitive(): void
    {
        $year = AcademicYear::query()->create([
            'name' => '2026-27',
            'starts_on' => '2026-04-01',
            'ends_on' => '2027-03-31',
            'is_current' => true,
        ]);
        $area = Area::query()->create(['academic_year_id' => $year->id, 'name' => 'Matric Boys']);
        $schoolClass = SchoolClass::query()->create(['area_id' => $area->id, 'name' => '10th', 'grade_level' => '10th']);
        $section = Section::query()->create(['school_class_id' => $schoolClass->id, 'name' => 'white']);
        $group = StudyGroup::query()->create(['name' => '10th white boys']);

        $user = User::factory()->create();
        $user->assignRole('accountant');
        $user->givePermissionTo('import_aims_data');

        $csv = "admission_no,cnic,full_name,father_name,class_label,roll_no,status\n";
        $csv .= "10010,3520212345680,Ali Khan,Imran Khan,10th white boys,1,ADMITTED\n";
        $csv .= "10011,3520212345681,Omar Ali,Ahmed Ali,10TH WHITE BOYS,2,ADMITTED\n";
        $csv .= "10012,3520212345682,Hassan Ali,Tariq Ali,10th White Boys,3,ADMITTED\n";
        $csv .= "10013,3520212345683,Zara Khan,Bilal Khan,10TH White Boys,4,ADMITTED\n";

        $file = UploadedFile::fake()->createWithContent('students_case.csv', $csv);

        $this->actingAs($user)->postJson('/api/efsc/import/aims/students', [
            'file' => $file,
        ])
            ->assertOk()
            ->assertJsonPath('stats.succeeded', 4)
            ->assertJsonPath('stats.failed', 0);

        $this->assertSame(1, SchoolClass::query()->count());
        $this->assertSame(1, Section::query()->count());
        $this->assertSame(1, StudyGroup::query()->count());
        $this->assertSame(4, Student::query()->where('section_id', $section->id)->where('study_group_id', $group->id)->count());
    }

    public function test_import_requires_permission(): void
    {
        $user = User::factory()->create();
        $file = UploadedFile::fake()->createWithContent('students.csv', "admission_no\n");

        $this->actingAs($user)
            ->postJson('/api/efsc/import/aims/students', ['file' => $file])
            ->assertForbidden();
    }

    public function test_import_respects_apps_visible_roles(): void
    {
        \App\Models\ModuleSetting::query()->create([
            'module_id' => 'aims-import',
            'status' => 'live',
            'visible_roles' => ['superadmin', 'admin', 'accountant'],
        ]);

        $user = User::factory()->create();
        $user->assignRole('vice_principal');
        $user->givePermissionTo('import_aims_data');

        $file = UploadedFile::fake()->createWithContent('students.csv', "admission_no\n");

        $this->actingAs($user)
            ->postJson('/api/efsc/import/aims/students', ['file' => $file])
            ->assertForbidden();
    }

    public function test_attendance_status_mapping(): void
    {
        $service = app(AimsCsvImportService::class);
        $year = AcademicYear::query()->create([
            'name' => '2026-27',
            'starts_on' => '2026-04-01',
            'ends_on' => '2027-03-31',
            'is_current' => true,
        ]);
        $area = Area::query()->create(['academic_year_id' => $year->id, 'name' => 'Middle Boys']);
        $schoolClass = SchoolClass::query()->create(['area_id' => $area->id, 'name' => '6TH', 'grade_level' => '6TH']);
        $section = Section::query()->create(['school_class_id' => $schoolClass->id, 'name' => 'GREEN']);
        $group = StudyGroup::query()->create(['name' => '6TH GREEN BOYS']);
        Student::query()->create([
            'admission_no' => '20001',
            'first_name' => 'Sara',
            'last_name' => 'Test',
            'study_group_id' => $group->id,
            'section_id' => $section->id,
        ]);

        $path = storage_path('app/test_attendance.csv');
        $csv = "student_uid,student_r_uid,student_cnic,student_id,attendance_date,attendance_status,status\n";
        $csv .= "20001,,,,2026-07-01,2,1\n";
        file_put_contents($path, $csv);

        $user = User::factory()->create();
        $stats = $service->import('attendance', $path, $user->id);

        $this->assertSame(1, $stats['succeeded']);
        $this->assertDatabaseHas('attendance_records', ['status' => 'present']);

        @unlink($path);
    }

    public function test_superadmin_can_import_without_explicit_permission_in_token(): void
    {
        $year = AcademicYear::query()->create([
            'name' => '2026-27',
            'starts_on' => '2026-04-01',
            'ends_on' => '2027-03-31',
            'is_current' => true,
        ]);
        $area = Area::query()->create(['academic_year_id' => $year->id, 'name' => 'Middle Boys']);
        $schoolClass = SchoolClass::query()->create(['area_id' => $area->id, 'name' => '6TH', 'grade_level' => '6TH']);
        $section = Section::query()->create(['school_class_id' => $schoolClass->id, 'name' => 'GREEN']);
        StudyGroup::query()->create(['name' => '6TH GREEN BOYS']);

        $user = User::factory()->create();
        $user->assignRole('superadmin');

        $csv = "admission_no,cnic,full_name,father_name,class_label,roll_no,status\n";
        $csv .= "10002,3520212345672,Sara Khan,Bilal Khan,6TH GREEN BOYS,13,ADMITTED\n";

        $file = UploadedFile::fake()->createWithContent('students_efsc_ya.csv', $csv);

        $this->actingAs($user)
            ->postJson('/api/efsc/import/aims/students', ['file' => $file])
            ->assertOk()
            ->assertJsonPath('stats.succeeded', 1);
    }
}
