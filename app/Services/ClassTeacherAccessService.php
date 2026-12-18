<?php

namespace App\Services;

use App\Models\SchoolClass;
use App\Models\TeacherAssignment;
use Illuminate\Support\Collection;

class ClassTeacherAccessService
{
    public function classes(int $teacherId, string $session): Collection
    {
        return SchoolClass::query()->where(function ($query) use ($teacherId, $session) {
            $query->whereIn('id', TeacherAssignment::query()->select('class_id')
                ->where('teacher_id', $teacherId)->where('session', $session)->where('is_class_teacher', true))
                ->orWhere(function ($legacy) use ($teacherId) {
                    // Use the legacy field only for classes without any class-teacher history.
                    // A stale field must not restore a deleted or replaced assignment.
                    $legacy->where('class_teacher_id', $teacherId)->whereNotIn('id',
                        TeacherAssignment::withTrashed()->select('class_id')->where('is_class_teacher', true));
                });
        })->orderBy('name')->orderBy('section')->get(['id', 'name', 'section']);
    }
}
