<?php

namespace Tests\Feature;

use App\Modules\Results\Services\ResultSheetService;
use App\Services\AssessmentMarkingModeService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\{DB, Schema};
use Tests\TestCase;

class TabulationExamTypeTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('sqlite', config('database.default'));
        $this->assertSame(':memory:', config('database.connections.sqlite.database'));
        Schema::create('school_classes', function (Blueprint $table) {
            $table->id(); $table->string('name'); $table->string('section')->nullable();
        });
        Schema::create('subjects', function (Blueprint $table) {
            $table->id(); $table->string('name');
        });
        Schema::create('students', function (Blueprint $table) {
            $table->softDeletes();
            $table->id(); $table->integer('class_id'); $table->string('student_id');
            $table->string('name'); $table->string('status');
        });
        Schema::create('student_class_histories', function (Blueprint $table) {
            $table->id(); $table->integer('student_id'); $table->integer('class_id'); $table->string('session');
        });
        Schema::create('exams', function (Blueprint $table) {
            $table->id(); $table->integer('class_id'); $table->integer('subject_id');
            $table->string('session'); $table->string('exam_type');
            $table->string('exam_label')->nullable(); $table->integer('sequence_number')->nullable();
            $table->integer('total_marks'); $table->string('marking_mode')->nullable();
        });
        Schema::create('marks', function (Blueprint $table) {
            $table->id(); $table->integer('exam_id'); $table->integer('student_id');
            $table->integer('obtained_marks'); $table->integer('total_marks'); $table->string('grade')->nullable();
        });
        DB::table('school_classes')->insert(['id' => 1, 'name' => '8']);
        DB::table('subjects')->insert(['id' => 1, 'name' => 'Math']);
        DB::table('students')->insert(['id' => 1, 'class_id' => 1, 'student_id' => 'S1', 'name' => 'Student', 'status' => 'active']);
        foreach (['class_test', 'bimonthly_test', 'first_term', 'final_term'] as $index => $type) {
            $id = DB::table('exams')->insertGetId(['class_id' => 1, 'subject_id' => 1, 'session' => '2026-2027', 'exam_type' => $type, 'total_marks' => 100]);
            DB::table('marks')->insert(['exam_id' => $id, 'student_id' => 1, 'obtained_marks' => 60 + $index, 'total_marks' => 100]);
        }
        $this->mock(AssessmentMarkingModeService::class, function ($mock) {
            $mock->shouldReceive('resolveMarkingModeForExamContext')->andReturn('marks');
        });
    }

    public function test_selected_type_controls_subject_marks_and_totals(): void
    {
        $service = app(ResultSheetService::class);
        foreach (['class_test', 'bimonthly_test', 'first_term', 'final_term'] as $index => $type) {
            $report = $service->classSheet(1, '2026-2027', $type);
            $this->assertSame($type, $report['exam']['exam_type']);
            $this->assertSame(60 + $index, $report['rows'][0]['obtained_marks']);
        }
        $this->assertSame('final_term', $service->classSheet(1, '2026-2027')['exam']['exam_type']);
    }

    public function test_missing_selected_type_does_not_fall_back_to_another_type(): void
    {
        DB::table('exams')->where('exam_type', 'first_term')->delete();
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('No exam data found for selected exam type');
        app(ResultSheetService::class)->classSheet(1, '2026-2027', 'first_term');
    }

    public function test_current_midterm_uses_current_class_despite_stale_or_partial_history(): void
    {
        $this->travelTo(\Carbon\Carbon::parse('2026-12-18'));
        DB::table('school_classes')->insert(['id' => 2, 'name' => '9', 'section' => 'A']);
        DB::table('students')->insert([
            ['id' => 2, 'class_id' => 1, 'student_id' => 'S2', 'name' => 'Hassan Sharif', 'status' => 'active'],
            ['id' => 3, 'class_id' => 1, 'student_id' => 'S3', 'name' => 'Bilal Sadique', 'status' => 'active'],
        ]);
        DB::table('student_class_histories')->insert([
            ['student_id' => 1, 'class_id' => 1, 'session' => '2026-2027'],
            ['student_id' => 2, 'class_id' => 2, 'session' => '2026-2027'],
        ]);
        DB::table('marks')->insert(['exam_id' => 3, 'student_id' => 3, 'obtained_marks' => 78, 'total_marks' => 100]);
        $report = app(ResultSheetService::class)->classSheet(1, '2026-2027', 'first_term');
        $this->assertCount(3, $report['rows']);
        $this->assertSame(78, collect($report['rows'])->firstWhere('student_id', 3)['obtained_marks']);
        $this->assertTrue(app(\App\Services\ResultRosterService::class)->students(2, '2026-2027')->isEmpty());
        $this->assertCount(3, app(\App\Modules\Results\Services\ClassTestSheetService::class)->students(1, '2026-2027'));
    }

    public function test_duplicate_subject_exams_do_not_hide_marks_or_double_count_subjects(): void
    {
        $newExam = DB::table('exams')->insertGetId(['class_id' => 1, 'subject_id' => 1, 'session' => '2026-2027',
            'exam_type' => 'first_term', 'total_marks' => 100]);
        $service = app(ResultSheetService::class);
        $report = $service->classSheet(1, '2026-2027', 'first_term');
        $this->assertCount(1, $report['subjects']);
        $this->assertSame(62, $report['rows'][0]['obtained_marks']);
        $this->assertSame(100, $report['rows'][0]['total_marks']);
        DB::table('marks')->insert(['exam_id' => $newExam, 'student_id' => 1, 'obtained_marks' => 0, 'total_marks' => 100]);
        $this->assertSame(0, $service->classSheet(1, '2026-2027', 'first_term')['rows'][0]['obtained_marks']);
    }

    public function test_historical_roster_preserves_past_class_and_falls_back_per_student(): void
    {
        $this->travelTo(\Carbon\Carbon::parse('2026-12-18'));
        DB::table('school_classes')->insert(['id' => 2, 'name' => '9']);
        DB::table('students')->insert(['id' => 2, 'class_id' => 1, 'student_id' => 'S2', 'name' => 'No history', 'status' => 'active']);
        DB::table('student_class_histories')->insert(['student_id' => 1, 'class_id' => 2, 'session' => '2025-2026']);
        $roster = app(\App\Services\ResultRosterService::class);
        $this->assertSame([1], $roster->students(2, '2025-2026')->pluck('id')->all());
        $this->assertSame([2], $roster->students(1, '2025-2026')->pluck('id')->all());
    }

    public function test_inactive_and_deleted_students_are_excluded_from_rows_rankings_and_class_percentage(): void
    {
        DB::table('school_classes')->insert(['id' => 2, 'name' => '9']);
        DB::table('students')->insert([
            ['id' => 2, 'class_id' => 1, 'student_id' => 'S2', 'name' => 'Inactive high score', 'status' => 'inactive', 'deleted_at' => null],
            ['id' => 3, 'class_id' => 2, 'student_id' => 'S3', 'name' => 'Inactive past student', 'status' => 'inactive', 'deleted_at' => null],
            ['id' => 4, 'class_id' => 1, 'student_id' => 'S4', 'name' => 'Active student', 'status' => 'active', 'deleted_at' => null],
            ['id' => 5, 'class_id' => 1, 'student_id' => 'S5', 'name' => 'Deleted student', 'status' => 'active', 'deleted_at' => '2026-12-01 00:00:00'],
        ]);
        foreach ([1, 2, 3, 4, 5] as $studentId) {
            DB::table('student_class_histories')->insert([
                'student_id' => $studentId, 'class_id' => 1, 'session' => '2026-2027',
            ]);
        }
        foreach ([2 => 100, 3 => 0, 4 => 82, 5 => 100] as $studentId => $score) {
            DB::table('marks')->insert([
                'exam_id' => 3, 'student_id' => $studentId, 'obtained_marks' => $score, 'total_marks' => 100,
            ]);
        }

        // Exercise both current-register and historical-roster selection.
        foreach (['2026-12-18', '2027-12-18'] as $date) {
            $this->travelTo(\Carbon\Carbon::parse($date));
            $report = app(ResultSheetService::class)->classSheet(1, '2026-2027', 'first_term');

            $this->assertSame([4, 1], array_column($report['rows'], 'student_id'));
            $this->assertSame([1, 2], array_column($report['rows'], 'position'));
            $this->assertSame([82.0, 62.0], array_column($report['rows'], 'percentage'));
            $this->assertSame(2, $report['summary']['students_count']);
            $this->assertSame(72.0, $report['summary']['class_average_percentage']);
            $this->assertSame(144, array_sum(array_column($report['rows'], 'obtained_marks')));
            $this->assertSame(200, array_sum(array_column($report['rows'], 'total_marks')));
        }
    }

    public function test_tabulation_generates_each_selected_class_for_the_selected_exam_type(): void
    {
        DB::table('school_classes')->insert(['id' => 2, 'name' => '9']);
        $this->mock(\App\Modules\Fees\Services\FeeDefaulterService::class, function ($mock) {
            $mock->shouldReceive('processSession')->twice()->with('2026-2027');
            $mock->shouldReceive('blockedStudentsForClass')->twice()->andReturn(collect());
        });
        $service = $this->mock(ResultSheetService::class);
        foreach ([1, 2] as $id) {
            $service->shouldReceive('classSheet')->once()->with($id, '2026-2027', 'first_term')
                ->andReturn(['class' => ['id' => $id]]);
        }
        $request = \Illuminate\Http\Request::create('/principal/results/tabulation', 'GET', [
            'class_ids' => [1, 2], 'session' => '2026-2027', 'exam_type' => 'first_term',
        ]);
        $data = app(\App\Modules\Results\Controllers\ResultSheetController::class)->tabulation($request)->getData();
        $this->assertSame([1, 2], $data['filters']['class_ids']);
        $this->assertCount(2, $data['reports']);
        $this->assertSame('', $data['errorMessage']);
    }
}
