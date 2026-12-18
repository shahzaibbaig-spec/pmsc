<?php

namespace App\Services;

use App\Models\{Exam, Mark, SchoolClass, Student, StudentSubject, StudentSubjectAssignment, TeacherAssignment, Subject};
use Illuminate\Support\Facades\Schema;

class ResultCompletionService
{
    public function __construct(
        private readonly TeacherStudentVisibilityService $visibility,
        private readonly AssessmentMarkingModeService $modes,
        private readonly ClassAssessmentModeService $grades,
    ) {}

    /** Subjects omitted from completion unless explicitly selected for this report. */
    public function optionalSubjects(): \Illuminate\Support\Collection
    {
        return Subject::orderBy('name')->get(['id', 'name', 'code'])->filter(function (Subject $subject): bool {
            $normalize = fn ($value) => preg_replace('/[^a-z0-9]/', '', mb_strtolower((string) $value));
            return in_array($normalize($subject->name), ['circletime', 'pe', 'physicaleducation', 'physicaled'], true)
                || in_array($normalize($subject->code), ['pe', 'circletime'], true);
        })->values();
    }

    public function report(array $filters, ?array $allowedClassIds = null): array
    {
        $session = $filters['session'];
        $excludedIds = $this->optionalSubjects()->pluck('id')->diff($filters['optional_subject_ids'] ?? []);
        $assignments = TeacherAssignment::with(['classRoom', 'subject', 'teacher.user'])->where('session', $session)
            ->when($allowedClassIds !== null, fn ($query) => $query->whereIn('class_id', $allowedClassIds))
            ->when(! empty($filters['class_id']), fn ($query) => $query->where('class_id', $filters['class_id']))
            ->whereNotIn('subject_id', $excludedIds)->whereNotNull('subject_id')->where('is_class_teacher', false)->get()->unique(fn ($item) => $item->teacher_id.':'.$item->class_id.':'.$item->subject_id);
        $students = Student::where('status', 'active')->whereIn('class_id', $assignments->pluck('class_id'))->get(['id', 'class_id']);
        $rosters = $students->groupBy('class_id');
        $matrix = Schema::hasTable('student_subject_assignments')
            ? StudentSubjectAssignment::where('session', $session)->whereIn('class_id', $assignments->pluck('class_id'))->get(['student_id', 'class_id', 'subject_id'])
                ->groupBy('class_id') : collect();
        $legacy = Schema::hasTable('student_subjects')
            ? StudentSubject::where('session', $session)->whereIn('student_id', $students->pluck('id'))->get(['student_id', 'subject_id'])->groupBy('subject_id')
            : collect();
        $exams = Exam::where('session', $session)->where('exam_type', $filters['exam_type'])
            ->whereIn('class_id', $assignments->pluck('class_id'))
            ->when($filters['exam_type'] === 'bimonthly_test', fn ($query) => $query->where('sequence_number', $filters['sequence_number']))
            ->when($filters['exam_type'] === 'class_test', fn ($query) => $query
                ->whereRaw('LOWER(topic) = ?', [mb_strtolower($filters['topic'])])->whereDate('exam_date', $filters['exam_date']))
            ->get()->groupBy(fn ($item) => $item->teacher_id.':'.$item->class_id.':'.$item->subject_id);
        $marks = Mark::where('session', $session)->whereIn('exam_id', $exams->flatten()->pluck('id'))->get()->groupBy('exam_id');
        $rows = $assignments->map(function ($assignment) use ($rosters, $matrix, $legacy, $exams, $marks) {
            $eligible = $rosters->get($assignment->class_id, collect())->pluck('id');
            if ($this->visibility->classRequiresSubjectFiltering($assignment->classRoom)) {
                $subjectIds = $this->visibility->resolveSubjectStudentIds(
                    $matrix->get($assignment->class_id, collect()),
                    $legacy->get($assignment->subject_id, collect()),
                    (int) $assignment->subject_id
                );
                $eligible = $eligible->intersect($subjectIds)->unique();
            }
            $scope = $exams->get($assignment->teacher_id.':'.$assignment->class_id.':'.$assignment->subject_id, collect());
            $completed = collect();
            $latest = null;
            foreach ($scope as $exam) {
                $gradeMode = $this->modes->resolveMarkingMode($exam, $assignment->classRoom) === AssessmentMarkingModeService::MODE_GRADE;
                foreach ($marks->get($exam->id, collect()) as $mark) {
                    if (! $eligible->contains($mark->student_id)) {
                        continue;
                    }
                    $total = $mark->total_marks ?? $exam->total_marks;
                    $valid = $gradeMode ? $this->grades->isValidGrade($mark->grade)
                        : $mark->obtained_marks !== null && $total > 0 && $mark->obtained_marks >= 0 && $mark->obtained_marks <= $total;
                    if ($valid) {
                        $completed->push($mark->student_id);
                        if ($mark->updated_at !== null && ($latest === null || $mark->updated_at->gt($latest))) {
                            $latest = $mark->updated_at;
                        }
                    }
                }
            }
            $expected = $eligible->count();
            $entered = $completed->unique()->count();
            return [
                'class_id' => $assignment->class_id,
                'class' => trim(($assignment->classRoom?->name ?? '').' '.($assignment->classRoom?->section ?? '')),
                'subject' => $assignment->subject?->name ?? 'Subject unavailable',
                'teacher' => $assignment->teacher?->user?->name ?? 'Teacher unavailable',
                'teacher_id' => $assignment->teacher_id,
                'expected' => $expected, 'entered' => $entered, 'missing' => $expected - $entered,
                'percentage' => $expected > 0 ? round($entered / $expected * 100, 2) : null,
                'status' => $expected === 0 ? 'No eligible students' : ($entered === 0 ? 'Not started' : ($entered < $expected ? 'Incomplete' : 'Complete')),
                'latest' => $latest,
            ];
        })->sortBy(fn ($row) => $row['class'].' '.$row['subject'].' '.$row['teacher'])->values();
        $classes = SchoolClass::when(! empty($filters['class_id']), fn ($query) => $query->whereKey($filters['class_id']))
            ->when($allowedClassIds !== null, fn ($query) => $query->whereIn('id', $allowedClassIds))
            ->orderBy('name')->orderBy('section')->get()->map(function ($class) use ($rows) {
            $items = $rows->where('class_id', $class->id);
            $expected = $items->sum('expected');
            $entered = $items->sum('entered');
            return ['id' => $class->id, 'name' => trim($class->name.' '.$class->section), 'expected' => $expected,
                'entered' => $entered, 'missing' => $expected - $entered,
                'percentage' => $expected > 0 ? round($entered / $expected * 100, 2) : null,
                'assignment_count' => $items->count(), 'pending' => $items->where('missing', '>', 0)->count()];
        });
        $expected = $rows->sum('expected');
        $entered = $rows->sum('entered');
        return ['classes' => $classes, 'rows' => $rows, 'overall' => [
            'expected' => $expected, 'entered' => $entered, 'missing' => $expected - $entered,
            'percentage' => $expected > 0 ? round($entered / $expected * 100, 2) : null,
        ]];
    }
}
