<?php

namespace Tests\Feature;

use App\Models\{SchoolClass, Student, Teacher, TeacherAssignment, User};
use App\Modules\Fees\Services\FeeDefaulterService;
use App\Modules\Reports\Services\ReportService;
use App\Modules\Results\Services\ResultService;
use App\Services\AssessmentMarkingModeService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\{DB, Schema};
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class TeacherResultCardAccessTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('sqlite', config('database.default'));
        $this->assertSame(':memory:', config('database.connections.sqlite.database'));
        config(['app.key' => 'base64:'.base64_encode(str_repeat('t', 32))]);
        $this->withoutVite();
        $this->travelTo(\Carbon\Carbon::parse('2026-12-19'));
        foreach (['0001_01_01_000000_create_users_table.php',
            '2026_03_05_093953_create_permission_tables.php',
            '2026_03_05_220000_create_notifications_table.php',
            '2026_03_05_130000_create_student_management_tables.php',
            '2026_03_05_140000_create_teacher_module_tables.php'] as $migration) {
            (require database_path('migrations/'.$migration))->up();
        }
        Schema::table('school_classes', fn (Blueprint $table) => $table->unsignedBigInteger('class_teacher_id')->nullable());
        Schema::table('teacher_assignments', fn (Blueprint $table) => $table->softDeletes());
        Schema::create('student_class_histories', function (Blueprint $table) {
            $table->id(); $table->integer('student_id'); $table->integer('class_id'); $table->string('session');
        });
        Schema::create('exams', function (Blueprint $table) {
            $table->id(); $table->integer('class_id'); $table->integer('subject_id');
            $table->string('session'); $table->string('exam_type'); $table->string('exam_label')->nullable();
            $table->string('topic')->nullable(); $table->integer('sequence_number')->nullable();
            $table->string('marking_mode')->nullable(); $table->integer('total_marks');
        });
        Schema::create('marks', function (Blueprint $table) {
            $table->id(); $table->integer('exam_id'); $table->integer('student_id'); $table->string('session');
            $table->integer('obtained_marks')->nullable(); $table->integer('total_marks'); $table->string('grade')->nullable();
        });
        Role::findOrCreate('Teacher', 'web');
        Role::findOrCreate('Principal', 'web');
        $this->mock(AssessmentMarkingModeService::class, fn ($mock) => $mock
            ->shouldReceive('resolveMarkingModeForExamContext')->andReturn('numeric'));
    }

    private function fixture(): array
    {
        $user = User::factory()->create();
        $user->assignRole('Teacher');
        $teacher = Teacher::create(['teacher_id' => 'CARDS-T', 'user_id' => $user->id]);
        $own = SchoolClass::create(['name' => '9', 'section' => 'A']);
        $other = SchoolClass::create(['name' => '8']);
        $assignment = TeacherAssignment::create(['teacher_id' => $teacher->id, 'class_id' => $own->id,
            'is_class_teacher' => true, 'session' => '2026-2027']);
        $active = Student::create(['name' => 'Own active student', 'student_id' => 'CARD-A', 'class_id' => $own->id]);
        $inactive = Student::create(['name' => 'Inactive student', 'student_id' => 'CARD-I', 'class_id' => $own->id, 'status' => 'inactive']);
        $outsider = Student::create(['name' => 'Other class student', 'student_id' => 'CARD-O', 'class_id' => $other->id]);
        foreach ([$active->id => $other->id, $inactive->id => $own->id, $outsider->id => $own->id] as $studentId => $classId) {
            DB::table('student_class_histories')->insert(['student_id' => $studentId, 'class_id' => $classId, 'session' => '2026-2027']);
        }
        foreach ([1 => 'Math', 2 => 'English', 3 => 'Other class subject'] as $id => $name) {
            DB::table('subjects')->insert(['id' => $id, 'name' => $name]);
            DB::table('exams')->insert(['id' => $id, 'subject_id' => $id, 'class_id' => $id === 3 ? $other->id : $own->id,
                'session' => '2026-2027', 'exam_type' => 'first_term', 'total_marks' => 100]);
            foreach ([$active, $inactive, $outsider] as $student) {
                DB::table('marks')->insert(['exam_id' => $id, 'student_id' => $student->id,
                    'session' => '2026-2027', 'obtained_marks' => 70, 'total_marks' => 100]);
            }
        }
        $this->actingAs($user);

        return compact('user', 'teacher', 'own', 'other', 'assignment', 'active', 'inactive', 'outsider');
    }

    public function test_class_teacher_generates_complete_cards_for_only_active_students_in_own_class(): void
    {
        $data = $this->fixture();
        $filters = ['class_id' => $data['own']->id, 'session' => '2026-2027', 'exam_type' => 'first_term'];
        $this->get(route('teacher.results.cards', $filters))->assertOk()
            ->assertSee('My Class Result Cards')->assertSee('Generate All Class Result Cards')
            ->assertViewHas('classes', fn ($classes) => $classes->pluck('id')->all() === [$data['own']->id]);

        $report = app(ResultService::class)->generateClassResultCards($data['own']->id, '2026-2027', 'first_term');
        $this->assertSame(1, $report['summary']['students_total']);
        $this->assertSame(1, $report['summary']['cards_generated']);
        $this->assertSame($data['active']->id, $report['cards'][0]['student']['id']);
        $this->assertSame(['English', 'Math'], array_column($report['cards'][0]['subjects'], 'subject'));
        $this->assertSame(140, $report['cards'][0]['summary']['obtained_marks']);
        $this->assertSame(200, $report['cards'][0]['summary']['total_marks']);
        $this->assertSame('9 A', $report['cards'][0]['student']['class']);

        $this->mock(FeeDefaulterService::class, function ($mock) use ($data) {
            $mock->shouldReceive('processSession')->once()->with('2026-2027');
            $mock->shouldReceive('blockedStudentsForClass')->once()
                ->with($data['own']->id, '2026-2027', \App\Models\FeeBlockOverride::TYPE_RESULT_CARD)->andReturn(collect());
        });
        $this->mock(ReportService::class, fn ($mock) => $mock->shouldReceive('schoolMeta')->andReturn([]));
        $this->get(route('teacher.results.cards.pdf', $filters))->assertOk()->assertHeader('content-type', 'application/pdf');
    }

    public function test_other_classes_sessions_and_revoked_assignments_are_denied_before_generating(): void
    {
        $data = $this->fixture();
        $this->mock(ResultService::class, fn ($mock) => $mock->shouldNotReceive('generateClassResultCards'));
        $this->mock(FeeDefaulterService::class, fn ($mock) => $mock->shouldNotReceive('processSession'));
        foreach (['teacher.results.cards', 'teacher.results.cards.pdf'] as $route) {
            $this->get(route($route, ['class_id' => $data['other']->id, 'session' => '2026-2027']))->assertForbidden();
            $this->get(route($route, ['class_id' => $data['own']->id, 'session' => '2025-2026']))->assertForbidden();
        }
        $data['own']->update(['class_teacher_id' => $data['teacher']->id]);
        $data['assignment']->delete();
        $this->get(route('teacher.results.cards', ['session' => '2026-2027']))->assertOk()
            ->assertSee('No class teacher assignment found')->assertViewHas('classes', fn ($classes) => $classes->isEmpty());
        $this->get(route('teacher.results.cards.pdf', ['class_id' => $data['own']->id, 'session' => '2026-2027']))->assertForbidden();
        $this->get(route('principal.results.generator'))->assertForbidden();
        $this->post(route('principal.results.publish'))->assertForbidden();
        $this->post(route('principal.results.marking-mode.update'))->assertForbidden();
    }

    public function test_subject_teachers_missing_profiles_and_other_roles_cannot_generate_cards(): void
    {
        $data = $this->fixture();
        $data['assignment']->update(['is_class_teacher' => false]);
        $this->get(route('teacher.results.cards'))->assertOk()->assertSee('No class teacher assignment found');
        $this->get(route('teacher.results.cards.pdf', ['class_id' => $data['own']->id]))->assertForbidden();
        $user = User::factory()->create();
        $user->assignRole('Teacher');
        $this->actingAs($user)->get(route('teacher.results.cards'))->assertForbidden();
        $this->actingAs(User::factory()->create())->get(route('teacher.results.cards'))->assertForbidden();
    }

    public function test_exam_scopes_are_limited_to_own_class_and_fee_blocks_are_preserved(): void
    {
        $data = $this->fixture();
        DB::table('exams')->whereIn('id', [1, 2])->update(['exam_type' => 'class_test', 'exam_label' => 'Own Test']);
        DB::table('exams')->where('id', 3)->update(['exam_type' => 'class_test', 'exam_label' => 'Other Test']);
        $filters = ['class_id' => $data['own']->id, 'session' => '2026-2027', 'exam_type' => 'class_test', 'exam_label' => 'Own Test'];
        $this->get(route('teacher.results.cards', $filters))->assertOk()->assertSee('Own Test')->assertDontSee('Other Test');
        $this->mock(FeeDefaulterService::class, function ($mock) {
            $mock->shouldReceive('processSession')->once();
            $mock->shouldReceive('blockedStudentsForClass')->once()->andReturn(collect([['id' => 1]]));
        });
        $this->mock(ResultService::class, fn ($mock) => $mock->shouldNotReceive('generateClassResultCards'));
        $this->get(route('teacher.results.cards.pdf', $filters))->assertUnprocessable()->assertSee('blocked for 1 defaulter');
        $this->getJson(route('teacher.results.cards.pdf', ['class_id' => $data['own']->id, 'exam_type' => 'invalid']))
            ->assertUnprocessable()->assertJsonValidationErrors('exam_type');
        $this->getJson(route('teacher.results.cards.pdf'))->assertUnprocessable()->assertJsonValidationErrors('class_id');
    }
}
