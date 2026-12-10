<x-app-layout>
    <x-slot name="header"><h2 class="text-xl font-semibold text-slate-900">KCAT Result</h2></x-slot>

    <div class="mx-auto max-w-5xl space-y-5 py-8">
        <section class="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm">
            <h3 class="text-lg font-semibold text-slate-900">{{ $attempt->test?->title }}</h3>
            <p class="mt-2 text-sm text-slate-600">Your KCAT has been submitted. Detailed interpretation will be reviewed by the Career Counselor.</p>
            <p class="mt-2 text-xs font-semibold uppercase tracking-wide text-blue-700">{{ $attempt->is_adaptive ? 'Adaptive Test' : 'Fixed Test' }}</p>
            @if ($attempt->recommended_stream)
                <p class="mt-1 text-sm text-slate-700">Suggested direction (provisional): <span class="font-semibold">{{ $attempt->counselor_override_stream ?: $attempt->recommended_stream }}</span></p>
            @endif
        </section>
        @if ($attempt->streamRecommendations->isEmpty())
            <p class="text-sm text-slate-700">{{ $attempt->recommendation_summary }}</p>
        @endif
        @if ($attempt->streamRecommendations->isNotEmpty())
            <section class="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm">
                <h3 class="font-semibold text-slate-900">Leading Stream and Alternatives</h3>
                <div class="mt-3 space-y-2">
                    @foreach ($attempt->streamRecommendations->take(3) as $recommendation)
                        <article class="rounded-xl border border-slate-200 p-4">
                            <p class="font-semibold text-slate-900">{{ $recommendation->rank === 1 ? 'Leading stream (provisional)' : 'Alternative '.$recommendation->rank }}: {{ $recommendation->stream_name }}</p>
                            <p class="text-sm text-slate-700">Reasoning match: {{ $recommendation->match_score }}%</p>
                            <p class="mt-2 text-sm text-slate-600">{{ $recommendation->reasoning_summary }}</p>
                        </article>
                    @endforeach
                </div>
            </section>
        @endif
        @if (in_array($attempt->latestReportNote?->visibility, ['student', 'student_parent'], true))
            <section class="rounded-2xl border border-blue-100 bg-white p-6 shadow-sm">
                <p class="text-xs font-semibold uppercase text-blue-700">Visible Summary</p>
                <p class="mt-2 whitespace-pre-line text-sm text-slate-700">{{ $attempt->latestReportNote?->parent_summary ?? $attempt->recommendation_summary }}</p>
            </section>
        @endif
    </div>
</x-app-layout>
