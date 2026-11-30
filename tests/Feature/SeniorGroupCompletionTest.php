<?php
namespace Tests\Feature;

use App\Models\{Exam, Mark, SchoolClass, Student, Subject, Teacher, TeacherAssignment, User};
use App\Services\{ResultCompletionService, TeacherStudentVisibilityService};
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\{DB, Schema};

class SeniorGroupCompletionTest extends ResultCompletionTest
{
    private function groupTables(): void
    {
        Schema::create('student_subject_assignments', function (Blueprint $table) {
            $table->id(); $table->integer('student_id'); $table->integer('class_id');
            $table->integer('subject_id'); $table->integer('subject_group_id')->nullable(); $table->string('session');
        });
        Schema::create('student_subjects', function (Blueprint $table) {
            $table->id(); $table->integer('student_id'); $table->integer('subject_id'); $table->string('session');
        });
    }

    public function test_grade_11_and_12_completion_counts_each_group_separately_and_preserves_common_subjects(): void
    {
        $this->groupTables();
        $teacher = Teacher::create(['teacher_id' => 'GROUP-T', 'user_id' => User::factory()->create()->id]);
        $bio = Subject::create(['name' => 'Biology', 'code' => 'BIO']);
        $computer = Subject::create(['name' => 'Computer Science', 'code' => 'CSC']);
        $english = Subject::create(['name' => 'English', 'code' => 'ENG']);
        foreach (['Grade 11', 'Grade 12'] as $level) {
            $class = SchoolClass::create(['name' => $level, 'status' => 'active']);
            $students = collect([1, 2, 3])->map(fn ($n) => Student::create(['student_id' => $level.'-'.$n,
                'name' => 'Group pupil '.$n, 'class_id' => $class->id, 'status' => 'active']));
            foreach ($students as $i => $student) {
                foreach ([[$i < 2 ? $bio : $computer, $i < 2 ? 1 : 2], [$english, null]] as [$subject, $group]) {
                    DB::table('student_subject_assignments')->insert(['student_id' => $student->id, 'class_id' => $class->id,
                        'subject_id' => $subject->id, 'subject_group_id' => $group, 'session' => '2026-2027']);
                }
                // Obsolete enrolments in both electives must not leak into current groups.
                foreach ([$bio, $computer] as $subject) DB::table('student_subjects')->insert([
                    'student_id' => $student->id, 'subject_id' => $subject->id, 'session' => '2026-2027']);
            }
            foreach ([$bio, $computer, $english] as $subject) {
                TeacherAssignment::create(['teacher_id' => $teacher->id, 'class_id' => $class->id, 'subject_id' => $subject->id, 'session' => '2026-2027']);
                $exam = Exam::create(['teacher_id' => $teacher->id, 'class_id' => $class->id, 'subject_id' => $subject->id,
                    'session' => '2026-2027', 'exam_type' => 'first_term', 'marking_mode' => 'numeric', 'total_marks' => 100]);
                foreach ($students as $i => $student) {
                    if ($subject->is($bio) && $i === 1) continue;
                    Mark::create(['teacher_id' => $teacher->id, 'exam_id' => $exam->id, 'student_id' => $student->id,
                        'session' => '2026-2027', 'total_marks' => 100, 'obtained_marks' => 70]);
                }
            }
            $report = app(ResultCompletionService::class)->report(['session' => '2026-2027', 'exam_type' => 'first_term', 'class_id' => $class->id]);
            $this->assertSame(6, $report['overall']['expected']);
            $this->assertSame(5, $report['overall']['entered']);
            $this->assertSame(1, $report['overall']['missing']);
            $this->assertSame(83.33, $report['overall']['percentage']);
            $rows = $report['rows']->keyBy('subject');
            $this->assertSame(2, $rows['Biology']['expected']);
            $this->assertSame(1, $rows['Biology']['entered']);
            $this->assertSame('Incomplete', $rows['Biology']['status']);
            $this->assertSame(1, $rows['Computer Science']['expected']);
            $this->assertSame(1, $rows['Computer Science']['entered']);
            $this->assertSame('Complete', $rows['Computer Science']['status']);
            $this->assertSame(3, $rows['English']['expected']);
            $this->assertSame('Complete', $rows['English']['status']);
            $visibility = app(TeacherStudentVisibilityService::class);
            $this->assertEqualsCanonicalizing([$students[0]->id, $students[1]->id], $visibility->getVisibleStudentsForSubjectTeacher($teacher->id, $class->id, $bio->id, '2026-2027')->pluck('id')->all());
            $this->assertSame([$students[2]->id], $visibility->getVisibleStudentsForSubjectTeacher($teacher->id, $class->id, $computer->id, '2026-2027')->pluck('id')->all());
        }
    }

    public function test_no_computer_group_does_not_fall_back_to_stale_computer_enrolment(): void
    {
        $this->groupTables();
        $teacher = Teacher::create(['teacher_id' => 'EMPTY-GROUP-T', 'user_id' => User::factory()->create()->id]);
        $class = SchoolClass::create(['name' => 'XII', 'status' => 'active']);
        $bio = Subject::create(['name' => 'Biology']);
        $computer = Subject::create(['name' => 'Computer Science']);
        $student = Student::create(['student_id' => 'ONLY-BIO', 'name' => 'Biology pupil', 'class_id' => $class->id, 'status' => 'active']);
        DB::table('student_subject_assignments')->insert(['student_id' => $student->id, 'class_id' => $class->id,
            'subject_id' => $bio->id, 'subject_group_id' => 1, 'session' => '2026-2027']);
        DB::table('student_subjects')->insert(['student_id' => $student->id, 'subject_id' => $computer->id, 'session' => '2026-2027']);
        TeacherAssignment::create(['teacher_id' => $teacher->id, 'class_id' => $class->id, 'subject_id' => $computer->id, 'session' => '2026-2027']);
        $report = app(ResultCompletionService::class)->report(['session' => '2026-2027', 'exam_type' => 'first_term']);
        $this->assertSame(0, $report['overall']['expected']);
        $this->assertNull($report['overall']['percentage']);
        $this->assertSame('No eligible students', $report['rows']->sole()['status']);
        $this->assertTrue(app(TeacherStudentVisibilityService::class)->getVisibleStudentsForSubjectTeacher($teacher->id, $class->id, $computer->id, '2026-2027')->isEmpty());
    }

    public function test_matrix_precedence_is_per_student_and_preserves_legacy_only_students(): void
    {
        $service = app(TeacherStudentVisibilityService::class);
        $matrix = collect([(object) ['student_id' => 1, 'subject_id' => 10]]);
        $legacy = collect([(object) ['student_id' => 1, 'subject_id' => 20], (object) ['student_id' => 2, 'subject_id' => 20]]);
        $this->assertSame([2], $service->resolveSubjectStudentIds($matrix, $legacy, 20)->all());
        $this->assertSame([1], $service->resolveSubjectStudentIds($matrix, $legacy, 10)->all());
    }
}
