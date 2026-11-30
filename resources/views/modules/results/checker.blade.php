<x-app-layout>
    <x-slot name="header">
        <h2 class="text-xl font-semibold text-slate-900">Exam Checker</h2>
        <p class="mt-1 text-sm text-slate-500">Review recorded marks and published results.</p>
    </x-slot>
    <div class="min-w-0 space-y-5">
        @if($errors->any())
            <div role="alert" class="rounded-xl border border-rose-200 bg-rose-50 p-4 text-sm text-rose-700">
                <p class="font-semibold">Please check your filters.</p>
                <ul class="mt-1 list-inside list-disc">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
            </div>
        @endif
        <form id="checker-filters" method="GET" action="{{ route('result-checker.results.index') }}" aria-labelledby="checker-filters-heading" class="rounded-xl border border-slate-200 bg-white p-4 shadow-sm sm:p-5">
            <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
                <div>
                    <h3 id="checker-filters-heading" class="font-semibold text-slate-900">Find results</h3>
                    <p class="mt-1 text-sm text-slate-500">Choose a class or search for an individual student.</p>
                </div>
                <a href="{{ route('result-checker.results.class-tests') }}" class="inline-flex min-h-11 items-center rounded-lg border border-slate-300 px-3 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50">Class test records</a>
            </div>
            <div class="grid min-w-0 grid-cols-1 gap-4 min-[375px]:grid-cols-2 xl:grid-cols-3">
                <div class="min-w-0">
                    <label for="checker-scope" class="block text-sm font-medium text-slate-700">Show results for</label>
                    <select id="checker-scope" name="result_scope" aria-describedby="checker-filter-help" class="mt-1 block min-h-11 w-full rounded-lg border-slate-300 text-base">
                        <option value="global" @selected($filters['result_scope'] === 'global')>All classes</option>
                        <option value="class" @selected($filters['result_scope'] === 'class')>Whole class</option>
                        <option value="student" @selected($filters['result_scope'] === 'student')>One student</option>
                    </select>
                </div>
                <div class="min-w-0">
                    <label for="checker-class" class="block text-sm font-medium text-slate-700">Class</label>
                    <select id="checker-class" name="class_id" aria-describedby="checker-filter-help" class="mt-1 block min-h-11 w-full rounded-lg border-slate-300 text-base">
                        <option value="">All classes</option>
                        @foreach($classes as $class)
                            <option value="{{ $class->id }}" @selected(($filters['class_id'] ?? '') == $class->id)>{{ trim($class->name.' '.$class->section) }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="relative min-w-0 min-[375px]:col-span-2 xl:col-span-1" id="checker-student-search" data-url="{{ route('result-checker.students.search') }}" @if($filters['result_scope'] !== 'student') hidden @endif>
                    <label for="checker-student" class="block text-sm font-medium text-slate-700">Student name or ID</label>
                    <input id="checker-student" name="student" value="{{ $filters['student'] ?? '' }}" maxlength="150"
                        autocomplete="off" role="combobox" aria-autocomplete="list" aria-expanded="false" aria-controls="checker-student-options" aria-describedby="checker-student-status"
                        class="mt-1 block min-h-11 w-full rounded-lg border-slate-300 text-base disabled:bg-slate-100" placeholder="Type at least 2 characters">
                    <input type="hidden" name="student_id" value="{{ $filters['student_id'] ?? '' }}">
                    <ul id="checker-student-options" role="listbox" aria-label="Matching students" hidden class="absolute z-20 mt-1 max-h-64 w-full overflow-y-auto break-words rounded-lg border border-slate-200 bg-white shadow-lg"></ul>
                    <p id="checker-student-status" role="status" class="mt-1 text-sm text-slate-500" data-search-status></p>
                </div>
                <div class="min-w-0">
                    <label for="checker-session" class="block text-sm font-medium text-slate-700">Session</label>
                    <select id="checker-session" name="session" class="mt-1 block min-h-11 w-full rounded-lg border-slate-300 text-base">
                        <option value="">All sessions</option>
                        @foreach($sessions as $session)
                            <option value="{{ $session }}" @selected(($filters['session'] ?? '') === $session)>{{ $session }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="min-w-0">
                    <label for="checker-subject" class="block text-sm font-medium text-slate-700">Subject</label>
                    <select id="checker-subject" name="subject_id" class="mt-1 block min-h-11 w-full rounded-lg border-slate-300 text-base">
                        <option value="">All subjects</option>
                        @foreach($subjects as $subject)
                            <option value="{{ $subject->id }}" @selected((string) ($filters['subject_id'] ?? '') === (string) $subject->id)>{{ $subject->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="min-w-0">
                    <label for="checker-exam" class="block text-sm font-medium text-slate-700">Exam type</label>
                    <select id="checker-exam" name="exam_type" class="mt-1 block min-h-11 w-full rounded-lg border-slate-300 text-base">
                        <option value="">All exam types</option>
                        @foreach($examTypes as $type)
                            <option value="{{ $type['value'] }}" @selected(($filters['exam_type'] ?? '') === $type['value'])>{{ $type['label'] }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="min-w-0">
                    <label for="checker-source" class="block text-sm font-medium text-slate-700">Records</label>
                    <select id="checker-source" name="source" class="mt-1 block min-h-11 w-full rounded-lg border-slate-300 text-base">
                        <option value="marks" @selected(!$published)>Marks</option>
                        <option value="published" @selected($published)>Published</option>
                    </select>
                </div>
            </div>
            <div class="mt-4 border-t border-slate-100 pt-4">
                <p id="checker-filter-help" role="status" class="mb-3 text-sm text-slate-600">Selecting a class automatically narrows your results.</p>
                <div class="flex flex-col gap-2 sm:flex-row">
                    <x-ui.button type="submit" size="lg" class="w-full sm:w-auto">Show results</x-ui.button>
                    <x-ui.button href="{{ route('result-checker.results.index') }}" variant="outline" size="lg" class="w-full sm:w-auto">Reset filters</x-ui.button>
                </div>
            </div>
        </form>
        @if($sheet !== null)
            @include('modules.results.checker-sheet')
        @else
            <section aria-labelledby="checker-results-heading" class="min-w-0 overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm">
                <div class="border-b border-slate-100 px-4 py-4 sm:px-5">
                    <h3 id="checker-results-heading" class="font-semibold text-slate-900">Results</h3>
                    <p class="mt-1 text-sm text-slate-500">{{ number_format($records->total()) }} matching {{ $published ? 'published results' : 'mark entries' }}@if(!empty($filters['class_id'])) &middot; {{ trim(($classes->firstWhere('id', $filters['class_id'])?->name ?? '').' '.($classes->firstWhere('id', $filters['class_id'])?->section ?? '')) }}@else &middot; All classes @endif</p>
                </div>
                <div class="overflow-x-auto">
                    <table role="table" class="mobile-records checker-records w-full text-left text-sm">
                        <thead role="rowgroup" class="bg-slate-50"><tr role="row" class="border-b"><th role="columnheader" scope="col" class="p-3">Student</th><th role="columnheader" scope="col" class="p-3">Class</th><th role="columnheader" scope="col" class="p-3">Session</th><th role="columnheader" scope="col" class="p-3">Exam</th><th role="columnheader" scope="col" class="p-3">Subject</th><th role="columnheader" scope="col" class="p-3">Marks</th><th role="columnheader" scope="col" class="p-3">Grade</th><th role="columnheader" scope="col" class="p-3">Result card</th></tr></thead>
                        <tbody role="rowgroup">
                            @forelse($records as $record)
                                @php($classRoom = $published ? $record->classRoom : $record->exam?->classRoom)
                                <tr role="row" class="border-b border-slate-100">
                                    <td role="cell" data-label="Student" class="p-3 font-medium text-slate-900">{{ $record->student?->name ?? 'Unknown student' }}<span class="block text-xs font-normal text-slate-500">{{ $record->student?->student_id }}</span></td>
                                    <td role="cell" data-label="Class" class="p-3">{{ trim(($classRoom?->name ?? '').' '.($classRoom?->section ?? '')) }}</td>
                                    <td role="cell" data-label="Session" class="p-3">{{ $record->session }}</td>
                                    <td role="cell" data-label="Exam" class="p-3">{{ $record->exam?->exam_label ?: ($published ? $record->exam_name : $record->exam?->exam_type?->label()) }}</td>
                                    <td role="cell" data-label="Subject" class="p-3">{{ $published ? $record->subject?->name : $record->exam?->subject?->name }}</td>
                                    <td role="cell" data-label="Marks" class="p-3 font-semibold">{{ $record->obtained_marks !== null ? $record->obtained_marks.' / '.($record->total_marks ?? $record->exam?->total_marks) : '-' }}</td>
                                    <td role="cell" data-label="Grade" class="p-3">{{ $record->grade ?: '-' }}</td>
                                    <td role="cell" data-label="Result card" class="p-3"><a class="inline-flex min-h-11 items-center rounded-lg border border-indigo-200 px-3 py-2 font-medium text-indigo-700 hover:bg-indigo-50" aria-label="Open result card for {{ $record->student?->name ?? 'Unknown student' }}" href="{{ route('result-checker.results.card', ['source' => $published ? 'published' : 'marks', 'record' => $record->id]) }}">Open result card</a></td>
                                </tr>
                            @empty
                                <tr role="row"><td role="cell" colspan="8" class="p-5 text-center text-slate-500"><p class="font-medium text-slate-700">No results match these filters.</p><p class="mt-1">Try another class, session, or exam type.</p></td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
                <div class="px-4 py-4 sm:px-5">{{ $records->links() }}</div>
            </section>
        @endif
    </div>
    <script>
        (() => {
            const container = document.getElementById('checker-student-search');
            const input = container.querySelector('[name="student"]');
            const selected = container.querySelector('[name="student_id"]');
            const options = container.querySelector('ul');
            const status = container.querySelector('[data-search-status]');
            const form = container.closest('form');
            const scope = form.querySelector('[name="result_scope"]');
            const classSelect = form.querySelector('[name="class_id"]');
            const sessionSelect = form.querySelector('[name="session"]');
            const help = document.getElementById('checker-filter-help');
            let controller;
            let timer, requestNumber = 0, active = -1, matches = [];
            const close = () => {
                options.hidden = true;
                input.setAttribute('aria-expanded', 'false');
                input.removeAttribute('aria-activedescendant');
                active = -1;
            };
            const syncScope = (clearStudent = false) => {
                ++requestNumber;
                clearTimeout(timer);
                controller?.abort();
                close();
                const individual = scope.value === 'student';
                const global = scope.value === 'global';
                container.hidden = !individual;
                classSelect.disabled = false;
                classSelect.required = !global;
                classSelect.options[0].textContent = individual || scope.value === 'class' ? 'Select a class' : 'All classes';
                input.required = individual;
                input.setCustomValidity('');
                help.textContent = individual ? 'Choose a class, select a matching student, then show results.' :
                    (classSelect.value ? `Results will be limited to ${classSelect.selectedOptions[0].textContent.trim()}.` : 'All classes are included. Choose a class to narrow your results.');
                input.disabled = !individual || !classSelect.value;
                selected.disabled = !individual;
                if (clearStudent || !individual) {
                    selected.value = '';
                    input.value = '';
                }
                status.textContent = individual && !classSelect.value ? 'Select a class first, then search for a student.' : '';
            };
            scope.addEventListener('change', () => {
                if (scope.value === 'global') classSelect.value = '';
                syncScope(true);
            });
            classSelect.addEventListener('change', () => {
                if (scope.value !== 'student') scope.value = classSelect.value ? 'class' : 'global';
                syncScope(true);
            });
            sessionSelect.addEventListener('change', () => syncScope(true));
            form.addEventListener('submit', event => {
                if (scope.value === 'student' && !selected.value) {
                    event.preventDefault();
                    status.textContent = 'Choose a student from the matching results before continuing.';
                    input.setCustomValidity('Choose a student from the matching results.');
                    input.reportValidity();
                }
            });
            if (scope.value === 'global' && classSelect.value) scope.value = 'class';
            syncScope();
            const choose = student => {
                input.setCustomValidity('');
                selected.value = student.id;
                input.value = student.name;
                ++requestNumber;
                clearTimeout(timer);
                status.textContent = `${student.student_id} selected`;
                close();
                input.focus();
            };
            input.addEventListener('input', () => {
                selected.value = '';
                input.setCustomValidity('');
                controller?.abort();
                clearTimeout(timer);
                const current = ++requestNumber;
                close();
                status.textContent = '';
                const term = input.value.trim();
                if (term.length < 2) return;
                timer = setTimeout(async () => {
                    controller = new AbortController();
                    status.textContent = 'Searching...';
                    try {
                        const url = new URL(container.dataset.url, window.location.origin);
                        url.searchParams.set('q', term);
                        if (classSelect.value) url.searchParams.set('class_id', classSelect.value);
                        if (sessionSelect.value) url.searchParams.set('session', sessionSelect.value);
                        const response = await fetch(url, { headers: { Accept: 'application/json' }, credentials: 'same-origin', signal: controller.signal });
                        if (!response.ok) throw new Error('Search failed');
                        const data = await response.json();
                        if (current !== requestNumber) return;
                        matches = data.students || [];
                        options.replaceChildren();
                        matches.forEach((student, index) => {
                            const item = document.createElement('li');
                            item.id = `checker-student-option-${index}`;
                            item.role = 'option';
                            item.className = 'min-h-11 cursor-pointer px-3 py-3 text-base hover:bg-indigo-50';
                            item.textContent = `${student.name} - ${student.student_id}${student.class ? ' / ' + student.class : ''}`;
                            item.addEventListener('mousedown', event => event.preventDefault());
                            item.addEventListener('click', () => choose(student));
                            options.append(item);
                        });
                        options.hidden = matches.length === 0;
                        input.setAttribute('aria-expanded', String(matches.length > 0));
                        status.textContent = matches.length ? `${matches.length} matches. Select a student, then apply filters.` : 'No students found.';
                    } catch (error) {
                        if (current !== requestNumber) return;
                        close();
                        status.textContent = 'Student search is unavailable. Try again, or choose Whole class to continue.';
                    }
                }, 300);
            });
            input.addEventListener('keydown', event => {
                if (event.key === 'Escape') {
                    ++requestNumber;
                    clearTimeout(timer);
                    controller?.abort();
                    close();
                }
                if (options.hidden) return;
                if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
                    event.preventDefault();
                    active = active < 0 ? (event.key === 'ArrowDown' ? 0 : matches.length - 1)
                        : (active + (event.key === 'ArrowDown' ? 1 : -1) + matches.length) % matches.length;
                    [...options.children].forEach((item, index) => {
                        item.classList.toggle('bg-indigo-50', index === active);
                        item.setAttribute('aria-selected', String(index === active));
                    });
                    input.setAttribute('aria-activedescendant', options.children[active].id);
                    options.children[active].scrollIntoView({ block: 'nearest' });
                } else if (event.key === 'Enter' && active >= 0) {
                    event.preventDefault();
                    choose(matches[active]);
                }
            });
            container.addEventListener('focusout', event => {
                if (!container.contains(event.relatedTarget)) {
                    ++requestNumber;
                    clearTimeout(timer);
                    controller?.abort();
                    close();
                }
            });
            document.addEventListener('click', event => {
                if (!container.contains(event.target)) {
                    ++requestNumber;
                    clearTimeout(timer);
                    controller?.abort();
                    close();
                }
            });
        })();
    </script>
</x-app-layout>
