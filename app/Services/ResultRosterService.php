<?php

namespace App\Services;

use App\Models\Student;
use App\Models\StudentClassHistory;
use Illuminate\Support\Collection;

class ResultRosterService
{
    public function students(int $classId, string $session): Collection
    {
        $today = now('Asia/Karachi');
        $start = $today->month >= 7 ? $today->year : $today->year - 1;
        $query = Student::query();
        if ($session === $start.'-'.($start + 1)) {
            // Current entry screens use the active student register, not promotion snapshots.
            $query->where('class_id', $classId)->where('status', 'active');
        } else {
            $query->where(function ($query) use ($classId, $session) {
                $query->whereIn('id', StudentClassHistory::query()->where('class_id', $classId)
                    ->where('session', $session)->select('student_id'))
                    ->orWhere(function ($fallback) use ($classId, $session) {
                        $fallback->where('class_id', $classId)->where('status', 'active')
                            ->whereNotIn('id', StudentClassHistory::query()->where('session', $session)->select('student_id'));
                    });
            });
        }

        return $query->orderBy('name')->orderBy('student_id')->get(['id', 'name', 'student_id']);
    }
}
