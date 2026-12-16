<section id="consolidated-report" class="space-y-6 rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
    <div class="flex flex-wrap items-start justify-between gap-4">
        <div>
            <h3 class="text-xl font-semibold text-slate-900">Consolidated Class Result Report</h3>
            <p class="mt-1 text-sm text-slate-600">All authorized classes · {{ $selectedSession }} · {{ collect($examTypes)->firstWhere('value', $selectedExamType)['label'] }}</p>
            <p class="mt-1 text-sm text-slate-600">{{ $consolidated['classes_with_results'] }} / {{ $consolidated['classes'] }} classes with numeric results · {{ $consolidated['students'] }} students with results · {{ $consolidated['entries'] }} assessed entries</p>
        </div>
        <button type="button" onclick="window.print()" class="report-print-button rounded-md bg-indigo-600 px-4 py-2 text-sm font-medium text-white">Print / Save PDF</button>
    </div>

    <p class="text-sm text-slate-600">Averages give each recorded student assessment equal weight. Pass rates count assessments scoring at least {{ number_format($passPercentageThreshold, 2) }}%. Progress compares exam-type averages up to the selected exam; change is in percentage points from the previous available exam type. Cohorts may differ. Results use the class and teacher recorded on the exam, including former students. Missing and grade-only marks are excluded ({{ $consolidated['excluded'] }} entries in the selected exam type).</p>

    @foreach(['subjects' => 'Subject-wise Progress', 'teachers' => 'Teacher-wise Performance'] as $key => $heading)
        <div>
            <h4 class="mb-3 text-lg font-semibold text-slate-900">{{ $heading }}</h4>
            @if($key === 'teachers')
                <p class="mb-3 text-sm text-slate-600">Student outcomes attributed to each exam teacher; these figures do not account for differences in class composition or assessment difficulty.</p>
            @endif
            <div class="overflow-x-auto">
                <table class="w-full divide-y divide-slate-200 text-left text-sm">
                    <thead class="bg-slate-50 text-slate-700">
                        <tr>
                            <th class="p-3">{{ $key === 'subjects' ? 'Subject' : 'Teacher' }}</th>
                            <th class="p-3">Classes{{ $key === 'teachers' ? ' / Subjects' : '' }}</th>
                            <th class="p-3">Students / Entries</th>
                            @foreach($examTypes as $type)
                                <th class="p-3">{{ $type['label'] }} avg.</th>
                                @break($type['value'] === $selectedExamType)
                            @endforeach
                            <th class="p-3">Pass rate</th>
                            <th class="p-3">Change (pp)</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @forelse($consolidated[$key] as $row)
                            <tr>
                                <td class="p-3 font-medium">{{ $row['name'] }}</td>
                                <td class="p-3">{{ $row['classes'] ?: '—' }}@if($key === 'teachers')<br><span class="text-slate-500">{{ $row['subjects'] }}</span>@endif</td>
                                <td class="p-3">{{ $row['students'] }} / {{ $row['entries'] }}</td>
                                @foreach($row['progress'] as $average)
                                    <td class="p-3">{{ $average === null ? 'No data' : number_format($average, 2).'%' }}</td>
                                @endforeach
                                <td class="p-3">{{ $row['pass_percentage'] === null ? 'No data' : number_format($row['pass_percentage'], 2).'%' }}</td>
                                <td class="p-3">{{ $row['change'] === null ? '—' : ($row['change'] > 0 ? '+' : '').number_format($row['change'], 2) }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="9" class="p-6 text-center text-slate-500">No results found for the selected session.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    @endforeach
</section>
<style>
    @media print {
        @page { size: landscape; margin: 12mm; }
        body * { visibility: hidden; }
        #consolidated-report, #consolidated-report * { visibility: visible; }
        #consolidated-report { position: absolute; left: 0; top: 0; width: 100%; border: 0; box-shadow: none; padding: 0; }
        #consolidated-report .report-print-button { display: none; }
        #consolidated-report .overflow-x-auto { overflow: visible; }
        #consolidated-report table { font-size: 10px; }
        #consolidated-report th, #consolidated-report td { padding: 6px; }
        #consolidated-report thead { display: table-header-group; }
        #consolidated-report tr { break-inside: avoid; }
    }
</style>
