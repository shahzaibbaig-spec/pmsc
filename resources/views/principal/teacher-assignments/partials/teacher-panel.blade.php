@php
    $sessionGroups = $summary['sessions'] ?? collect();
    $activeSessionGroup = $sessionGroups instanceof \Illuminate\Support\Collection ? $sessionGroups->first() : null;
@endphp

<div class="rounded-lg border border-slate-200 bg-white p-5 shadow-sm">
    <div class="flex flex-col gap-2 border-b border-slate-100 pb-4 sm:flex-row sm:items-center sm:justify-between">
        <div>
            <h3 class="text-lg font-semibold text-slate-900">{{ $teacher->user?->name ?? 'Unknown Teacher' }}</h3>
            <p class="text-sm text-slate-600">
                Teacher Code: {{ $teacher->teacher_id ?? '-' }}
                @if ($teacher->employee_code)
                    | Employee Code: {{ $teacher->employee_code }}
                @endif
                @if ($teacher->user?->email)
                    | {{ $teacher->user->email }}
                @endif
            </p>
        </div>
        <span class="inline-flex w-fit rounded-full bg-slate-100 px-3 py-1 text-xs font-semibold text-slate-700">
            Session: {{ $selectedSession }}
        </span>
    </div>

    <div class="mt-5 grid grid-cols-1 gap-5 lg:grid-cols-2">
        <div>
            <h4 class="text-sm font-semibold uppercase tracking-wide text-slate-600">Current Class Teacher Assignments</h4>
            @if (! $activeSessionGroup || $activeSessionGroup['class_teacher_assignments']->isEmpty())
                <p class="mt-2 text-sm text-slate-500">No class teacher assignments in this session.</p>
            @else
                <ul class="mt-2 space-y-2">
                    @foreach ($activeSessionGroup['class_teacher_assignments'] as $assignment)
                        <li class="rounded-md border border-slate-200 px-3 py-2 text-sm text-slate-700">
                            {{ trim(($assignment->classRoom?->name ?? '-') . ' ' . ($assignment->classRoom?->section ?? '')) }}
                        </li>
                    @endforeach
                </ul>
            @endif
        </div>

        <div>
            <h4 class="text-sm font-semibold uppercase tracking-wide text-slate-600">Current Subject Assignments</h4>
            @if (! $activeSessionGroup || $activeSessionGroup['subject_assignments_by_class']->isEmpty())
                <p class="mt-2 text-sm text-slate-500">No subject assignments in this session.</p>
            @else
                <div class="mt-2 space-y-3">
                    @foreach ($activeSessionGroup['subject_assignments_by_class'] as $classGroup)
                        <div class="rounded-md border border-slate-200 p-3">
                            <p class="text-sm font-medium text-slate-800">
                                {{ trim(($classGroup['class']?->name ?? '-') . ' ' . ($classGroup['class']?->section ?? '')) }}
                            </p>
                            <div class="mt-2 flex flex-wrap gap-2">
                                @foreach ($classGroup['assignments'] as $assignment)
                                    <span class="inline-flex rounded-full border border-slate-300 bg-slate-50 px-3 py-1 text-xs text-slate-700">
                                        {{ $assignment->subject?->name ?? '-' }}
                                    </span>
                                @endforeach
                            </div>
                        </div>
                    @endforeach
                </div>
            @endif
        </div>
    </div>

    <div class="mt-6 rounded-lg border border-slate-200 bg-slate-50 p-4">
        <h4 class="font-semibold text-slate-900">Add or remove subjects</h4>
        <p class="mt-1 text-sm text-slate-600">Select classes and subjects below. Each selected subject applies to every selected class. Class teacher duties stay unchanged.</p>
        <form method="POST" action="{{ route('principal.teacher-assignments.teacher.subjects', $teacher->id) }}" class="mt-4 space-y-4">
            @csrf
            <input type="hidden" name="session" value="{{ $selectedSession }}">
            <div class="grid gap-4 sm:grid-cols-2">
                @foreach (['class_ids' => ['Classes', $classes], 'subject_ids' => ['Subjects', $subjects]] as $field => [$label, $options])
                    <fieldset class="min-w-0 rounded-lg border border-slate-300 bg-white p-3">
                        <legend class="px-1 font-medium">{{ $label }}</legend>
                        <div class="max-h-64 overflow-y-auto">
                            @foreach ($options as $option)
                                <label class="flex min-h-11 cursor-pointer items-center gap-3 rounded px-2 py-2 hover:bg-slate-100">
                                    <input type="checkbox" name="{{ $field }}[]" value="{{ $option->id }}" class="h-5 w-5 rounded border-slate-400">
                                    <span class="break-words text-sm">{{ trim($option->name.' '.($field === 'class_ids' ? $option->section : '')) }}</span>
                                </label>
                            @endforeach
                        </div>
                    </fieldset>
                @endforeach
            </div>
            <p class="text-sm text-slate-600">Removing affects only this teacher's selected subjects in {{ $selectedSession }}. Adding an allocated subject lets you review whether to transfer it or keep both teachers.</p>
            <div class="flex flex-wrap gap-3">
                <button name="operation" value="add" class="min-h-11 rounded-md bg-slate-900 px-4 py-2 font-semibold text-white">Add selected subjects</button>
                <button name="operation" value="remove" class="min-h-11 rounded-md border border-red-300 bg-white px-4 py-2 font-semibold text-red-700" onclick="return confirm('Remove the selected subjects from this teacher for the selected classes?');">Remove selected subjects</button>
            </div>
        </form>
    </div>
</div>
