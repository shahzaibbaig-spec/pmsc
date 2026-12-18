<?php

namespace App\Modules\Results\Controllers;

use App\Http\Controllers\Controller;
use App\Models\FeeBlockOverride;
use App\Models\SchoolClass;
use App\Modules\Fees\Services\FeeDefaulterService;
use App\Modules\Reports\Services\ReportService;
use App\Modules\Results\Services\ResultSheetService;
use App\Modules\Exams\Enums\ExamType;
use Illuminate\Validation\Rule;
use App\Services\SectionHeadAssignmentService;
use App\Services\TeacherRankingService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\View\View;
use RuntimeException;

class ResultSheetController extends Controller
{
    public function classTests(Request $request, \App\Modules\Results\Services\ClassTestSheetService $service): View
    {
        $validated = $request->validate([
            'class_id' => ['nullable', 'integer', 'exists:school_classes,id'],
            'session' => ['nullable', 'string', 'max:20'],
            'student_id' => ['nullable', 'integer', 'exists:students,id'],
            'subject_id' => ['nullable', 'integer', 'exists:subjects,id'],
            'month' => ['nullable', 'date_format:Y-m'],
            'display' => ['nullable', 'in:marks,percentages'],
        ]);
        $classes = $this->classes();
        $sessions = $this->sessionOptions();
        $session = $validated['session'] ?? $sessions[1];
        $teacherId = null;
        $teacherAssignments = collect();
        if ($request->routeIs('teacher.results.class-tests')) {
            $teacherId = \App\Models\Teacher::query()->where('user_id', $request->user()->id)->value('id');
            abort_unless($teacherId, 403, 'Teacher profile not found.');
            $teacherAssignments = \App\Models\TeacherAssignment::query()
                ->where('teacher_id', $teacherId)->where('session', $session)
                ->whereNotNull('subject_id')->get(['class_id', 'subject_id']);
            $classes = $classes->whereIn('id', $teacherAssignments->pluck('class_id'))->values();
            if (isset($validated['class_id'])) {
                abort_unless($classes->contains('id', (int) $validated['class_id']), 403, 'This class is outside your teaching assignments for the selected session.');
            }
        } elseif (! $request->user()->hasAnyRole(['Admin', 'Principal', 'Warden', 'Result Checker'])) {
            $scopes = app(SectionHeadAssignmentService::class)->getObserverScopes($request->user(), $session);
            $rankingService = app(TeacherRankingService::class);
            $classes = $classes->filter(fn (SchoolClass $classRoom) => in_array(
                $rankingService->resolveRankingGroupFromClass($classRoom), $scopes, true
            ))->values();
            if (isset($validated['class_id'])) {
                abort_unless($classes->contains('id', (int) $validated['class_id']), 403, 'This class is outside your section assignment for the selected session.');
            }
        }
        $filters = [
            'class_id' => $request->has('class_id') ? ($validated['class_id'] ?? null) : $classes->first()?->id,
            'session' => $session,
            'student_id' => $validated['student_id'] ?? null,
            'subject_id' => $validated['subject_id'] ?? null,
            'month' => $validated['month'] ?? null,
            'display' => $validated['display'] ?? 'marks',
        ];
        if (! in_array($filters['session'], $sessions, true)) {
            $sessions[] = $filters['session'];
        }
        $students = $filters['class_id'] ? $service->students((int) $filters['class_id'], $filters['session']) : collect();
        if (! $filters['class_id']) {
            $filters['student_id'] = null;
        }
        $reportClasses = $filters['class_id']
            ? $classes->where('id', (int) $filters['class_id']) : $classes;
        if ($teacherId !== null && $filters['subject_id']) {
            $subjectAssignments = $teacherAssignments->whereIn('class_id', $reportClasses->pluck('id'))
                ->where('subject_id', (int) $filters['subject_id']);
            abort_if($subjectAssignments->isEmpty(), 403, 'This subject is outside your teaching assignments for the selected classes and session.');
            $reportClasses = $reportClasses->whereIn('id', $subjectAssignments->pluck('class_id'));
        }
        $subjects = \App\Models\Subject::query()->whereIn('id', \App\Models\Exam::query()
            ->select('subject_id')->whereIn('class_id', $reportClasses->pluck('id'))
            ->when($teacherId !== null, fn ($query) => $service->scopeToTeacherAssignments($query, $teacherId, $filters['session']))
            ->where('session', $filters['session'])->where('exam_type', 'class_test'))
            ->orderBy('name')->get(['id', 'name']);
        $reports = $reportClasses->map(fn (SchoolClass $classRoom) => $service->sheet(
            $classRoom->id, $filters['session'],
            $filters['student_id'] ? (int) $filters['student_id'] : null,
            $filters['month'], $filters['subject_id'] ? (int) $filters['subject_id'] : null, $teacherId
        ))->values();
        $report = $reports->first();
        $months = $reports->flatMap(fn ($sheet) => $sheet['months'])->unique('value')->sortByDesc('value')->values();
        $subjectLabel = $filters['subject_id']
            ? \App\Models\Subject::find($filters['subject_id'])?->name : 'All subjects';

        $sheetRoute = match (true) {
            $request->routeIs('teacher.results.class-tests') => 'teacher.results.class-tests',
            $request->routeIs('result-checker.results.class-tests') => 'result-checker.results.class-tests',
            $request->routeIs('warden.results.class-tests') => 'warden.results.class-tests',
            $request->routeIs('section-head.results.class-tests') => 'section-head.results.class-tests',
            default => 'principal.results.class-tests',
        };

        return view('modules.principal.results.class-tests', compact('classes', 'sessions', 'filters', 'students', 'report', 'reports', 'months', 'subjects', 'subjectLabel', 'sheetRoute'));
    }

