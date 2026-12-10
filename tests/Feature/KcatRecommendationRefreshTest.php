<?php

namespace Tests\Feature;

use App\Models\KcatAttempt;
use App\Models\KcatTest;
use App\Services\Kcat\KcatStreamPredictionService;
use App\Services\Kcat\KcatSupportingEvidenceService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class KcatRecommendationRefreshTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['database.default' => 'kcat_test', 'database.connections.kcat_test' => [
            'driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '', 'foreign_key_constraints' => true,
        ]]);
        DB::purge('kcat_test');
        foreach (['users', 'school_classes'] as $name) {
            Schema::create($name, fn (Blueprint $table) => $table->id());
        }
        Schema::create('students', function (Blueprint $table): void {
            $table->id(); $table->string('name')->nullable(); $table->unsignedBigInteger('class_id')->nullable();
            $table->timestamps(); $table->softDeletes();
        });
        foreach (['2026_04_29_000100_create_kcat_tables.php', '2026_05_05_000300_enhance_kcat_with_adaptive_streams_and_quality.php'] as $file) {
            (require database_path('migrations/'.$file))->up();
        }
        Schema::create('career_profiles', function (Blueprint $table): void {
            $table->id(); $table->unsignedBigInteger('student_id'); $table->string('session');
            $table->text('interests')->nullable(); $table->text('preferred_subjects')->nullable();
            $table->text('career_goals')->nullable(); $table->timestamps();
        });
        Schema::create('subjects', function (Blueprint $table): void { $table->id(); $table->string('name'); });
        Schema::create('exams', function (Blueprint $table): void {
            $table->id(); $table->unsignedBigInteger('subject_id'); $table->date('exam_date');
        });
        Schema::create('marks', function (Blueprint $table): void {
            $table->id(); $table->unsignedBigInteger('student_id'); $table->unsignedBigInteger('exam_id');
            $table->string('session'); $table->integer('obtained_marks')->nullable(); $table->integer('total_marks'); $table->timestamps();
        });
        DB::table('students')->insert(['id' => 1, 'name' => 'Fixture student']);
    }

    private function attempt(string $status = 'submitted'): KcatAttempt
    {
        $test = KcatTest::create(['title' => 'Fixture KCAT']);
        $attempt = KcatAttempt::create(['kcat_test_id' => $test->id, 'student_id' => 1, 'session' => '2026-2027',
            'status' => $status, 'submitted_at' => '2026-12-01 12:00:00', 'percentage' => 80,
            'recommended_stream' => 'Multiple Pathways', 'recommendation_summary' => 'Old summary',
            'counselor_override_stream' => 'Pre-Engineering', 'counselor_override_reason' => 'Reviewed interests']);
        foreach (array_keys(KcatStreamPredictionService::STREAM_WEIGHTS['Pre-Medical']) as $code) {
            $section = $test->sections()->create(['name' => $code, 'code' => $code]);
            $attempt->scores()->create(['kcat_section_id' => $section->id, 'section_code' => $code,
                'raw_score' => 80, 'total_marks' => 100, 'percentage' => 80]);
        }
        $attempt->streamRecommendations()->create(['stream_name' => 'Multiple Pathways', 'match_score' => 80, 'rank' => 1]);
        return $attempt;
    }

    public function test_refresh_preview_apply_and_rerun_preserve_scores_overrides_and_active_attempts(): void
    {
        $attempt = $this->attempt();
        $active = $this->attempt('in_progress');
        DB::table('users')->insert(['id' => 1]);
        $section = $attempt->test->sections()->first();
        $question = $section->questions()->create(['kcat_test_id' => $attempt->kcat_test_id, 'question_text' => 'Preserved answer fixture']);
        $attempt->answers()->create(['kcat_question_id' => $question->id, 'is_correct' => true, 'marks_awarded' => 1]);
        $attempt->reportNotes()->create(['counselor_id' => 1, 'private_notes' => 'Preserve original counseling notes']);
        $beforeScores = DB::table('kcat_scores')->get()->toJson();
        $beforeAnswers = DB::table('kcat_answers')->get()->toJson();
        $beforeNotes = DB::table('kcat_report_notes')->get()->toJson();
        $this->assertSame(0, Artisan::call('kcat:refresh-recommendations'));
        $this->assertSame('Multiple Pathways', $attempt->fresh()->recommended_stream);
        $this->assertSame(0, Artisan::call('kcat:refresh-recommendations', ['--apply' => true]));
        $output = Artisan::output();
        $this->assertStringContainsString('"attempts": 1', $output);
        preg_match('/Private review files: (.+)/', $output, $match);
        $directory = trim($match[1]);
        $snapshot = json_decode(file_get_contents($directory.'/rollback.json'), true);
        $this->assertSame('Multiple Pathways', $snapshot['attempts'][0]['recommended_stream']);
        $this->assertSame('Multiple Pathways', $snapshot['attempts'][0]['recommendations'][0]['stream_name']);
        $this->assertStringStartsWith('%PDF-', file_get_contents($directory.'/KCAT-Results-Logic.pdf'));
        $this->assertSame('Pre-Medical', $attempt->fresh()->recommended_stream);
        $this->assertSame('Pre-Engineering', $attempt->fresh()->counselor_override_stream);
        $this->assertSame('Reviewed interests', $attempt->fresh()->counselor_override_reason);
        $this->assertSame('Multiple Pathways', $active->fresh()->recommended_stream);
        $this->assertSame($beforeScores, DB::table('kcat_scores')->get()->toJson());
        $this->assertSame($beforeAnswers, DB::table('kcat_answers')->get()->toJson());
        $this->assertSame($beforeNotes, DB::table('kcat_report_notes')->get()->toJson());
        $this->assertSame(0, Artisan::call('kcat:refresh-recommendations', ['--apply' => true]));
        $this->assertSame(3, $attempt->fresh()->streamRecommendations()->count());
        $this->assertStringContainsString('"changed": 0', Artisan::output());
    }

    public function test_staff_print_report_displays_career_examples_uncertainty_and_missing_evidence(): void
    {
        $attempt = $this->attempt();
        $service = app(KcatStreamPredictionService::class);
        $service->saveRecommendations($attempt, $service->generateRecommendations($attempt)->all());
        $report = app(\App\Services\Kcat\KcatReportService::class)->generateStudentReport($attempt->fresh());
        $html = view('career-counselor.kcat.reports.print', ['report' => $report])->render();
        $this->assertStringContainsString('Doctor, dentist, nurse', $html);
        $this->assertStringContainsString('No clear separation', $html);
        $this->assertStringContainsString('Counselor Override', $html);
        $this->assertStringContainsString('No eligible science or mathematics marks', $html);
        $this->assertStringContainsString('score band:', $html);
        $this->assertSame('Pre-Engineering', $report['final_stream']);
    }

    public function test_evidence_is_scoped_to_student_session_and_submission_and_missing_marks_are_not_zero(): void
    {
        $attempt = $this->attempt();
        DB::table('subjects')->insert(['id' => 1, 'name' => 'Biology']);
        foreach ([1 => '2026-10-01', 2 => '2026-11-01', 3 => '2026-12-05'] as $id => $date) {
            DB::table('exams')->insert(['id' => $id, 'subject_id' => 1, 'exam_date' => $date]);
        }
        $base = ['student_id' => 1, 'session' => '2026-2027', 'total_marks' => 100,
            'created_at' => '2026-11-01', 'updated_at' => '2026-11-01'];
        DB::table('marks')->insert(array_merge($base, ['exam_id' => 1, 'obtained_marks' => 60]));
        DB::table('marks')->insert(array_merge($base, ['exam_id' => 2, 'obtained_marks' => 85]));
        DB::table('marks')->insert(array_merge($base, ['exam_id' => 2, 'obtained_marks' => null]));
        DB::table('marks')->insert(array_merge($base, ['exam_id' => 2, 'obtained_marks' => 95, 'session' => '2025-2026']));
        DB::table('marks')->insert(array_merge($base, ['exam_id' => 2, 'obtained_marks' => 99, 'student_id' => 2]));
        DB::table('marks')->insert(array_merge($base, ['exam_id' => 3, 'obtained_marks' => 100]));
        DB::table('marks')->insert(array_merge($base, ['exam_id' => 2, 'obtained_marks' => 90, 'updated_at' => '2026-12-06']));
        DB::table('career_profiles')->insert(['student_id' => 1, 'session' => '2026-2027',
            'interests' => 'Healthcare', 'created_at' => '2026-11-01', 'updated_at' => '2026-11-01']);
        DB::table('career_profiles')->insert(['student_id' => 1, 'session' => '2026-2027',
            'interests' => 'Newer unverified profile', 'created_at' => '2026-12-06', 'updated_at' => '2026-12-06']);
        $evidence = app(KcatSupportingEvidenceService::class)->forAttempt($attempt);
        $this->assertCount(1, $evidence['subjects']);
        $this->assertSame(85.0, $evidence['subjects'][0]['percentage']);
        $this->assertSame('Healthcare', $evidence['interests']);
        $html = view('career-counselor.kcat.reports.evidence', ['report' => ['evidence' => $evidence]])->render();
        $this->assertStringContainsString('Biology: 85%', $html);
        $this->assertStringContainsString('Healthcare', $html);
    }
}
