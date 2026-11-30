<x-app-layout>
    <x-slot name="header"><h2 class="text-xl font-semibold">Review subject assignments</h2></x-slot>
    <div class="mx-auto max-w-3xl space-y-4 p-4 sm:p-6">
        <p>The following subjects already have teachers in {{ $payload['session'] }}. Do you want to remove these assignments from the previous teachers and assign them to the selected teacher?</p>
        <ul class="space-y-2">
            @foreach ($result['conflicts'] as $assignment)
                <li class="rounded-lg border bg-white p-3"><strong>{{ $assignment->subject?->name }}</strong> — {{ trim($assignment->classRoom?->name.' '.$assignment->classRoom?->section) }}<br>Currently assigned to {{ $assignment->teacher?->user?->name ?? 'Unknown teacher' }}</li>
            @endforeach
        </ul>
        <p class="text-sm text-slate-600">Only the listed subject assignments will be transferred. Class teacher duties and previous marks remain unchanged.</p>
        <form method="POST" action="{{ route('principal.teacher-assignments.teacher.subjects', $teacherId) }}" class="flex flex-wrap gap-3">
            @csrf
            @if (! empty($payload['class_teacher_class_id']))
                <input type="hidden" name="class_teacher_class_id" value="{{ $payload['class_teacher_class_id'] }}">
            @endif
            @foreach (['session', 'operation'] as $field)<input type="hidden" name="{{ $field }}" value="{{ $payload[$field] }}">@endforeach
            @foreach (['class_ids', 'subject_ids'] as $field)
                @foreach ($payload[$field] as $id)<input type="hidden" name="{{ $field }}[]" value="{{ $id }}">@endforeach
            @endforeach
            <input type="hidden" name="review_token" value="{{ $token }}">
            <button name="decision" value="transfer" class="min-h-11 rounded bg-slate-900 px-4 py-2 text-white">Yes, transfer to this teacher</button>
            <button name="decision" value="keep" class="min-h-11 rounded border bg-white px-4 py-2">No, keep previous teachers too</button>
            <a href="{{ route('principal.teacher-assignments.index', ['session' => $payload['session'], 'focus_teacher' => $teacherId]) }}" class="inline-flex min-h-11 items-center px-4 py-2 underline">Cancel</a>
        </form>
    </div>
</x-app-layout>
