<?php

namespace App\Services\Kcat;

use App\Models\CareerProfile;
use App\Models\KcatAttempt;
use App\Models\Mark;

class KcatSupportingEvidenceService
{
    public function forAttempt(KcatAttempt $attempt): array
    {
        // Keep historical reports grounded in evidence available when submitted.
        $cutoff = $attempt->submitted_at ?? now();
        $profile = CareerProfile::query()->where('student_id', $attempt->student_id)
            ->where('session', $attempt->session)->where('updated_at', '<=', $cutoff)
            ->latest('updated_at')->first();
        $marks = Mark::query()->where('student_id', $attempt->student_id)
            ->where('session', $attempt->session)->where('updated_at', '<=', $cutoff)
            ->whereNotNull('obtained_marks')->where('total_marks', '>', 0)
            ->whereHas('exam', fn ($query) => $query->whereDate('exam_date', '<=', $cutoff->toDateString()))
            ->with('exam.subject')->get()
            ->filter(fn (Mark $mark): bool => $mark->obtained_marks >= 0 && $mark->obtained_marks <= $mark->total_marks)
            ->sortByDesc(fn (Mark $mark): string => ($mark->exam?->exam_date?->format('Y-m-d') ?? '').sprintf('%012d', $mark->id))
            ->unique(fn (Mark $mark) => $mark->exam?->subject_id);

        $subjects = [];
        foreach ($marks as $mark) {
            $name = $mark->exam?->subject?->name ?? '';
            if (! preg_match('/biology|chemistry|physics|mathematics|^maths?$|science/i', $name)) {
                continue;
            }
            $subjects[] = [
                'subject' => $name,
                'percentage' => round($mark->obtained_marks / $mark->total_marks * 100, 2),
                'date' => $mark->exam->exam_date->format('d M Y'),
            ];
        }

        return [
            'subjects' => $subjects,
            'interests' => $profile?->interests ?: 'No recorded interests available at submission.',
            'preferred_subjects' => $profile?->preferred_subjects ?: 'Not recorded at submission.',
            'career_goals' => $profile?->career_goals ?: 'Not recorded at submission.',
            'guidance' => 'Medical pathways require review of Biology and Chemistry performance and interest in healthcare. Engineering requires review of Mathematics and Physics performance and technical interests. General Science is not evidence of separate Biology or Chemistry attainment. Missing records mean unverified evidence, not low ability. These records do not change the KCAT ranking.',
        ];
    }
}
