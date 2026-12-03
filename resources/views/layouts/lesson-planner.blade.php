<x-app-layout>
    <x-slot name="header">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div>
                <h1 class="text-xl font-semibold text-slate-900">AI Lesson Planner</h1>
                <p class="mt-1 text-sm text-slate-500">Prepare lessons, projects and quizzes for your classroom.</p>
            </div>
            <a href="{{ route('dashboard') }}" class="inline-flex items-center rounded-lg border border-slate-200 bg-white px-4 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50">Back to dashboard</a>
        </div>
    </x-slot>

    <link rel="stylesheet" href="{{ asset('vendor/lesson-planner/planner-ui.css') }}?v=2">
    <div class="lesson-planner">
        @if (! config('services.gemini.api_key'))
            <p role="status" class="planner-notice">AI generation is not configured yet. Please ask your system administrator to configure the Gemini API key.</p>
        @endif
        @yield('content')
    </div>
</x-app-layout>
