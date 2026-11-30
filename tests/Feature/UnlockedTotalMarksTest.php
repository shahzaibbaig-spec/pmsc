<?php
namespace Tests\Feature;
use App\Models\{Exam, Mark, SchoolClass, Student, Subject, Teacher, TeacherAssignment, User};
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\{Schema, Notification};
use Spatie\Permission\Models\{Role, Permission};

class UnlockedTotalMarksTest extends PrepGradeSavingTest
{
    private function numericContext(): array
    {
        Notification::fake();
        Role::findOrCreate('Principal', 'web');
        $user = User::factory()->create();
        Role::findOrCreate('Teacher', 'web')->givePermissionTo(Permission::findOrCreate('enter_marks', 'web'));
        $user->assignRole('Teacher');
        $user->givePermissionTo(Permission::findOrCreate('edit_own_mark_entries', 'web'));
        $teacher = Teacher::create(['teacher_id' => 'TOTAL-T', 'user_id' => $user->id]);
        $class = SchoolClass::create(['name' => '7', 'status' => 'active']);
        $subject = Subject::create(['name' => 'Math', 'code' => 'TOTAL-M']);
        $student = Student::create(['student_id' => 'TOTAL-S', 'name' => 'Pupil', 'class_id' => $class->id, 'status' => 'active']);
        TeacherAssignment::create(['teacher_id' => $teacher->id, 'class_id' => $class->id, 'subject_id' => $subject->id, 'session' => '2026-2027']);
        $exam = Exam::create(['class_id' => $class->id, 'subject_id' => $subject->id, 'teacher_id' => $teacher->id,
            'session' => '2026-2027', 'exam_type' => 'first_term', 'marking_mode' => 'numeric', 'total_marks' => 100]);
        $mark = Mark::create(['exam_id' => $exam->id, 'student_id' => $student->id, 'teacher_id' => $teacher->id,
            'session' => '2026-2027', 'obtained_marks' => 60, 'total_marks' => 100]);
        $payload = ['class_id' => $class->id, 'subject_id' => $subject->id, 'session' => '2026-2027',
            'exam_id' => $exam->id, 'exam_type' => 'first_term', 'total_marks' => 80,
            'records' => [['student_id' => $student->id, 'obtained_marks' => 70]]];
        $this->actingAs($user);
        return [$payload, $exam, $mark, $teacher];
    }

    public function test_total_changes_require_an_open_correction_window_and_stop_at_expiry(): void
    {
        [$payload, $exam, $mark] = $this->numericContext();
        $url = route('teacher.exams.save');
        $this->postJson($url, $payload)->assertUnprocessable();
        $this->assertSame(100, $exam->fresh()->total_marks);
        $exam->forceFill(['created_at' => now()->subDays(20), 'corrections_opened_at' => now(), 'corrections_close_at' => now()->addMinutes(30)])->save();
        $mark->forceFill(['created_at' => now()->subDays(20)])->save();
        $this->getJson(route('teacher.exams.sheet', collect($payload)->except(['records', 'total_marks'])->all()))
            ->assertOk()->assertJsonPath('exam.can_edit_total_marks', true);
        $this->postJson($url, $payload)->assertOk();
        $this->assertSame(80, $exam->fresh()->total_marks);
        $this->assertSame(80, $mark->fresh()->total_marks);
        $this->assertSame(70, $mark->fresh()->obtained_marks);
        $this->assertDatabaseHas('teacher_result_entry_logs', ['student_id' => $mark->student_id, 'remarks' => 'Result entry updated from teacher exam sheet. Total marks: 100 -> 80.']);
        $this->travelTo($exam->corrections_close_at);
        $payload['total_marks'] = 90;
        $this->postJson($url, $payload)->assertUnprocessable();
        $this->assertSame(80, $exam->fresh()->total_marks);
        $this->travelBack();
    }

    public function test_partial_sheet_total_change_updates_retained_entries_and_rolls_back_invalid_totals(): void
    {
        [$payload, $exam, $mark, $teacher] = $this->numericContext();
        $exam->forceFill(['corrections_opened_at' => now()])->save();
        $second = Student::create(['student_id' => 'TOTAL-S2', 'name' => 'Second Pupil', 'class_id' => $exam->class_id, 'status' => 'active']);
        $retained = Mark::create(['exam_id' => $exam->id, 'student_id' => $second->id, 'teacher_id' => $teacher->id,
            'session' => $exam->session, 'obtained_marks' => 90, 'total_marks' => 100]);
        $this->postJson(route('teacher.exams.save'), $payload)->assertUnprocessable();
        $this->assertSame(100, $exam->fresh()->total_marks);
        $this->assertSame(60, $mark->fresh()->obtained_marks);
        $this->assertSame(0, \App\Models\TeacherResultEntryLog::count());
        $payload['total_marks'] = 120;
        $this->postJson(route('teacher.exams.save'), $payload)->assertOk();
        $this->assertSame(120, $retained->fresh()->total_marks);
        $this->assertSame(90, $retained->fresh()->obtained_marks);
        $payload['total_marks'] = 0;
        $this->postJson(route('teacher.exams.save'), $payload)->assertUnprocessable();
    }

    public function test_individual_entry_can_correct_total_and_rejects_invalid_or_locked_edits(): void
    {
        [$payload, $exam, $mark] = $this->numericContext();
        (require database_path('migrations/2026_03_11_010000_create_mark_edit_logs_table.php'))->up();
        Schema::table('mark_edit_logs', function (Blueprint $table) { $table->string('old_grade')->nullable(); $table->string('new_grade')->nullable(); });
        $exam->forceFill(['corrections_opened_at' => now()])->save();
        $mark->forceFill(['created_at' => now()->subDays(20)])->save();
        $url = route('teacher.marks.entries.update', $mark);
        $this->get(route('teacher.marks.entries.edit', $mark))->assertOk()->assertSee('name="total_marks"', false)->assertSee(':max="totalMarks"', false);
        $edit = ['obtained_marks' => 110, 'total_marks' => 120, 'edit_reason' => 'Correct denominator'];
        $this->put($url, $edit)->assertSessionHasNoErrors()->assertRedirect();
        $this->assertSame(120, $mark->fresh()->total_marks);
        $this->assertSame(110, $mark->fresh()->obtained_marks);
        $this->put($url, array_merge($edit, ['total_marks' => 50]))->assertSessionHasErrors('obtained_marks');
        $exam->forceFill(['corrections_close_at' => now()->subMinute()])->save();
        $this->put($url, $edit)->assertSessionHasErrors();
        $this->assertSame(120, $mark->fresh()->total_marks);
    }
}
