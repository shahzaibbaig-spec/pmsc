<?php

namespace App\Http\Controllers\Teacher;

use App\Http\Controllers\Controller;
use App\Models\Exam;
use App\Models\FeeBlockOverride;
use App\Modules\Exams\Enums\ExamType;
use App\Modules\Fees\Services\FeeDefaulterService;
use App\Modules\Reports\Services\ReportService;
use App\Modules\Results\Services\ResultService;
use App\Services\ClassTeacherAccessService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use RuntimeException;

class ClassResultCardController extends Controller
{
    public function index(Request $request): View
    {
        [$filters, $classes] = $this->context($request);
        $scopes = $filters['class_id'] ? Exam::query()
            ->where('class_id', $filters['class_id'])
            ->where('session', $filters['session'])
            ->where('exam_type', $filters['exam_type'])
            ->whereNotNull('exam_label')->distinct()->orderBy('exam_label')
            ->pluck('exam_label')->filter(fn ($label) => trim((string) $label) !== '')->values() : collect();

        $start = (int) substr($filters['session'], 0, 4);
        $today = now('Asia/Karachi');
        $currentStart = $today->month >= 7 ? $today->year : $today->year - 1;
        $years = collect(range($currentStart - 1, $currentStart + 3))->push($start)->unique()->sort();

        return view('modules.teacher.results.cards', [
            'classes' => $classes,
            'filters' => $filters,
            'sessions' => $years->map(fn ($year) => $year.'-'.($year + 1)),
            'examTypes' => ExamType::options(),
            'scopes' => $scopes,
        ]);
    }

    public function pdf(Request $request): Response
    {
        [$filters] = $this->context($request, true);
        $classId = $filters['class_id'];
        $session = $filters['session'];

        try {
            $fees = app(FeeDefaulterService::class);
            $fees->processSession($session);
            $blocked = $fees->blockedStudentsForClass($classId, $session, FeeBlockOverride::TYPE_RESULT_CARD);
            if ($blocked->isNotEmpty()) {
                throw new RuntimeException(sprintf(
                    'Result cards are blocked for %d defaulter(s) in this class.', $blocked->count()
                ));
            }

            $report = app(ResultService::class)->generateClassResultCards(
                $classId, $session, $filters['exam_type'], $filters['exam_label']
            );
        } catch (RuntimeException $exception) {
            return response($exception->getMessage(), 422);
        }

        $school = app(ReportService::class)->schoolMeta();
        $report['school']['logo_absolute_path'] = $school['logo_absolute_path'] ?? null;
        $pdf = Pdf::loadView('modules.reports.class-result-cards', ['report' => $report])->setPaper('a4', 'portrait');
        $filename = 'class_result_cards_'.$classId.'_'.$session.'_'.$filters['exam_type'].'.pdf';

        return $pdf->stream($filename);
    }

    private function context(Request $request, bool $requireClass = false): array
    {
        $teacher = $request->user()?->teacher;
        abort_unless($teacher, 403, 'Teacher profile not found.');
        $validated = $request->validate([
            'class_id' => [$requireClass ? 'required' : 'nullable', 'integer', Rule::exists('school_classes', 'id')],
            'session' => ['nullable', 'string', 'regex:/^\d{4}-\d{4}$/'],
            'exam_type' => ['nullable', Rule::in(array_column(ExamType::options(), 'value'))],
            'exam_label' => ['nullable', 'string', 'max:255'],
        ]);
        $today = now('Asia/Karachi');
        $start = $today->month >= 7 ? $today->year : $today->year - 1;
        $session = $validated['session'] ?? $start.'-'.($start + 1);
        $classes = app(ClassTeacherAccessService::class)->classes((int) $teacher->id, $session);
        $classId = isset($validated['class_id']) ? (int) $validated['class_id'] : $classes->first()?->id;
        if ($classId !== null) {
            abort_unless($classes->contains('id', $classId), 403, 'You may generate result cards only for your assigned class.');
        }

        return [[
            'class_id' => $classId,
            'session' => $session,
            'exam_type' => $validated['exam_type'] ?? ExamType::FirstTerm->value,
            'exam_label' => $validated['exam_label'] ?? null,
        ], $classes];
    }
}
