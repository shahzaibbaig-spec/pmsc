<x-app-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-gray-800 leading-tight">
            Edit Assessment Entry
        </h2>
    </x-slot>

    <div class="py-6 sm:py-8">
        <div class="mx-auto max-w-3xl space-y-6 px-4 sm:px-6 lg:px-8">
            @if (session('error'))
                <div class="rounded-md border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-700">
                    {{ session('error') }}
                </div>
            @endif

            @if ($errors->any())
                <div class="rounded-md border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-700">
                    <ul class="list-disc ps-5">
                        @foreach($errors->all() as $error)
                            <li>{{ $error }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif

            @if (($lockState['is_locked'] ?? false) === true)
                <div class="rounded-md border {{ ($lockState['lock_type'] ?? null) === 'final' ? 'border-rose-200 bg-rose-50 text-rose-700' : 'border-amber-200 bg-amber-50 text-amber-800' }} px-4 py-3 text-sm">
                    {{ $lockState['message'] ?? 'Results are locked and cannot be modified.' }}
                </div>
            @endif

            <div class="overflow-hidden rounded-lg bg-white shadow-sm">
                <div class="p-5 sm:p-6">
                    <dl class="grid grid-cols-1 gap-x-6 gap-y-4 sm:grid-cols-2">
                        <div>
                            <dt class="text-xs font-medium uppercase tracking-wider text-gray-500">Student</dt>
                            <dd class="mt-1 text-sm font-medium text-gray-900">{{ $mark->student?->name ?? 'Student' }}</dd>
                        </div>
                        <div>
                            <dt class="text-xs font-medium uppercase tracking-wider text-gray-500">Class</dt>
                            <dd class="mt-1 text-sm text-gray-900">{{ trim(($mark->exam?->classRoom?->name ?? 'Class').' '.($mark->exam?->classRoom?->section ?? '')) }}</dd>
                        </div>
                        <div>
                            <dt class="text-xs font-medium uppercase tracking-wider text-gray-500">Subject</dt>
                            <dd class="mt-1 text-sm text-gray-900">{{ $mark->exam?->subject?->name ?? '-' }}</dd>
                        </div>
                        <div>
                            <dt class="text-xs font-medium uppercase tracking-wider text-gray-500">Exam Type</dt>
                            <dd class="mt-1 text-sm text-gray-900">{{ $examTypeLabel }}</dd>
                        </div>
                        <div>
                            <dt class="text-xs font-medium uppercase tracking-wider text-gray-500">Entered At</dt>
                            <dd class="mt-1 text-sm text-gray-900">{{ optional($mark->created_at)->format('Y-m-d H:i') }}</dd>
                        </div>
                        <div>
                            <dt class="text-xs font-medium uppercase tracking-wider text-gray-500">Session</dt>
                            <dd class="mt-1 text-sm text-gray-900">{{ $mark->session }}</dd>
                        </div>
                    </dl>

                    <form method="POST" action="{{ route('teacher.marks.entries.update', $mark) }}" class="mt-6 space-y-4">
                        @csrf
                        @method('PUT')

                        @if ($usesGradeSystem)
                            <div class="space-y-3">
                                <div>
                                    <x-input-label for="grade" value="Select Grade" />
                                    <select
                                        id="grade"
                                        name="grade"
                                        required
                                        class="mt-1 block min-h-11 w-full rounded-md border-gray-300 text-sm shadow-sm focus:border-indigo-500 focus:ring-indigo-500"
                                        @disabled(! ($lockState['can_edit'] ?? true))
                                    >
                                        <option value="">Select Grade</option>
                                        @foreach ($gradeOptions as $option)
                                            <option value="{{ $option['code'] }}" @selected(old('grade', $mark->grade) === $option['code'])>
                                                {{ $option['code'] }} - {{ $option['label'] }}
                                            </option>
                                        @endforeach
                                    </select>
                                </div>

                                <div class="rounded-md border border-indigo-200 bg-indigo-50 px-3 py-2 text-sm text-indigo-800">
                                    Current descriptor: <span class="font-semibold">{{ $gradeLabel ?? 'Not set' }}</span>
                                </div>
                            </div>
                        @else
                            <div class="grid grid-cols-1 gap-4 sm:grid-cols-2" x-data="{ totalMarks: @js(old('total_marks', $mark->total_marks)) }">
                                <div>
                                    <x-input-label for="obtained_marks" value="Obtained Marks" />
                                    <x-text-input
                                        id="obtained_marks"
                                        name="obtained_marks"
                                        type="number"
                                        min="0"
                                        ::max="totalMarks"
                                        class="mt-1 block min-h-11 w-full disabled:bg-gray-100"
                                        :value="old('obtained_marks', $mark->obtained_marks)"
                                        required
                                        :disabled="! ($lockState['can_edit'] ?? true)"
                                    />
                                </div>

                                <div>
                                    <x-input-label for="total_marks" value="Total Marks" />
                                    <x-text-input
                                        id="total_marks"
                                        name="total_marks"
                                        x-model="totalMarks"
                                        min="1"
                                        max="1000"
                                        required
                                        type="number"
                                        class="mt-1 block min-h-11 w-full read-only:bg-gray-100"
                                        :value="old('total_marks', $mark->total_marks)"
                                        :readonly="! ($lockState['can_edit'] ?? false) || ! ($mark->exam?->correctionsAreOpen() ?? false)"
                                    />
                                    <p class="mt-1 text-sm text-gray-500">Changes the total for this student entry. Use the assessment sheet to change the whole exam total.</p>
                                </div>
                            </div>
                        @endif

                        <div>
                            <x-input-label for="edit_reason" value="Edit Reason" />
                            <textarea
                                id="edit_reason"
                                name="edit_reason"
                                rows="3"
                                required
                                class="mt-1 block w-full rounded-md border-gray-300 text-sm shadow-sm focus:border-indigo-500 focus:ring-indigo-500 disabled:bg-gray-100"
                                placeholder="Reason for modifying this assessment entry"
                                @disabled(! ($lockState['can_edit'] ?? true))
                            >{{ old('edit_reason') }}</textarea>
                        </div>

                        <div class="flex flex-wrap gap-2">
                            <button type="submit" class="inline-flex min-h-11 items-center rounded-md bg-indigo-600 px-4 py-2 text-sm font-medium text-white hover:bg-indigo-700 disabled:cursor-not-allowed disabled:opacity-50" @disabled(! ($lockState['can_edit'] ?? true))>
                                Update Entry
                            </button>
                            <a href="{{ route('teacher.marks.entries.index') }}" class="inline-flex min-h-11 items-center rounded-md border border-gray-300 px-4 py-2 text-sm font-medium text-gray-700 hover:bg-gray-50">
                                Back
                            </a>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>
</x-app-layout>
