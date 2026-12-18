<x-app-layout>
    <x-slot name="header"><h2 class="text-xl font-semibold text-slate-900">Result Completion</h2></x-slot>
    <div class="space-y-6">
        @if ($errors->any())
            <div role="alert" class="rounded-xl bg-rose-50 p-4 text-sm text-rose-700">{{ $errors->first() }}</div>
        @endif
        @if($isTeacherCompletion)
            <p class="text-sm text-slate-600">View entry completion for all subjects in classes where you are the class teacher.</p>
            @if($classes->isEmpty())
                <p class="rounded-xl bg-amber-50 p-4 text-sm text-amber-800">No class teacher assignment found. Ask the principal to check your class teacher assignment.</p>
            @endif
        @endif
        <form method="GET" action="{{ route($completionRoute) }}" class="grid gap-4 rounded-xl bg-white p-4 sm:p-5 md:grid-cols-3">
            <label class="text-sm font-medium">Session<select name="session" class="mt-1 block min-h-11 w-full rounded-lg border-slate-300 text-base">
                @foreach ($sessions as $session)<option @selected($filters['session'] === $session)>{{ $session }}</option>@endforeach
            </select></label>
            <label class="text-sm font-medium">Assessment<select name="exam_type" class="mt-1 block min-h-11 w-full rounded-lg border-slate-300 text-base">
                @foreach ($examTypes as $type)<option value="{{ $type['value'] }}" @selected($filters['exam_type'] === $type['value'])>{{ $type['label'] }}</option>@endforeach
            </select></label>
            <label class="text-sm font-medium">Class<select name="class_id" class="mt-1 block min-h-11 w-full rounded-lg border-slate-300 text-base">
                <option value="">{{ $isTeacherCompletion ? 'All my classes' : 'All classes' }}</option>
                @foreach ($classes as $class)<option value="{{ $class->id }}" @selected(($filters['class_id'] ?? '') == $class->id)>{{ trim($class->name.' '.$class->section) }}</option>@endforeach
            </select></label>
            <label class="text-sm font-medium">Bimonthly number<select name="sequence_number" class="mt-1 block min-h-11 w-full rounded-lg border-slate-300 text-base">
                @foreach ([1, 2, 3, 4] as $number)<option value="{{ $number }}" @selected($filters['sequence_number'] == $number)>{{ $number }}</option>@endforeach
            </select><span class="text-xs font-normal text-slate-500">Used only for Bimonthly.</span></label>
            <x-ui.input name="topic" label="Class test topic" :value="$filters['topic']" />
            <x-ui.input name="exam_date" type="date" label="Class test date" :value="$filters['exam_date'] ?? ''" />
            <fieldset class="rounded-lg border border-slate-200 p-3 md:col-span-3">
                <legend class="px-1 text-sm font-semibold">Optional subjects</legend>
                <p class="text-sm text-slate-600">Circle Time and PE are excluded by default. Select any below to include them in this report's chart, totals and teacher status.</p>
                <div class="mt-2 flex flex-wrap gap-x-5 gap-y-2">
                    @forelse ($optionalSubjects as $subject)
                        <label class="flex min-h-11 cursor-pointer items-center gap-3 text-sm">
                            <input type="checkbox" name="optional_subject_ids[]" value="{{ $subject->id }}" @checked(in_array($subject->id, $filters['optional_subject_ids'] ?? [])) class="h-5 w-5 rounded border-slate-400">
                            {{ $subject->name }}
                        </label>
                    @empty
                        <p class="py-2 text-sm text-slate-500">No Circle Time or PE subjects are configured.</p>
                    @endforelse
                </div>
            </fieldset>
            <label class="text-sm font-medium">Teacher list status<select name="entry_status" class="mt-1 block min-h-11 w-full rounded-lg border-slate-300 text-base">
                @foreach (['all' => 'All teachers and subjects', 'complete' => 'Complete', 'incomplete' => 'Partially entered', 'not_started' => 'Not entered'] as $value => $label)
                    <option value="{{ $value }}" @selected(($filters['entry_status'] ?? 'all') === $value)>{{ $label }}</option>
                @endforeach
            </select><span class="text-xs font-normal text-slate-500">Filters the teacher list only.</span></label>
            <div class="flex items-end"><x-ui.button type="submit">Check Completion</x-ui.button></div>
        </form>
        @if ($needsTestContext)
            <p class="rounded-xl bg-amber-50 p-4 text-sm text-amber-800">Enter the exact class test topic and date, then check completion to identify teachers who have not entered marks.</p>
        @else
            @php
                $overall = $report['overall'];
                $selectedClass = $classes->firstWhere('id', $filters['class_id'] ?? null);
                $scopeLabel = $selectedClass ? trim($selectedClass->name.' '.$selectedClass->section) : ($isTeacherCompletion ? 'All my classes' : 'All classes');
                $fraction = $overall['expected'] > 0 ? $overall['entered'] / $overall['expected'] : 0;
                $angle = 2 * pi() * $fraction;
                $endX = 100 + 90 * sin($angle);
                $endY = 100 - 90 * cos($angle);
                $teacherRows = $report['rows']->filter(fn ($row) => match ($filters['entry_status'] ?? 'all') {
                    'complete' => $row['status'] === 'Complete',
                    'incomplete' => $row['status'] === 'Incomplete',
                    'not_started' => $row['status'] === 'Not started',
                    default => true,
                });
            @endphp
            <p class="text-sm text-slate-600">{{ $filters['session'] }} / {{ \App\Modules\Exams\Enums\ExamType::from($filters['exam_type'])->label() }} / {{ $scopeLabel }}. Numeric marks (including zero) and valid grades count as entries.</p>
            <section aria-labelledby="completion-chart-title" class="grid items-center gap-6 rounded-xl bg-white p-5 sm:grid-cols-2">
                <div>
                    <h3 id="completion-chart-title" class="font-semibold">Result completion - {{ $scopeLabel }}</h3>
                    <p class="mt-2 text-3xl font-bold">{{ $overall['percentage'] !== null ? number_format($overall['percentage'], 2).'%' : 'N/A' }}</p>
                    <p class="mt-1 text-sm text-slate-600">{{ $overall['expected'] }} expected entries</p>
                    <ul class="mt-4 space-y-2 text-sm">
                        <li class="flex items-center gap-2"><span aria-hidden="true" class="h-3 w-3 rounded-full bg-emerald-600"></span>Entered: {{ $overall['entered'] }}</li>
                        <li class="flex items-center gap-2"><span aria-hidden="true" class="h-3 w-3 rounded-full bg-amber-400"></span>Missing: {{ $overall['missing'] }}</li>
                    </ul>
                    @if ($overall['expected'] === 0)<p class="mt-3 text-sm text-slate-500">No eligible entries for this selection. Check subject assignments and student enrolments.</p>@endif
                </div>
                <svg viewBox="0 0 200 200" role="img" aria-label="Result completion: {{ $overall['entered'] }} entered and {{ $overall['missing'] }} missing out of {{ $overall['expected'] }} expected entries" class="mx-auto w-full max-w-xs">
                    <circle cx="100" cy="100" r="90" fill="{{ $overall['expected'] > 0 ? '#fbbf24' : '#cbd5e1' }}" />
                    @if ($fraction >= 1)
                        <circle cx="100" cy="100" r="90" fill="#059669" />
                    @elseif ($fraction > 0)
                        <path d="M 100 100 L 100 10 A 90 90 0 {{ $fraction > 0.5 ? 1 : 0 }} 1 {{ $endX }} {{ $endY }} Z" fill="#059669" />
                    @endif
                </svg>
            </section>
            <section class="rounded-xl bg-white p-4 sm:p-5">
                <h3 class="mb-4 font-semibold">Class completion</h3>
                <table class="mobile-records w-full text-left text-sm" role="table">
                    <thead><tr class="border-b"><th class="p-2" scope="col">Class</th><th class="p-2" scope="col">Entered / Expected</th><th class="p-2" scope="col">Missing</th><th class="p-2" scope="col">Completion</th><th class="p-2" scope="col">Pending teacher / subjects</th></tr></thead>
                    <tbody>
                        @forelse ($report['classes'] as $class)
                            <tr class="border-b border-slate-100" role="row">
                                <td data-label="Class" class="p-2 font-medium"><a class="inline-flex min-h-11 items-center text-indigo-700 underline" href="{{ route($completionRoute, array_merge($filters, ['class_id' => $class['id']])) }}">{{ $class['name'] }}</a></td>
                                <td data-label="Entered / Expected" class="p-2">{{ $class['entered'] }} / {{ $class['expected'] }}</td>
                                <td data-label="Missing" class="p-2">{{ $class['missing'] }}</td>
                                <td data-label="Completion" class="p-2">{{ $class['percentage'] !== null ? number_format($class['percentage'], 2).'%' : 'N/A' }}</td>
                                <td data-label="Pending teacher / subjects" class="p-2">{{ $class['pending'] }} @if (! $class['assignment_count'])<span class="text-slate-500">(No included assignments)</span>@endif</td>
                            </tr>
                        @empty
                            <tr><td colspan="5" class="p-4 text-slate-500">No classes found.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </section>
            <section class="rounded-xl bg-white p-4 sm:p-5">
                <h3 class="mb-2 font-semibold">Teacher and subject entry status</h3>
                <p class="mb-4 text-sm text-slate-500">Complete: all eligible students entered. Incomplete: some entered. Not started: no valid entries.</p>
                <p class="mb-4 text-sm text-slate-600">For Grades 11 and 12, Biology counts only students assigned Biology, and Computer Science counts only students assigned Computer Science. Shared subjects follow their own enrolments. Current subject-group assignments take precedence over older enrolments.</p>
                <table class="mobile-records w-full text-left text-sm" role="table">
                    <thead><tr class="border-b"><th class="p-2" scope="col">Teacher</th><th class="p-2" scope="col">Class / Subject</th><th class="p-2" scope="col">Entered / Expected</th><th class="p-2" scope="col">Missing</th><th class="p-2" scope="col">Status</th><th class="p-2" scope="col">Last valid entry</th></tr></thead>
                    <tbody>
                        @forelse ($teacherRows as $row)
                            <tr class="border-b border-slate-100" role="row">
                                <td data-label="Teacher" class="p-2 font-medium">{{ $row['teacher'] }}</td>
                                <td data-label="Class / Subject" class="p-2">{{ $row['class'] }}<br>{{ $row['subject'] }}</td>
                                <td data-label="Entered / Expected" class="p-2">{{ $row['entered'] }} / {{ $row['expected'] }}</td>
                                <td data-label="Missing" class="p-2">{{ $row['missing'] }}</td>
                                <td data-label="Status" class="p-2"><span class="font-semibold {{ $row['status'] === 'Complete' ? 'text-emerald-700' : ($row['missing'] > 0 ? 'text-amber-700' : 'text-slate-600') }}">{{ $row['status'] }}</span><br>{{ $row['percentage'] !== null ? number_format($row['percentage'], 2).'%' : 'N/A' }}</td>
                                <td data-label="Last valid entry" class="p-2">{{ $row['latest']?->timezone('Asia/Karachi')->format('d M Y, h:i A') ?? '-' }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="6" class="p-4 text-slate-500">No teacher / subject assignments match this selection.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </section>
            <p class="text-xs text-slate-500">Completion measures entry coverage, not pass rates. Totals follow the selected class and included subjects. Expected entries use current active student rosters and subject enrolments. Duplicate uploads count once. Shared teaching assignments are tracked separately per teacher.</p>
        @endif
    </div>
</x-app-layout>
