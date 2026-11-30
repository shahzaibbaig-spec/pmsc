<?php

namespace App\Modules\Classes\Controllers;

use App\Http\Controllers\Controller;
use App\Models\SchoolClass;
use App\Models\Subject;
use App\Modules\Classes\Requests\AssignClassSubjectsRequest;
use App\Modules\Classes\Requests\CopyClassSubjectsRequest;
use App\Modules\Classes\Requests\StoreClassRequest;
use App\Modules\Classes\Requests\UpdateClassRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class ClassManagementController extends Controller
{
    public function adminIndex(Request $request): View
    {
        return view('modules.admin.classes.index', [
            'classes' => SchoolClass::query()->orderBy('name')->orderBy('section')->paginate(20),
            'editingClass' => $request->filled('edit')
                ? SchoolClass::query()->findOrFail($request->input('edit'))
                : null,
        ]);
    }

    public function index(): View
    {
        return view('modules.principal.classes.index');
    }

    public function options(): JsonResponse
    {
        $subjects = Subject::query()
            ->orderByDesc('is_default')
            ->orderBy('name')
            ->get(['id', 'name', 'code', 'is_default']);

        $classes = SchoolClass::query()
            ->orderBy('name')
            ->orderBy('section')
            ->get(['id', 'name', 'section', 'status'])
            ->map(static fn (SchoolClass $classRoom): array => [
                'id' => (int) $classRoom->id,
                'name' => (string) $classRoom->name,
                'section' => $classRoom->section,
                'status' => (string) ($classRoom->status ?? 'active'),
                'display_name' => trim((string) $classRoom->name.' '.(string) ($classRoom->section ?? '')),
            ])
            ->values();

        return response()->json([
            'subjects' => $subjects,
            'classes' => $classes,
        ]);
    }

    public function data(Request $request): JsonResponse
    {
        $request->validate([
            'search' => ['nullable', 'string', 'max:255'],
            'page' => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', 'integer', 'min:5', 'max:100'],
        ]);

        $search = (string) $request->input('search', '');
        $perPage = (int) $request->input('per_page', 10);

        $classes = SchoolClass::query()
            ->with(['subjects:id,name,code'])
            ->when($search !== '', function ($query) use ($search): void {
                $query->where(function ($q) use ($search): void {
                    $q->where('name', 'like', "%{$search}%")
                        ->orWhere('section', 'like', "%{$search}%");
                });
            })
            ->orderBy('name')
            ->orderBy('section')
            ->paginate($perPage);

        $rows = collect($classes->items())->map(function (SchoolClass $classRoom): array {
            return [
                'id' => $classRoom->id,
                'name' => $classRoom->name,
                'section' => $classRoom->section,
                'display_name' => trim($classRoom->name.' '.($classRoom->section ?? '')),
                'subjects' => $classRoom->subjects->map(fn (Subject $subject): array => [
                    'id' => $subject->id,
                    'name' => $subject->name,
                    'code' => $subject->code,
                ])->values()->all(),
                'subject_count' => $classRoom->subjects->count(),
            ];
        })->values();

        return response()->json([
            'data' => $rows,
            'meta' => [
                'current_page' => $classes->currentPage(),
                'last_page' => $classes->lastPage(),
                'total' => $classes->total(),
                'per_page' => $classes->perPage(),
            ],
        ]);
    }

    public function store(StoreClassRequest $request): JsonResponse|RedirectResponse
    {
        $classRoom = SchoolClass::query()->create([
            'name' => $request->string('name')->toString(),
            'section' => $request->string('section')->toString() ?: null,
            'status' => 'active',
        ]);

        if ($request->routeIs('admin.classes.*') && ! $request->expectsJson()) {
            return redirect()->route('admin.classes.index')->with('status', 'Class created successfully.');
        }

        return response()->json([
            'message' => 'Class created successfully.',
            'class_id' => $classRoom->id,
        ], 201);
    }

    public function update(UpdateClassRequest $request, SchoolClass $schoolClass): JsonResponse|RedirectResponse
    {
        $schoolClass->update([
            'name' => $request->string('name')->toString(),
            'section' => $request->string('section')->toString() ?: null,
        ]);

        if ($request->routeIs('admin.classes.*') && ! $request->expectsJson()) {
            return redirect()->route('admin.classes.index')->with('status', 'Class updated successfully.');
        }

        return response()->json(['message' => 'Class updated successfully.']);
    }

    public function destroy(Request $request, SchoolClass $schoolClass): RedirectResponse
    {
        abort_unless($request->user()?->hasRole('Admin'), 403);
        try {
            DB::transaction(function () use ($schoolClass): void {
                SchoolClass::whereKey($schoolClass->id)->lockForUpdate()->firstOrFail();
                // Check stored records, including soft-deleted history, before any cascading delete.
                foreach (\Illuminate\Support\Facades\Schema::getTables() as $table) {
                    $name = $table['name'];
                    if (in_array($name, ['school_classes', 'class_subject'], true)) {
                        continue;
                    }
                    $columns = array_intersect(\Illuminate\Support\Facades\Schema::getColumnListing($name),
                        ['class_id', 'school_class_id', 'from_class_id', 'to_class_id', 'promoted_to_class_id']);
                    foreach (\Illuminate\Support\Facades\Schema::getForeignKeys($name) as $key) {
                        if ($key['foreign_table'] === 'school_classes') {
                            $columns = array_merge($columns, $key['columns']);
                        }
                    }
                    foreach (array_unique($columns) as $column) {
                        if (DB::table($name)->where($column, $schoolClass->id)->exists()) {
                            throw ValidationException::withMessages(['class' => 'This class has linked student, assignment or academic records and cannot be deleted. Move or remove the linked records first.']);
                        }
                    }
                }
                if (\Illuminate\Support\Facades\Schema::hasTable('class_subject')) {
                    DB::table('class_subject')->where('class_id', $schoolClass->id)->delete();
                }
                $schoolClass->delete();
            });
        } catch (\Illuminate\Database\QueryException $exception) {
            return back()->withErrors(['class' => 'This class has linked records and could not be deleted.']);
        }
        return redirect()->route('admin.classes.index')->with('status', 'Class deleted successfully.');
    }

    public function assignSubjects(AssignClassSubjectsRequest $request, SchoolClass $schoolClass): JsonResponse
    {
        $subjectIds = collect($request->input('subject_ids', []))
            ->filter()
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values()
            ->all();

        DB::transaction(function () use ($schoolClass, $subjectIds): void {
            $schoolClass->subjects()->sync($subjectIds);
        });

        return response()->json(['message' => 'Class subjects updated successfully.']);
    }

    public function copySubjects(CopyClassSubjectsRequest $request): JsonResponse
    {
        $sourceClass = SchoolClass::query()
            ->with('subjects:id')
            ->findOrFail((int) $request->integer('source_class_id'));
        $targetClass = SchoolClass::query()
            ->with('subjects:id')
            ->findOrFail((int) $request->integer('target_class_id'));
        $copyMode = (string) $request->string('copy_mode', 'copy_missing_only');

        $this->validateCopySubjectsRequest($sourceClass, $targetClass, $copyMode);

        $sourceSubjectIds = $sourceClass->subjects
            ->pluck('id')
            ->map(static fn ($id): int => (int) $id)
            ->filter(static fn (int $id): bool => $id > 0)
            ->unique()
            ->values()
            ->all();

        if ($sourceSubjectIds === []) {
            throw ValidationException::withMessages([
                'source_class_id' => 'The source section has no assigned subjects.',
            ]);
        }

        $summary = [
            'total_source_subjects' => count($sourceSubjectIds),
            'copied_count' => 0,
            'skipped_count' => 0,
            'replaced_count' => 0,
        ];

        DB::transaction(function () use (
            $sourceSubjectIds,
            $sourceClass,
            $targetClass,
            $copyMode,
            &$summary
        ): void {
            $targetSubjectIds = $targetClass->subjects
                ->pluck('id')
                ->map(static fn ($id): int => (int) $id)
                ->filter(static fn (int $id): bool => $id > 0)
                ->unique()
                ->values()
                ->all();

            if ($copyMode === 'replace_target_subjects') {
                $summary['replaced_count'] = count($targetSubjectIds);
                $targetClass->subjects()->sync($sourceSubjectIds);
                $summary['copied_count'] = count($sourceSubjectIds);
                $summary['skipped_count'] = 0;

                return;
            }

            $missingSubjectIds = array_values(array_diff($sourceSubjectIds, $targetSubjectIds));
            if ($missingSubjectIds !== []) {
                $targetClass->subjects()->attach($missingSubjectIds);
            }

            $summary['copied_count'] = count($missingSubjectIds);
            $summary['skipped_count'] = count($sourceSubjectIds) - $summary['copied_count'];
        });

        $sourceLabel = trim((string) $sourceClass->name.' '.(string) ($sourceClass->section ?? ''));
        $targetLabel = trim((string) $targetClass->name.' '.(string) ($targetClass->section ?? ''));

        $message = 'Copied '.$summary['copied_count'].' subject(s) from '.$sourceLabel.' to '.$targetLabel
            .', skipped '.$summary['skipped_count'].'.';

        if ($summary['replaced_count'] > 0) {
            $message .= ' Replaced '.$summary['replaced_count'].' existing target subject(s).';
        }

        return response()->json([
            'message' => $message,
            'summary' => $summary,
        ]);
    }

    private function validateCopySubjectsRequest(
        SchoolClass $sourceClass,
        SchoolClass $targetClass,
        string $copyMode
    ): void {
        $errors = [];

        if (! in_array($copyMode, ['copy_missing_only', 'replace_target_subjects'], true)) {
            $errors['copy_mode'] = 'The selected copy mode is invalid.';
        }

        if ((int) $sourceClass->id === (int) $targetClass->id) {
            $errors['target_class_id'] = 'The source and target sections must be different.';
        }

        if (
            $this->normalizeClassName((string) $sourceClass->name)
            !== $this->normalizeClassName((string) $targetClass->name)
        ) {
            $errors['target_class_id'] = 'Subjects can only be copied between sections of the same class.';
        }

        if (
            $this->normalizeSectionName($sourceClass->section)
            === $this->normalizeSectionName($targetClass->section)
        ) {
            $errors['target_class_id'] = 'The source and target sections must be different.';
        }

        if (strtolower(trim((string) $targetClass->status)) !== 'active') {
            $errors['target_class_id'] = 'The target section must be active.';
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }
    }

    private function normalizeClassName(string $name): string
    {
        return mb_strtolower(trim($name));
    }

    private function normalizeSectionName(?string $section): string
    {
        return mb_strtolower(trim((string) $section));
    }
}
