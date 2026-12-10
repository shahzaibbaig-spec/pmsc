<?php

namespace Tests\Unit;

use App\Models\KcatAttempt;
use App\Models\KcatScore;
use App\Services\Kcat\KcatStreamPredictionService;
use PHPUnit\Framework\TestCase;

class KcatStreamPredictionServiceTest extends TestCase
{
    private function recommendations(array $values): \Illuminate\Support\Collection
    {
        $scores = [];
        foreach (array_keys(KcatStreamPredictionService::STREAM_WEIGHTS['Pre-Medical']) as $i => $code) {
            if (! isset($values[$i])) {
                continue;
            }
            $scores[] = new KcatScore(['section_code' => $code, 'percentage' => $values[$i], 'total_marks' => 100]);
        }
        $attempt = (new KcatAttempt())->setRelation('scores', collect($scores));
        return (new KcatStreamPredictionService())->generateRecommendations($attempt);
    }

    public function test_balanced_scores_keep_named_streams_and_explain_all_ties(): void
    {
        $rows = $this->recommendations([80, 80, 80, 80]);
        $this->assertCount(3, $rows);
        $this->assertSame('Pre-Medical', $rows[0]['stream_name']);
        $this->assertNotContains('Multiple Pathways', $rows->pluck('stream_name'));
        $this->assertStringContainsString('No clear separation', $rows[0]['reasoning_summary']);
        $this->assertStringContainsString('Technical / Vocational', $rows[0]['reasoning_summary']);
        $this->assertStringContainsString('display order only', $rows[0]['reasoning_summary']);
    }

    public function test_engineering_can_lead_with_close_alternatives(): void
    {
        $rows = $this->recommendations([50, 90, 80, 90]);
        $this->assertSame('Pre-Engineering', $rows[0]['stream_name']);
        $this->assertSame(83.5, $rows[0]['match_score']);
        $this->assertStringContainsString('engineer', $rows[0]['reasoning_summary']);
        $this->assertStringContainsString('Close alternatives', $rows[0]['reasoning_summary']);
    }

    public function test_medical_can_be_the_sole_winner_and_lists_healthcare_careers(): void
    {
        $rows = $this->recommendations([80, 80, 90, 20]);
        $this->assertSame('Pre-Medical', $rows[0]['stream_name']);
        $this->assertGreaterThan($rows[1]['match_score'], $rows[0]['match_score']);
        $this->assertStringContainsString('Doctor, dentist, nurse', $rows[0]['reasoning_summary']);
        $this->assertStringContainsString('not a probability', $rows[0]['reasoning_summary']);
    }

    public function test_incomplete_assessment_does_not_generate_a_career_ranking(): void
    {
        $this->assertCount(0, $this->recommendations([90, 80, 70]));
    }

    public function test_all_zero_scores_are_exploratory_and_tied(): void
    {
        $rows = $this->recommendations([0, 0, 0, 0]);
        $this->assertSame('exploratory', $rows[0]['confidence_band']);
        $this->assertStringContainsString('No clear separation', $rows[0]['reasoning_summary']);
    }

    public function test_each_stream_has_a_complete_weighting_and_career_examples(): void
    {
        foreach (KcatStreamPredictionService::STREAM_WEIGHTS as $name => $weights) {
            $this->assertSame(100, array_sum($weights));
            $this->assertArrayHasKey($name, KcatStreamPredictionService::CAREERS);
        }
    }

    public function test_a_separated_result_is_still_provisional(): void
    {
        $rows = $this->recommendations([0, 0, 0, 100]);
        $this->assertSame('Technical / Vocational', $rows[0]['stream_name']);
        $this->assertStringContainsString('more than 5 points ahead', $rows[0]['reasoning_summary']);
        $this->assertStringContainsString('need counselor review', $rows[0]['reasoning_summary']);
    }

    public function test_score_band_boundaries(): void
    {
        $service = new KcatStreamPredictionService();
        foreach ([0 => 'exploratory', 54 => 'exploratory', 55 => 'moderate', 69 => 'moderate',
            70 => 'high', 84 => 'high', 85 => 'very_high', 100 => 'very_high'] as $score => $band) {
            $this->assertSame($band, $service->determineConfidenceBand($score));
        }
    }
}
