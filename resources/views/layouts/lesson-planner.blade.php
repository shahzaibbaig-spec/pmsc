<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>AI Lesson Planner</title>
    <link rel="stylesheet" href="{{ asset('vendor/lesson-planner/planner.css') }}">
</head>
<body class="min-h-screen antialiased">
    <main class="mx-auto max-w-7xl p-4 sm:p-8">
        <a href="{{ route('dashboard') }}" class="hol-btn">Back to dashboard</a>
        @if (! config('services.gemini.api_key'))
            <p role="status">AI generation is not configured yet. Please ask your system administrator to configure the Gemini API key.</p>
        @endif
        @yield('content')
    </main>
</body>
</html>