    public function __construct(
        private readonly ResultSheetService $resultSheetService,
        private readonly FeeDefaulterService $feeDefaulterService,
        private readonly ReportService $reportService,
    ) {
    }

    public function gazette(Request $request): View
    {
        [$filters, $report, $error] = $this->buildReportPayload($request);

        return view('modules.principal.results.gazette', [
            'classes' => $this->classes(),
            'sessions' => $this->sessionOptions(),
            'filters' => $filters,
            'report' => $report,
            'errorMessage' => $error,
        ]);
    }

    public function tabulation(Request $request): View
    {
        [$filters, $reports, $errors] = $this->buildTabulationPayload($request);

        return view('modules.principal.results.tabulation', [
            'classes' => $this->tabulationClasses($request),
            'isTeacherTabulation' => $request->routeIs('teacher.results.tabulation*'),
            'sessions' => $this->sessionOptions(),
            'filters' => $filters,
            'reports' => $reports,
            'errorMessage' => implode(' ', $errors),
        ]);
    }

    public function gazettePdf(Request $request): Response
    {
        $validated = $request->validate([
            'class_id' => ['required', 'integer', 'exists:school_classes,id'],
            'session' => ['required', 'string', 'max:20'],
        ]);

        try {
            $report = $this->generateReport((int) $validated['class_id'], (string) $validated['session']);
        } catch (RuntimeException $exception) {
            return response($exception->getMessage(), 422);
        }

        $pdf = Pdf::loadView('modules.reports.result-gazette', [
            'school' => $this->reportService->schoolMeta(),
            'report' => $report,
        ])->setPaper('a4', 'landscape');

        $filename = sprintf(
            'result_gazette_class_%d_%s.pdf',
            (int) $validated['class_id'],
            str_replace('/', '-', (string) $validated['session'])
        );

        return $pdf->stream($filename);
    }

    public function tabulationPdf(Request $request): Response
    {
        [$filters, $reports, $errors] = $this->buildTabulationPayload($request);
        if ($errors || ! $reports) {
            return response(implode(' ', $errors) ?: 'Select at least one class.', 422);
        }

        $pdf = Pdf::loadView('modules.reports.tabulation-sheet', [
            'school' => $this->reportService->schoolMeta(),
            'reports' => $reports,
        ])->setPaper('a4', 'landscape');

        $filename = sprintf(
            'tabulation_sheet_classes_%s_%s.pdf',
            implode('-', $filters['class_ids']),
            str_replace('/', '-', $filters['session'])
        );

        return $request->boolean('download')
            ? $pdf->download($filename)
            : $pdf->stream($filename);
    }

    private function buildTabulationPayload(Request $request): array
    {
        $validated = $request->validate([
            'class_id' => ['nullable', 'integer', 'exists:school_classes,id'],
            'class_ids' => ['sometimes', 'required', 'array', 'min:1'],
            'class_ids.*' => ['required', 'integer', 'distinct', 'exists:school_classes,id'],
            'session' => ['nullable', 'string', 'max:20'],
            'exam_type' => ['nullable', Rule::enum(ExamType::class)],
        ]);
        $classes = $this->tabulationClasses($request);
        $classIds = array_map('intval', $validated['class_ids'] ?? array_filter([
            $validated['class_id'] ?? $classes->first()?->id,
        ]));
        if ($request->routeIs('teacher.results.tabulation*')) {
            $requestedIds = array_merge($classIds, isset($validated['class_id']) ? [(int) $validated['class_id']] : []);
            abort_unless(collect($requestedIds)->diff($classes->pluck('id'))->isEmpty(), 403, 'You can view tabulation sheets only for your own classes as class teacher.');
        }
        $filters = [
            'class_ids' => $classIds,
            'class_id' => $classIds[0] ?? '',
            'session' => trim($validated['session'] ?? $this->sessionOptions()[1]),
            'exam_type' => $validated['exam_type'] ?? null,
        ];
        $reports = [];
        $errors = [];
        foreach ($classIds as $classId) {
            try {
                $reports[] = $this->generateReport($classId, $filters['session'], $filters['exam_type']);
            } catch (RuntimeException $exception) {
                $classRoom = $classes->firstWhere('id', $classId);
                $errors[] = trim($classRoom->name.' '.($classRoom->section ?? '')).': '.$exception->getMessage();
            }
        }

        return [$filters, $reports, $errors];
    }

