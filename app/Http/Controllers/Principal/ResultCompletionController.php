<?php

namespace App\Http\Controllers\Principal;

use App\Http\Controllers\Controller;
use App\Models\TeacherAssignment;
use App\Modules\Exams\Enums\ExamType;
use App\Services\ResultCompletionService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class ResultCompletionController extends Controller
{
    public function index(Request $request, ResultCompletionService $service): View
    {
        $filters = $request->validate([
            'optional_subject_ids' => ['nullable', 'array', 'max:100'],
            'optional_subject_ids.*' => ['integer', 'distinct', 'exists:subjects,id'],
            'entry_status' => ['nullable', Rule::in(['all', 'complete', 'incomplete', 'not_started'])],
            'session' => ['nullable', 'regex:/^\d{4}-\d{4}$/'],
            'exam_type' => ['nullable', Rule::in(array_column(ExamType::options(), 'value'))],
            'class_id' => ['nullable', 'integer', 'exists:school_classes,id'],
            'sequence_number' => ['nullable', 'integer', 'between:1,4'],
            'topic' => ['nullable', 'string', 'max:255'],
            'exam_date' => ['nullable', 'date_format:Y-m-d'],
        ]);
        $start = now()->timezone('Asia/Karachi')->month >= 7 ? now()->timezone('Asia/Karachi')->year : now()->timezone('Asia/Karachi')->year - 1;
        $filters['session'] ??= $start.'-'.($start + 1);
        $filters['exam_type'] ??= 'first_term';
        $filters['sequence_number'] ??= 1;
        $filters['topic'] = preg_replace('/\s+/', ' ', trim($filters['topic'] ?? ''));
        $needsTestContext = $filters['exam_type'] === 'class_test' && ($filters['topic'] === '' || empty($filters['exam_date']));
        $isTeacherCompletion = $request->routeIs('teacher.results.completion');
        $classesQuery = \App\Models\SchoolClass::orderBy('name')->orderBy('section');
        if ($isTeacherCompletion) {
            $teacherId = \App\Models\Teacher::where('user_id', $request->user()->id)->value('id');
            abort_unless($teacherId, 403, 'Teacher profile not found.');
            $classesQuery->whereIn('id', app(\App\Services\ClassTeacherAccessService::class)
                ->classes((int) $teacherId, $filters['session'])->pluck('id'));
        }
        $classes = $classesQuery->get();
        $allowedClassIds = $isTeacherCompletion ? $classes->pluck('id')->all() : null;
        if ($isTeacherCompletion && ! empty($filters['class_id'])) {
            abort_unless($classes->contains('id', (int) $filters['class_id']), 403, 'You can view result completion only for your own classes as class teacher.');
        }
        return view('principal.results.completion', [
            'isTeacherCompletion' => $isTeacherCompletion,
            'completionRoute' => $isTeacherCompletion ? 'teacher.results.completion' : 'principal.results.completion',
            'optionalSubjects' => $service->optionalSubjects(),
            'filters' => $filters, 'needsTestContext' => $needsTestContext,
            'report' => $needsTestContext ? null : $service->report($filters, $allowedClassIds),
            'sessions' => TeacherAssignment::when($allowedClassIds !== null, fn ($query) => $query->whereIn('class_id', $allowedClassIds))
                ->distinct()->pluck('session')->push($filters['session'])->filter()->unique()->sortDesc()->values(),
            'examTypes' => ExamType::options(),
            'classes' => $classes,
        ]);
    }
}
