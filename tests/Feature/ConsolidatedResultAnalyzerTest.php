<?php

namespace Tests\Feature;

use App\Models\Exam;
use App\Models\Mark;
use App\Models\SchoolClass;
use App\Models\Student;
use App\Models\Subject;
use App\Models\Teacher;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class ConsolidatedResultAnalyzerTest extends TestCase
{
    public function test_consolidated_report_aggregates_marks_and_preserves_teacher_access(): void
    {
        $principal = User::factory()->create();
        $principal->assignRole(Role::findOrCreate('Principal', 'web'));
        $user = User::factory()->create(['name' => 'Math teacher']);
        $user->assignRole(Role::findOrCreate('Teacher', 'web'));
        $teacher = Teacher::create(['teacher_id' => 'ANALYZER-T', 'user_id' => $user->id]);
        $first = SchoolClass::create(['name' => 'Class A', 'class_teacher_id' => $teacher->id]);
        $second = SchoolClass::create(['name' => 'Class B']);
        $subject = Subject::create(['name' => 'Mathematics', 'code' => 'AN-M']);
        foreach ([[$first, 0, 100], [$second, 100, 200], [$second, 100, 100]] as $i => [$class, $score, $total]) {
            $student = Student::create(['student_id' => 'AN-'.$i, 'name' => 'Student '.$i, 'class_id' => $class->id, 'status' => 'active']);
            foreach (['first_term' => 0, 'final_term' => $score] as $type => $marks) {
                $exam = Exam::create(['class_id' => $class->id, 'subject_id' => $subject->id, 'teacher_id' => $teacher->id, 'session' => '2026-2027', 'exam_type' => $type, 'total_marks' => $total]);
                Mark::create(['exam_id' => $exam->id, 'student_id' => $student->id, 'obtained_marks' => $marks, 'total_marks' => $total, 'session' => '2026-2027']);
            }
        }
        $url = route('results.analyzer', ['class_id' => 'all', 'session' => '2026-2027', 'exam_type' => 'final_term']);
        $response = $this->actingAs($principal)->get($url)->assertOk()->assertSee('Consolidated Class Result Report')->assertSee('Print / Save PDF');
        $report = $response->viewData('consolidated');
        $this->assertSame(2, $report['classes']);
        $this->assertSame(3, $report['students']);
        $this->assertSame(50.0, $report['subjects'][0]['average']);
        $this->assertSame(66.67, $report['subjects'][0]['pass_percentage']);
        $this->assertSame(50.0, $report['subjects'][0]['change']);
        $this->assertNull($report['subjects'][0]['progress']['class_test']);
        $this->assertCount(1, $report['teachers']);
        $this->assertSame(50.0, $report['teachers'][0]['average']);

        $scoped = $this->actingAs($user)->get($url)->assertOk()->viewData('consolidated');
        $this->assertSame(1, $scoped['classes']);
        $this->assertSame(1, $scoped['students']);
        $this->assertSame(0.0, $scoped['subjects'][0]['average']);
        $this->get(route('results.analyzer', ['class_id' => $second->id]))->assertForbidden();
    }

    public function test_empty_report_renders_without_fabricating_scores(): void
    {
        $principal = User::factory()->create();
        $principal->assignRole(Role::findOrCreate('Principal', 'web'));
        $this->actingAs($principal)->get(route('results.analyzer', ['class_id' => 'all']))
            ->assertOk()->assertSee('No results found for the selected session.');
    }

    public function test_grade_only_missing_and_other_session_marks_are_excluded(): void
    {
        $class = SchoolClass::create(['name' => 'Class A']);
        $subject = Subject::create(['name' => 'English', 'code' => 'AN-E']);
        $student = Student::create(['student_id' => 'AN-EMPTY', 'name' => 'Student', 'class_id' => $class->id]);
        foreach ([['2026-2027', 'grade', 80], ['2026-2027', 'marks', null], ['2025-2026', 'marks', 100]] as [$session, $mode, $score]) {
            $exam = Exam::create(['class_id' => $class->id, 'subject_id' => $subject->id, 'session' => $session, 'exam_type' => 'final_term', 'marking_mode' => $mode, 'total_marks' => 100]);
            Mark::create(['exam_id' => $exam->id, 'student_id' => $student->id, 'obtained_marks' => $score, 'session' => $session]);
        }
        $report = app(\App\Modules\Results\Services\ConsolidatedResultAnalyzerService::class)->analyze(collect([$class]), '2026-2027', 'final_term');
        $this->assertSame(0, $report['entries']);
        $this->assertSame(2, $report['excluded']);
        $this->assertNull($report['subjects'][0]['average']);
        $this->assertNull($report['teachers'][0]['pass_percentage']);
    }

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.key' => 'base64:'.base64_encode(str_repeat('t', 32))]);
        $this->withoutVite();
        // Keep this fixture isolated from legacy migrations that require MySQL.
        $this->assertSame('sqlite', config('database.default'));
        $this->assertSame(':memory:', config('database.connections.sqlite.database'));
        foreach (['0001_01_01_000000_create_users_table.php',
            '2026_03_05_093953_create_permission_tables.php',
            '2026_03_05_220000_create_notifications_table.php',
            '2026_03_05_130000_create_student_management_tables.php',
            '2026_03_05_140000_create_teacher_module_tables.php',
            '2026_05_14_000100_create_section_head_assignments_table.php'] as $migration) {
            (require database_path('migrations/'.$migration))->up();
        }
        Schema::table('school_classes', function (Blueprint $table) {
            $table->unsignedBigInteger('class_teacher_id')->nullable();
        });
        Schema::create('student_class_histories', function (Blueprint $table) {
            $table->id();
            $table->integer('student_id');
            $table->integer('class_id');
            $table->string('session');
        });
        Schema::create('exams', function (Blueprint $table) {
            $table->id();
            foreach (['class_id', 'subject_id', 'teacher_id', 'total_marks'] as $column) {
                $table->integer($column)->nullable();
            }
            foreach (['exam_type', 'session', 'exam_label', 'marking_mode', 'topic', 'exam_date'] as $column) {
                $table->string($column)->nullable();
            }
            $table->timestamps();
        });
        Schema::create('marks', function (Blueprint $table) {
            $table->id();
            foreach (['exam_id', 'student_id', 'teacher_id', 'total_marks', 'obtained_marks'] as $column) {
                $table->integer($column)->nullable();
            }
            $table->string('grade')->nullable();
            $table->string('session');
            $table->timestamps();
        });
        Schema::table('exams', function (Blueprint $table) {
            $table->string('exam_group')->nullable();
            $table->integer('sequence_number')->nullable();
            $table->timestamp('locked_at')->nullable();
        });
        Schema::table('teacher_assignments', function (Blueprint $table) {
            $table->softDeletes();
        });
        Schema::table('student_results', function (Blueprint $table) {
            $table->integer('class_id')->nullable();
            $table->integer('exam_id')->nullable();
            $table->string('session')->nullable();
        });
        $this->mock(\App\Services\TeacherPerformanceSyncService::class, function ($mock) {
            $mock->shouldReceive('syncAfterMarksChange')->andReturnNull();
        });
    }
}
