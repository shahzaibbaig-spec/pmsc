<x-app-layout>
    <x-slot name="header">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div>
                <h2 class="text-xl font-semibold text-slate-900">Tabulation Sheet</h2>
                <p class="mt-1 text-sm text-slate-500">{{ $isTeacherTabulation ? 'Complete subject-wise results for classes where you are the class teacher.' : 'Subject-wise result summaries for the selected classes.' }}</p>
            </div>
            @unless($isTeacherTabulation)
            <a
                href="{{ route('principal.results.gazette', ['class_id' => $filters['class_id'], 'session' => $filters['session']]) }}"
                class="inline-flex min-h-10 items-center rounded-lg border border-slate-300 bg-white px-4 py-2 text-sm font-semibold text-slate-700 hover:bg-slate-50"
            >
                Open Gazette
            </a>
            @endunless
        </div>
    </x-slot>

    <div class="space-y-6">
        @if (session('status'))
            <div class="rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-700">
                {{ session('status') }}
            </div>
        @endif

        @if ($errorMessage)
            <div class="rounded-xl border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-700">
                {{ $errorMessage }}
            </div>
        @endif

        <section class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
            @if($classes->isEmpty())
                <p class="mb-4 text-sm text-slate-600">No class teacher assignment found. Ask the principal to check your class teacher assignment.</p>
            @endif
            <form method="GET" action="{{ route($isTeacherTabulation ? 'teacher.results.tabulation' : 'principal.results.tabulation') }}" class="grid grid-cols-1 gap-4 md:grid-cols-4">
                <div>
                    <fieldset>
                        <legend class="mb-1 block text-xs font-semibold uppercase tracking-wide text-slate-500">Classes</legend>
                        <input type="hidden" name="class_ids" value="">
                        <div class="max-h-48 space-y-2 overflow-y-auto rounded-xl border border-slate-300 p-3">
                            @foreach($classes as $classRoom)
                                <label class="flex items-center gap-2 text-sm text-slate-700">
                                    <input type="checkbox" name="class_ids[]" value="{{ $classRoom->id }}"
                                        @checked(in_array((int) $classRoom->id, $filters['class_ids'], true))
                                        class="rounded border-slate-300 text-indigo-600 focus:ring-indigo-500">
                                    {{ trim($classRoom->name.' '.($classRoom->section ?? '')) }}
                                </label>
                            @endforeach
                        </div>
                        <p class="mt-1 text-xs text-slate-500">Select one or more classes.</p>
                    </fieldset>
                </div>
                <div>
                    <label for="session" class="mb-1 block text-xs font-semibold uppercase tracking-wide text-slate-500">Exam Session</label>
                    <select
                        id="session"
                        name="session"
                        @if($isTeacherTabulation)
                            onchange="window.location.assign('{{ route('teacher.results.tabulation') }}?session=' + encodeURIComponent(this.value))"
                        @endif
                        required
                        class="block min-h-11 w-full rounded-xl border-slate-300 text-sm shadow-sm focus:border-indigo-500 focus:ring-indigo-500"
                    >
                        @foreach($sessions as $session)
                            <option value="{{ $session }}" @selected((string) $filters['session'] === (string) $session)>
                                {{ $session }}
                            </option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label for="exam_type" class="mb-1 block text-xs font-semibold uppercase tracking-wide text-slate-500">Exam Type</label>
                    <select id="exam_type" name="exam_type" class="block min-h-11 w-full rounded-xl border-slate-300 text-sm shadow-sm focus:border-indigo-500 focus:ring-indigo-500">
                        <option value="">Automatic selection</option>
                        @foreach(\App\Modules\Exams\Enums\ExamType::options() as $examType)
                            <option value="{{ $examType['value'] }}" @selected(($filters['exam_type'] ?? '') === $examType['value'])>{{ $examType['label'] }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="flex flex-wrap items-end gap-2">
                    <x-ui.button type="submit" :disabled="$classes->isEmpty()">Generate Tabulation Sheets</x-ui.button>
                </div>
                @error('class_ids')
                    <p class="text-sm text-rose-700">{{ $message }}</p>
                @enderror
            </form>
        </section>

        @if($reports)
            <div class="tabulation-actions flex flex-wrap items-center gap-3">
                <button type="button" onclick="window.print()" class="inline-flex min-h-11 items-center rounded-xl border border-slate-300 bg-white px-4 py-2 text-sm font-semibold text-slate-700 hover:bg-slate-50">
                    Print Tabulation Sheets
                </button>
                @if(! $errorMessage)
                    <a href="{{ route($isTeacherTabulation ? 'teacher.results.tabulation.pdf' : 'reports.pdf.tabulation', ['class_ids' => $filters['class_ids'], 'session' => $filters['session'], 'exam_type' => $filters['exam_type'], 'download' => 1]) }}"
                        class="inline-flex min-h-11 items-center rounded-xl border border-indigo-300 bg-indigo-50 px-4 py-2 text-sm font-semibold text-indigo-700 hover:bg-indigo-100">
                        Save PDF
                    </a>
                @endif
                <p class="text-sm text-slate-500">Print the generated sheets or save them as a PDF.</p>
            </div>
        @endif

        <div class="tabulation-reports space-y-6">
        @foreach($reports as $report)
            <div class="tabulation-class-sheet space-y-4">
            <h3 class="text-lg font-semibold text-slate-900">Tabulation Sheet — {{ $report['class']['name'] }}</h3>
            @php
                $usesGradeSystem = (bool) ($report['uses_grade_system'] ?? false);
            @endphp

            @if ($usesGradeSystem)
                <div class="rounded-xl border border-indigo-200 bg-indigo-50 px-4 py-3 text-sm text-indigo-800">
                    This tabulation sheet is shown in grade mode because the selected class uses grade-based reporting.
                </div>
            @endif

            <section class="grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-5">
                <article class="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm">
                    <p class="text-xs font-semibold uppercase tracking-wide text-slate-500">Class</p>
                    <p class="mt-2 text-sm font-semibold text-slate-900">{{ $report['class']['name'] }}</p>
                </article>
                <article class="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm">
                    <p class="text-xs font-semibold uppercase tracking-wide text-slate-500">Session</p>
                    <p class="mt-2 text-sm font-semibold text-slate-900">{{ $report['exam']['session'] }}</p>
                </article>
                <article class="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm">
                    <p class="text-xs font-semibold uppercase tracking-wide text-slate-500">Exam Type</p>
                    <p class="mt-2 text-sm font-semibold text-slate-900">{{ $report['exam']['exam_type_label'] }}</p>
                </article>
                <article class="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm">
                    <p class="text-xs font-semibold uppercase tracking-wide text-slate-500">Subjects</p>
                    <p class="mt-2 text-2xl font-semibold text-slate-900">{{ (int) $report['summary']['subjects_count'] }}</p>
                </article>
                <article class="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm">
                    <p class="text-xs font-semibold uppercase tracking-wide text-slate-500">{{ $usesGradeSystem ? 'Assessment Mode' : 'Class Average' }}</p>
                    <p class="mt-2 text-2xl font-semibold text-indigo-700">
                        {{ $usesGradeSystem ? 'Grade-based' : number_format((float) $report['summary']['class_average_percentage'], 2).'%' }}
                    </p>
                </article>
            </section>

            <section class="rounded-2xl border border-slate-200 bg-white shadow-sm">
                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-slate-200">
                        <thead class="bg-slate-50">
                            <tr>
                                <th class="px-3 py-3 text-left text-xs font-semibold uppercase tracking-wide text-slate-500">Student</th>
                                @foreach($report['subjects'] as $subject)
                                    <th class="px-3 py-3 text-left text-xs font-semibold uppercase tracking-wide text-slate-500">
                                        {{ $subject['name'] }}
                                    </th>
                                @endforeach
                                @if ($usesGradeSystem)
                                    <th class="px-3 py-3 text-left text-xs font-semibold uppercase tracking-wide text-slate-500">Overall Grade</th>
                                    <th class="px-3 py-3 text-left text-xs font-semibold uppercase tracking-wide text-slate-500">Description</th>
                                @else
                                    <th class="px-3 py-3 text-left text-xs font-semibold uppercase tracking-wide text-slate-500">Total</th>
                                    <th class="px-3 py-3 text-left text-xs font-semibold uppercase tracking-wide text-slate-500">Obtained</th>
                                    <th class="px-3 py-3 text-left text-xs font-semibold uppercase tracking-wide text-slate-500">%</th>
                                    <th class="px-3 py-3 text-left text-xs font-semibold uppercase tracking-wide text-slate-500">Grade</th>
                                @endif
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100 bg-white">
                            @foreach($report['rows'] as $row)
                                <tr>
                                    <td class="px-3 py-2 text-sm text-slate-700">
                                        <div class="font-semibold text-slate-900">{{ $row['student_name'] }}</div>
                                        <div class="text-xs text-slate-500">{{ $row['student_code'] }}</div>
                                    </td>
                                    @foreach($report['subjects'] as $subject)
                                        @php
                                            $subjectId = (int) $subject['id'];
                                            $subjectMark = $row['subject_marks'][$subjectId] ?? ($usesGradeSystem
                                                ? ['grade' => null, 'label' => null]
                                                : ['obtained' => 0, 'total' => (int) $subject['total_marks']]);
                                        @endphp
                                        <td class="px-3 py-2 text-sm text-slate-700">
                                            @if ($usesGradeSystem)
                                                <div class="font-semibold text-slate-900">{{ $subjectMark['grade'] ?? '-' }}</div>
                                                @if (!empty($subjectMark['label']))
                                                    <div class="text-xs text-slate-500">{{ $subjectMark['label'] }}</div>
                                                @endif
                                            @else
                                                {{ (int) $subjectMark['obtained'] }}/{{ (int) $subjectMark['total'] }}
                                            @endif
                                        </td>
                                    @endforeach
                                    @if ($usesGradeSystem)
                                        <td class="px-3 py-2 text-sm font-semibold text-slate-900">{{ $row['grade'] ?? '-' }}</td>
                                        <td class="px-3 py-2 text-sm text-slate-700">{{ $row['grade_label'] ?? '-' }}</td>
                                    @else
                                        <td class="px-3 py-2 text-sm font-semibold text-slate-900">{{ (int) $row['total_marks'] }}</td>
                                        <td class="px-3 py-2 text-sm font-semibold text-indigo-700">{{ (int) $row['obtained_marks'] }}</td>
                                        <td class="px-3 py-2 text-sm text-slate-700">{{ number_format((float) $row['percentage'], 2) }}</td>
                                        <td class="px-3 py-2 text-sm font-semibold text-slate-900">{{ $row['grade'] }}</td>
                                    @endif
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </section>
            </div>
        @endforeach
        </div>
    </div>
    <style>
        @media print {
            @page { size: A4 landscape; margin: 10mm; }
            body * { visibility: hidden; }
            .tabulation-reports, .tabulation-reports * { visibility: visible; }
            .tabulation-reports { position: absolute; left: 0; top: 0; width: 100%; margin: 0 !important; }
            .tabulation-class-sheet + .tabulation-class-sheet { break-before: page; margin-top: 0 !important; }
            .tabulation-reports section, .tabulation-reports article { box-shadow: none; border-radius: 0; }
            .tabulation-reports .overflow-x-auto { overflow: visible; }
            .tabulation-reports section.grid { display: grid; grid-template-columns: repeat(5, minmax(0, 1fr)); gap: 4px; }
            .tabulation-reports article { padding: 6px; }
            .tabulation-reports table { width: 100%; min-width: 0; border-collapse: collapse; }
            .tabulation-reports th, .tabulation-reports td { padding: 4px; font-size: 9px; border: 1px solid #cbd5e1; }
            .tabulation-reports thead { display: table-header-group; }
            .tabulation-reports tr { break-inside: avoid; }
        }
    </style>
</x-app-layout>
