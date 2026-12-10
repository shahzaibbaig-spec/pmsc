<?php

namespace App\Services\Kcat;

use App\Models\KcatAttempt;
use App\Models\KcatStreamRecommendation;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class KcatStreamPredictionService
{
    public const LOGIC_VERSION = '2.0';
    public const CLOSE_MARGIN = 5.0;
    // Provisional counseling weights, not a validated career prediction model.
    public const STREAM_WEIGHTS = [
        'Pre-Medical' => [
            'verbal_reasoning' => 30,
            'quantitative_reasoning' => 25,
            'non_verbal_reasoning' => 35,
            'spatial_reasoning' => 10,
        ],
        'Pre-Engineering' => [
            'verbal_reasoning' => 10,
            'quantitative_reasoning' => 35,
            'non_verbal_reasoning' => 25,
            'spatial_reasoning' => 30,
        ],
        'Computer Science' => [
            'verbal_reasoning' => 10,
            'quantitative_reasoning' => 35,
            'non_verbal_reasoning' => 35,
            'spatial_reasoning' => 20,
        ],
        'Commerce / Business' => [
            'verbal_reasoning' => 30,
            'quantitative_reasoning' => 35,
            'non_verbal_reasoning' => 20,
            'spatial_reasoning' => 15,
        ],
        'Law / Civil Services' => [
            'verbal_reasoning' => 45,
            'quantitative_reasoning' => 15,
            'non_verbal_reasoning' => 25,
            'spatial_reasoning' => 15,
        ],
        'Teaching / Humanities' => [
            'verbal_reasoning' => 45,
            'quantitative_reasoning' => 10,
            'non_verbal_reasoning' => 25,
            'spatial_reasoning' => 20,
        ],
        'Arts / Media' => [
            'verbal_reasoning' => 30,
            'quantitative_reasoning' => 10,
            'non_verbal_reasoning' => 35,
            'spatial_reasoning' => 25,
        ],
        'Technical / Vocational' => [
            'verbal_reasoning' => 10,
            'quantitative_reasoning' => 20,
            'non_verbal_reasoning' => 25,
            'spatial_reasoning' => 45,
        ],
    ];

    public const CAREERS = [
        'Pre-Medical' => 'Doctor, dentist, nurse, pharmacist, physiotherapist, medical laboratory professional',
        'Pre-Engineering' => 'Civil, mechanical, electrical or chemical engineer',
        'Computer Science' => 'Software engineer, data analyst, cybersecurity professional',
        'Commerce / Business' => 'Accountant, business manager, entrepreneur',
        'Law / Civil Services' => 'Lawyer, policy analyst, civil servant',
        'Teaching / Humanities' => 'Teacher, researcher, social worker',
        'Arts / Media' => 'Designer, journalist, animator',
        'Technical / Vocational' => 'Technician, electrician, skilled trades professional',
    ];

    public function generateRecommendations(KcatAttempt $attempt): Collection
    {
        $attempt->loadMissing('scores');
        $scores = $attempt->scores->keyBy('section_code');
        if (collect(array_keys(self::STREAM_WEIGHTS['Pre-Medical']))->contains(
            fn (string $code): bool => ! $scores->has($code) || (float) $scores->get($code)->total_marks <= 0
        )) {
            return collect();
        }
        $sectionScores = [
            'verbal_reasoning' => (float) ($scores->get('verbal_reasoning')?->percentage ?? 0),
            'quantitative_reasoning' => (float) ($scores->get('quantitative_reasoning')?->percentage ?? 0),
            'non_verbal_reasoning' => (float) ($scores->get('non_verbal_reasoning')?->percentage ?? 0),
            'spatial_reasoning' => (float) ($scores->get('spatial_reasoning')?->percentage ?? 0),
        ];

        $base = collect(self::STREAM_WEIGHTS)
            ->map(function (array $weights, string $stream) use ($sectionScores): array {
                $score = $this->calculateStreamScore($sectionScores, $weights);

                return [
                    'stream_name' => $stream,
                    'match_score' => $score,
                    'confidence_band' => $this->determineConfidenceBand($score),
                    'reasoning_summary' => $this->buildReasoningSummary($stream, $sectionScores, $score),
                ];
            })
            ->sortByDesc('match_score')
            ->values();

        $top = (float) $base->first()['match_score'];
        $close = $base->filter(fn (array $row): bool => $top - $row['match_score'] <= self::CLOSE_MARGIN);
        $uncertainty = $close->count() > 1
            ? 'Close alternatives (within 5 points): '.$close->pluck('stream_name')->implode(', ').'. No clear separation; tied ranks use configured display order only.'
            : 'The leading stream is more than 5 points ahead of the next alternative; confirm with subject performance and interests.';
        if ($top < 55) {
            $uncertainty .= ' Exploratory reasoning match: prioritize learning support and further assessment before choosing a stream.';
        }

        return $base->take(3)
            ->map(function (array $row, int $index) use ($uncertainty): array {
                $row['rank'] = $index + 1;
                $row['reasoning_summary'] .= ' '.($index === 0 ? $uncertainty.' ' : '')
                    .'Career examples: '.self::CAREERS[$row['stream_name']].'. '
                    .'Subject results, interests and entry requirements need counselor review. '
                    .'Match is a weighted reasoning score, not a probability of career success.';
                return $row;
            })
            ->values();
    }

    public function calculateStreamScore(array $sectionScores, array $weights): float
    {
        $weighted = 0.0;
        foreach ($weights as $sectionCode => $weight) {
            $weighted += ((float) ($sectionScores[$sectionCode] ?? 0)) * (((float) $weight) / 100);
        }

        return round($weighted, 2);
    }

    public function determineConfidenceBand(float $score): string
    {
        return match (true) {
            $score >= 85 => 'very_high',
            $score >= 70 => 'high',
            $score >= 55 => 'moderate',
            default => 'exploratory',
        };
    }

    public function buildReasoningSummary(string $stream, array $sectionScores, float $score): string
    {
        $ordered = collect($sectionScores)
            ->map(fn (float $value, string $key): float => $value * self::STREAM_WEIGHTS[$stream][$key] / 100)
            ->mapWithKeys(fn (float $value, string $key): array => [str_replace('_', ' ', $key) => $value])
            ->sortDesc();
        $strongest = (string) $ordered->keys()->first();
        $nextStrong = (string) ($ordered->keys()->get(1) ?? $strongest);

        return sprintf(
            '%s matched at %.2f%%, mainly supported by %s and %s performance.',
            $stream,
            $score,
            ucfirst($strongest),
            ucfirst($nextStrong)
        );
    }

    public function saveRecommendations(KcatAttempt $attempt, array $recommendations): void
    {
        DB::transaction(function () use ($attempt, $recommendations): void {
            KcatStreamRecommendation::query()
                ->where('kcat_attempt_id', $attempt->id)
                ->delete();

            $rows = collect($recommendations)
                ->take(3)
                ->map(function (array $recommendation) use ($attempt): array {
                    return [
                        'kcat_attempt_id' => $attempt->id,
                        'stream_name' => $recommendation['stream_name'],
                        'match_score' => (float) $recommendation['match_score'],
                        'confidence_band' => $recommendation['confidence_band'] ?? null,
                        'reasoning_summary' => $recommendation['reasoning_summary'] ?? null,
                        'rank' => (int) ($recommendation['rank'] ?? 1),
                        'created_at' => now(),
                        'updated_at' => now(),
                    ];
                })
                ->values()
                ->all();

            if ($rows !== []) {
                KcatStreamRecommendation::query()->insert($rows);
            }

            $primary = $rows[0] ?? null;
            $attempt->update([
                'recommended_stream' => $primary['stream_name'] ?? null,
                'recommendation_summary' => $primary['reasoning_summary'] ?? 'Insufficient evidence: all four reasoning sections must have scored questions. Complete the assessment before recommending a stream.',
            ]);
        });
    }
}
