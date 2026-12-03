<?php

use App\Http\Controllers\AiLessonPlannerController;
use Illuminate\Support\Facades\Route;

// Load this file from routes/web.php to retain sessions and CSRF protection.
Route::middleware(['auth', 'role:Teacher,Principal', 'force-password-change'])->group(function () {
    Route::get('/ai-lesson-planner', [AiLessonPlannerController::class, 'show'])->name('ai.lesson-planner');
    Route::post('/ai-lesson-planner/generate', [AiLessonPlannerController::class, 'generate'])->middleware('throttle:10,1')->name('ai.lesson-planner.generate');
    Route::post('/ai-lesson-planner/generate-quiz', [AiLessonPlannerController::class, 'generateQuiz'])->middleware('throttle:10,1')->name('ai.lesson-planner.generate-quiz');
});
