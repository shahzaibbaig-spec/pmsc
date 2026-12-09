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
