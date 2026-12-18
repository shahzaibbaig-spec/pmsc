<?php

namespace App\Console\Commands;

use App\Models\Mark;
use App\Models\Student;
use App\Models\StudentClassHistory;
use Illuminate\Console\Command;

class DiagnoseStudentResults extends Command
{
    protected $signature = 'results:diagnose-students {--student-id=* : Student codes} {--name=* : Name fragments} {--session=2026-2027} {--exam-type=first_term}';

    protected $description = 'Read-only inspection of student class history and exam marks';

    public function handle(): int
    {
        $codes = array_filter($this->option('student-id'));
        $names = array_filter($this->option('name'));
        if (! $codes && ! $names) {
            $this->error('Provide --student-id or --name. No records were changed.');

            return self::FAILURE;
        }
        $students = Student::withTrashed()->with('classRoom')->where(function ($query) use ($codes, $names) {
            $query->whereIn('student_id', $codes);
            foreach ($names as $name) {
                $query->orWhere('name', 'like', '%'.$name.'%');
            }
        })->orderBy('name')->limit(20)->get();
        $this->info('Read-only check; no records changed. Up to 20 matching students.');
        foreach ($students as $student) {
            $this->line($student->student_id.' | '.$student->name.' | Current class: '.trim(($student->classRoom?->name ?? '').' '.($student->classRoom?->section ?? '')).' | '.$student->status.($student->trashed() ? ' (deleted)' : ''));
            $history = StudentClassHistory::with('classRoom')->where('student_id', $student->id)->where('session', $this->option('session'))->get();
            $this->table(['Session history class', 'Status'], $history->map(fn ($row) => [
                trim(($row->classRoom?->name ?? '').' '.($row->classRoom?->section ?? '')), $row->status,
            ])->all());
            $marks = Mark::with(['exam.classRoom', 'exam.subject'])->where('student_id', $student->id)
                ->whereHas('exam', fn ($query) => $query->where('session', $this->option('session'))->where('exam_type', $this->option('exam-type')))
                ->orderBy('exam_id')->get();
            $this->table(['Mark ID', 'Exam ID', 'Exam class', 'Subject', 'Marks', 'Total', 'Grade'], $marks->map(fn ($mark) => [
                $mark->id, $mark->exam_id, trim(($mark->exam?->classRoom?->name ?? '').' '.($mark->exam?->classRoom?->section ?? '')),
                $mark->exam?->subject?->name, $mark->obtained_marks ?? 'Missing', $mark->total_marks ?? $mark->exam?->total_marks, $mark->grade,
            ])->all());
        }
        if ($students->isEmpty()) {
            $this->warn('No matching students. Check spelling or use a student code.');
        }

        return self::SUCCESS;
    }
}
