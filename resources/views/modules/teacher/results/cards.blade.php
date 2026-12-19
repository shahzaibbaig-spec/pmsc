<x-app-layout>
    <x-slot name="header">
        <h2 class="text-xl font-semibold text-slate-900">My Class Result Cards</h2>
        <p class="mt-1 text-sm text-slate-500">Generate complete result cards with all subjects for your assigned class.</p>
    </x-slot>

    <div class="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm">
        @if($classes->isEmpty())
            <p class="mb-4 text-sm text-slate-600">No class teacher assignment found for this session. Ask the principal to check your class teacher assignment.</p>
        @endif
        @if($errors->any())
            <p class="mb-4 text-sm text-rose-700">{{ $errors->first() }}</p>
        @endif
        <form method="GET" action="{{ route('teacher.results.cards') }}" class="space-y-5">
            <div class="grid gap-4 md:grid-cols-3">
                <div>
                    <label for="card_session" class="block text-sm font-medium text-slate-700">Exam session</label>
                    <select id="card_session" name="session" onchange="this.form.elements.class_id.value = ''; this.form.submit()" class="mt-1 w-full rounded-lg border-slate-300">
                        @foreach($sessions as $session)
                            <option value="{{ $session }}" @selected($filters['session'] === $session)>{{ $session }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label for="card_class" class="block text-sm font-medium text-slate-700">Class</label>
                    <select id="card_class" name="class_id" onchange="this.form.submit()" class="mt-1 w-full rounded-lg border-slate-300">
                        @if($classes->isEmpty())<option value="">No assigned class</option>@endif
                        @foreach($classes as $classRoom)
                            <option value="{{ $classRoom->id }}" @selected($filters['class_id'] === $classRoom->id)>{{ trim($classRoom->name.' '.($classRoom->section ?? '')) }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label for="card_exam_type" class="block text-sm font-medium text-slate-700">Exam type</label>
                    <select id="card_exam_type" name="exam_type" onchange="this.form.submit()" class="mt-1 w-full rounded-lg border-slate-300">
                        @foreach($examTypes as $type)
                            <option value="{{ $type['value'] }}" @selected($filters['exam_type'] === $type['value'])>{{ $type['label'] }}</option>
                        @endforeach
                    </select>
                </div>
            </div>
            @if(in_array($filters['exam_type'], ['class_test', 'bimonthly_test'], true))
                <div>
                    <label for="card_scope" class="block text-sm font-medium text-slate-700">Exam scope</label>
                    <select id="card_scope" name="exam_label" class="mt-1 w-full rounded-lg border-slate-300" required>
                        <option value="">Select exam scope</option>
                        @foreach($scopes as $scope)
                            <option value="{{ $scope }}" @selected($filters['exam_label'] === $scope)>{{ $scope }}</option>
                        @endforeach
                    </select>
                </div>
            @endif
            <p class="text-sm text-slate-500">The PDF includes active students with saved marks for the selected exam. Open it to print or download the cards.</p>
            <button type="submit" formaction="{{ route('teacher.results.cards.pdf') }}" formtarget="_blank"
                @disabled($classes->isEmpty())
                class="rounded-lg bg-indigo-600 px-5 py-3 text-sm font-semibold text-white hover:bg-indigo-700 disabled:cursor-not-allowed disabled:opacity-50">
                Generate All Class Result Cards
            </button>
        </form>
    </div>
</x-app-layout>