    /**
     * @return array{0:array{class_id:string|int,session:string},1:?array,2:?string}
     */
    private function buildReportPayload(Request $request): array
    {
        $validated = $request->validate([
            'exam_type' => ['nullable', Rule::enum(ExamType::class)],
        ]);
        $classes = $this->classes();
        $sessions = $this->sessionOptions();

        $defaultClassId = (int) ($classes->first()->id ?? 0);
        $defaultSession = $sessions[1] ?? ($sessions[0] ?? now()->year.'-'.(now()->year + 1));

        $classId = $request->filled('class_id')
            ? (int) $request->query('class_id')
            : $defaultClassId;
        $session = $request->filled('session')
            ? trim((string) $request->query('session'))
            : $defaultSession;

        $filters = [
            'class_id' => $classId > 0 ? $classId : '',
            'session' => $session,
            'exam_type' => $validated['exam_type'] ?? null,
        ];

        if ($classId <= 0 || trim($session) === '') {
            return [$filters, null, null];
        }

        try {
            $report = $this->generateReport($classId, $session, $filters['exam_type']);
        } catch (RuntimeException $exception) {
            return [$filters, null, $exception->getMessage()];
        }

        return [$filters, $report, null];
    }

    /**
     * @return array{
     *   class:array{id:int,name:string},
     *   exam:array{session:string,exam_type:string,exam_type_label:string,generated_at:string},
     *   subjects:array<int,array{id:int,name:string,total_marks:int}>,
     *   rows:array<int,array{
     *     student_id:int,student_code:string,student_name:string,position:int,
     *     subject_marks:array<int,array{obtained:int,total:int}>,
     *     total_marks:int,obtained_marks:int,percentage:float,grade:string
     *   }>,
     *   summary:array{
     *     students_count:int,
     *     subjects_count:int,
     *     total_marks_per_student:int,
     *     class_average_percentage:float
     *   }
     * }
     */
    private function generateReport(int $classId, string $session, ?string $examType = null): array
    {
        $resolvedSession = trim($session);
        $this->feeDefaulterService->processSession($resolvedSession);

        $blocked = $this->feeDefaulterService->blockedStudentsForClass(
            $classId,
            $resolvedSession,
            FeeBlockOverride::TYPE_RESULT_CARD
        );

        if ($blocked->isNotEmpty()) {
            $sample = $blocked
                ->take(3)
                ->map(fn (array $student): string => $student['name'].' ('.$student['student_id'].')')
                ->implode(', ');

            throw new RuntimeException(sprintf(
                'Result reports are blocked for %d defaulter(s) in this class. %s',
                $blocked->count(),
                $sample !== '' ? 'Examples: '.$sample.'.' : ''
            ));
        }

        return $this->resultSheetService->classSheet($classId, $resolvedSession, $examType);
    }

    private function tabulationClasses(Request $request)
    {
        if (! $request->routeIs('teacher.results.tabulation*')) {
            return $this->classes();
        }

        $teacherId = \App\Models\Teacher::query()->where('user_id', $request->user()->id)->value('id');
        abort_unless($teacherId, 403, 'Teacher profile not found.');

        $session = trim((string) ($request->input('session') ?: $this->sessionOptions()[1]));

        return app(\App\Services\ClassTeacherAccessService::class)->classes((int) $teacherId, $session);
    }

    private function classes()
    {
        return SchoolClass::query()
            ->orderBy('name')
            ->orderBy('section')
            ->get(['id', 'name', 'section']);
    }

    private function sessionOptions(int $backward = 1, int $forward = 3): array
    {
        $now = now();
        $currentStartYear = $now->month >= 7 ? $now->year : ($now->year - 1);

        $sessions = [];
        for ($year = $currentStartYear - $backward; $year <= $currentStartYear + $forward; $year++) {
            $sessions[] = $year.'-'.($year + 1);
        }

        return $sessions;
    }
}
