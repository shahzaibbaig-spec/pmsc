<?php

namespace Tests\Feature;

use App\Models\SchoolClass;
use App\Models\Teacher;
use App\Models\User;
use App\Modules\Fees\Services\FeeDefaulterService;
use App\Modules\Reports\Services\ReportService;
use App\Modules\Results\Services\ResultSheetService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class TeacherTabulationAccessTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('sqlite', config('database.default'));
        $this->assertSame(':memory:', config('database.connections.sqlite.database'));
        config(['app.key' => 'base64:'.base64_encode(str_repeat('t', 32))]);
        $this->withoutVite();
        foreach (['0001_01_01_000000_create_users_table.php',
            '2026_03_05_093953_create_permission_tables.php',
            '2026_03_05_220000_create_notifications_table.php',
            '2026_03_05_130000_create_student_management_tables.php',
            '2026_03_05_140000_create_teacher_module_tables.php'] as $migration) {
            (require database_path('migrations/'.$migration))->up();
        }
        Schema::table('school_classes', function (Blueprint $table) {
            $table->unsignedBigInteger('class_teacher_id')->nullable();
        });
        Schema::table('teacher_assignments', fn (Blueprint $table) => $table->softDeletes());
        Role::findOrCreate('Teacher', 'web');
    }

    public function test_class_teacher_can_view_all_subjects_and_download_only_own_class(): void
    {
        $user = User::factory()->create();
        $user->assignRole('Teacher');
        $teacher = Teacher::create(['teacher_id' => 'TAB-T', 'user_id' => $user->id]);
        $own = SchoolClass::create(['name' => 'Own Class', 'class_teacher_id' => $teacher->id]);
        $other = SchoolClass::create(['name' => 'Other Class']);
        $this->mock(FeeDefaulterService::class, function ($mock) {
            $mock->shouldReceive('processSession')->with('2026-2027');
            $mock->shouldReceive('blockedStudentsForClass')->andReturn(collect());
        });
        $this->mock(ReportService::class, fn ($mock) => $mock->shouldReceive('schoolMeta')->andReturn(['name' => 'School']));
        $report = [
            'class' => ['id' => $own->id, 'name' => 'Own Class'],
            'exam' => ['session' => '2026-2027', 'exam_type_label' => 'Midterm'],
            'summary' => ['subjects_count' => 2, 'students_count' => 0, 'class_average_percentage' => 0],
            'subjects' => [['id' => 1, 'name' => 'Math'], ['id' => 2, 'name' => 'English']],
            'rows' => [],
        ];
        $this->mock(ResultSheetService::class, fn ($mock) => $mock->shouldReceive('classSheet')
            ->with($own->id, '2026-2027', 'first_term')->twice()->andReturn($report));
        $filters = ['session' => '2026-2027', 'exam_type' => 'first_term'];
        $this->actingAs($user)->get(route('teacher.results.tabulation', $filters))->assertOk()
            ->assertSee('Math')->assertSee('English')->assertSee('My Class Tabulation')
            ->assertDontSee('Open Gazette')->assertDontSee('Other Class')
            ->assertSee('/teacher/results/tabulation/pdf', false)
            ->assertViewHas('classes', fn ($classes) => $classes->pluck('id')->all() === [$own->id]);
        $this->get(route('teacher.results.tabulation.pdf', $filters + ['class_ids' => [$own->id], 'download' => 1]))
            ->assertOk()->assertHeader('content-type', 'application/pdf');

        foreach (['teacher.results.tabulation', 'teacher.results.tabulation.pdf'] as $route) {
            foreach ([['class_id' => $other->id], ['class_ids' => [$own->id, $other->id]],
                ['class_id' => $other->id, 'class_ids' => [$own->id]]] as $selection) {
                $this->get(route($route, $filters + $selection))->assertForbidden();
            }
        }
        $this->get(route('principal.results.tabulation'))->assertForbidden();
        $this->get(route('reports.pdf.tabulation', $filters + ['class_id' => $own->id]))->assertForbidden();
        $own->update(['class_teacher_id' => null]);
        $this->get(route('teacher.results.tabulation', $filters + ['class_id' => $own->id]))->assertForbidden();
    }

    public function test_subject_teacher_has_no_tabulation_classes_and_missing_profile_is_denied(): void
    {
        $user = User::factory()->create();
        $user->assignRole('Teacher');
        $this->actingAs($user)->get(route('teacher.results.tabulation'))->assertForbidden();
        Teacher::create(['teacher_id' => 'TAB-NONE', 'user_id' => $user->id]);
        SchoolClass::create(['name' => 'Unassigned Class']);
        $this->mock(ResultSheetService::class, fn ($mock) => $mock->shouldNotReceive('classSheet'));
        $this->get(route('teacher.results.tabulation'))->assertOk()
            ->assertSee('No class teacher assignment found.')
            ->assertViewHas('classes', fn ($classes) => $classes->isEmpty())
            ->assertViewHas('reports', []);
        $this->get(route('teacher.results.tabulation.pdf'))->assertUnprocessable();
        $this->actingAs(User::factory()->create())->get(route('teacher.results.tabulation'))->assertForbidden();
    }

    public function test_session_assignment_works_without_legacy_field_and_stale_field_cannot_override_it(): void
    {
        $user = User::factory()->create();
        $user->assignRole('Teacher');
        $teacher = Teacher::create(['teacher_id' => 'TAB-SESSION', 'user_id' => $user->id]);
        $otherTeacher = Teacher::create(['teacher_id' => 'TAB-OTHER', 'user_id' => User::factory()->create()->id]);
        $class = SchoolClass::create(['name' => 'Session Class']);
        $assignment = \App\Models\TeacherAssignment::create(['teacher_id' => $teacher->id,
            'class_id' => $class->id, 'is_class_teacher' => true, 'session' => '2026-2027']);
        $this->mock(FeeDefaulterService::class, function ($mock) {
            $mock->shouldReceive('processSession');
            $mock->shouldReceive('blockedStudentsForClass')->andReturn(collect());
        });
        $this->mock(ResultSheetService::class, fn ($mock) => $mock->shouldReceive('classSheet')
            ->with($class->id, '2026-2027', null)->once()->andThrow(new \RuntimeException('No exam data yet.')));
        $url = route('teacher.results.tabulation');
        $this->actingAs($user)->get($url.'?session=2026-2027')->assertOk()->assertSee('Session Class')
            ->assertViewHas('classes', fn ($classes) => $classes->pluck('id')->all() === [$class->id]);
        $class->update(['class_teacher_id' => $teacher->id]);
        $this->get($url.'?session=2025-2026&class_id='.$class->id)->assertForbidden();
        $assignment->update(['teacher_id' => $otherTeacher->id]);
        $this->get($url.'?session=2026-2027&class_id='.$class->id)->assertForbidden();
        $assignment->delete();
        $this->get($url.'?session=2026-2027')->assertOk()
            ->assertViewHas('classes', fn ($classes) => $classes->isEmpty())
            ->assertSee('disabled', false);
        $this->get(route('teacher.results.tabulation.pdf', ['class_id' => $class->id, 'session' => '2026-2027']))->assertForbidden();
    }
}
