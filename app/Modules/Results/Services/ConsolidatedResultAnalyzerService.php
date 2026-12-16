<?php

namespace App\Modules\Results\Services;

use App\Models\Exam;
use App\Models\SchoolSetting;
use App\Modules\Exams\Enums\ExamType;
use Illuminate\Support\Collection;

class ConsolidatedResultAnalyzerService
{
    public function analyze(Collection $classes, string $session, string $examType): array
    {
        $threshold = SchoolSetting::examPassPercentage(40.0);
        $exams = Exam::query()
            ->whereIn('class_id', $classes->pluck('id'))
            ->where('session', $session)
            ->with(['subject', 'teacher.user', 'marks'])
            ->get();
        $rows = collect();
        $excluded = 0;
        foreach ($exams as $exam) {
            foreach ($exam->marks as $mark) {
                $total = (float) ($mark->total_marks ?: $exam->total_marks);
                if ($exam->marking_mode === 'grade' || $mark->obtained_marks === null || $total <= 0) {
                    if ($exam->exam_type->value === $examType) {
                        $excluded++;
                    }

                    continue;
                }
                $rows->push([
                    'class_id' => $exam->class_id,
                    'subject_id' => $exam->subject_id,
                    'subject' => $exam->subject?->name ?? 'Unknown subject',
                    // Attribute outcomes to the exam's teacher, not the person entering marks.
                    'teacher_id' => $exam->teacher_id ?? 0,
                    'teacher' => $exam->teacher?->user?->name ?? 'Unassigned teacher',
                    'student_id' => $mark->student_id,
                    'exam_type' => $exam->exam_type->value,
                    'percentage' => (float) $mark->obtained_marks / $total * 100,
                ]);
            }
        }

        $selected = $rows->where('exam_type', $examType);
        $subjectRows = $exams->unique('subject_id')->map(function ($exam) use ($rows, $examType, $threshold, $classes) {
            $subjectRows = $rows->where('subject_id', $exam->subject_id);

            return ['name' => $exam->subject?->name ?? 'Unknown subject']
                + $this->metrics($subjectRows, $examType, $threshold, $classes);
        })->sortBy('name')->values()->all();
        $teacherRows = $exams->unique(fn ($exam) => $exam->teacher_id ?? 0)->map(function ($exam) use ($rows, $examType, $threshold, $classes) {
            $teacherRows = $rows->where('teacher_id', $exam->teacher_id ?? 0);

            return [
                'name' => $exam->teacher?->user?->name ?? 'Unassigned teacher',
                'teacher_id' => $exam->teacher_id ?? 0,
                'subjects' => $teacherRows->where('exam_type', $examType)->pluck('subject')->unique()->sort()->implode(', '),
            ] + $this->metrics($teacherRows, $examType, $threshold, $classes);
        })->sortBy('name')->values()->all();

        return [
            'classes' => $classes->count(),
            'classes_with_results' => $selected->pluck('class_id')->unique()->count(),
            'students' => $selected->pluck('student_id')->unique()->count(),
            'entries' => $selected->count(),
            'excluded' => $excluded,
            'subjects' => $subjectRows,
            'teachers' => $teacherRows,
        ];
    }

    private function metrics(Collection $rows, string $examType, float $threshold, Collection $classes): array
    {
        $selected = $rows->where('exam_type', $examType);
        $progress = [];
        $previous = null;
        foreach (ExamType::cases() as $type) {
            $values = $rows->where('exam_type', $type->value);
            $progress[$type->value] = $values->isEmpty() ? null : round($values->avg('percentage'), 2);
            if ($type->value === $examType) {
                break;
            }
            if ($progress[$type->value] !== null) {
                $previous = $progress[$type->value];
            }
        }
        $average = $selected->isEmpty() ? null : round($selected->avg('percentage'), 2);

        return [
            'classes' => $classes->whereIn('id', $selected->pluck('class_id'))->map(fn ($class) => trim($class->name.' '.$class->section))->implode(', '),
            'students' => $selected->pluck('student_id')->unique()->count(),
            'entries' => $selected->count(),
            'average' => $average,
            'pass_percentage' => $selected->isEmpty() ? null : round($selected->where('percentage', '>=', $threshold)->count() / $selected->count() * 100, 2),
            'progress' => $progress,
            'change' => $average !== null && $previous !== null ? round($average - $previous, 2) : null,
        ];
    }
}
