<?php

namespace App\Console\Commands;

use App\Models\KcatAttempt;
use App\Models\KcatStreamRecommendation;
use App\Services\Kcat\KcatStreamPredictionService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class RefreshKcatRecommendations extends Command
{
    protected $signature = 'kcat:refresh-recommendations {--apply : Persist after saving a private rollback snapshot}';

    protected $description = 'Preview or refresh completed KCAT recommendations without changing answers, scores, notes or overrides; export comparison and methodology PDF';

    public function handle(KcatStreamPredictionService $service): int
    {
        $directory = storage_path('app/private/kcat-review/'.now()->format('Ymd-His').'-'.bin2hex(random_bytes(3)));
        if (! mkdir($directory, 0700, true) && ! is_dir($directory)) {
            throw new \RuntimeException('Cannot create private review directory.');
        }
        $summary = ['version' => $service::LOGIC_VERSION, 'generated' => now()->timezone('Asia/Karachi')->format('d M Y H:i T'),
            'applied' => false, 'attempts' => 0, 'changed' => 0, 'overrides_preserved' => 0,
            'incomplete' => 0, 'close' => 0, 'before' => [], 'after' => [], 'available' => Schema::hasTable('kcat_attempts')];
        $comparison = [];
        if ($summary['available']) {
            DB::transaction(function () use ($service, $directory, &$summary, &$comparison): void {
                $attempts = KcatAttempt::query()->whereIn('status', ['submitted', 'reviewed'])
                    ->orderBy('id')->lockForUpdate()->get()->load(['scores', 'streamRecommendations']);
                $snapshot = ['logic_version' => $service::LOGIC_VERSION, 'created_at' => now()->toIso8601String(),
                    'database' => DB::connection()->getDatabaseName(), 'attempts' => $attempts->map(fn ($attempt) => [
                        'id' => $attempt->id, 'recommended_stream' => $attempt->recommended_stream,
                        'recommendation_summary' => $attempt->recommendation_summary,
                        'updated_at' => $attempt->getRawOriginal('updated_at'),
                        'recommendations' => $attempt->streamRecommendations->map->getAttributes()->all(),
                    ])->all()];
                if (file_put_contents($directory.'/rollback.json', json_encode($snapshot, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR)) === false) {
                    throw new \RuntimeException('Cannot write rollback snapshot. No updates applied.');
                }
                foreach ($attempts as $attempt) {
                    $rows = $service->generateRecommendations($attempt);
                    $old = $attempt->recommended_stream ?: '(none)';
                    $new = $rows->first()['stream_name'] ?? '(insufficient evidence)';
                    $summary['attempts']++;
                    $summary['before'][$old] = ($summary['before'][$old] ?? 0) + 1;
                    $summary['after'][$new] = ($summary['after'][$new] ?? 0) + 1;
                    $summary['changed'] += (int) ($old !== $new);
                    $summary['overrides_preserved'] += (int) (bool) $attempt->counselor_override_stream;
                    $summary['incomplete'] += (int) $rows->isEmpty();
                    $summary['close'] += (int) str_contains($rows->first()['reasoning_summary'] ?? '', 'No clear separation');
                    $comparison[] = ['attempt_id' => $attempt->id, 'student_id' => $attempt->student_id,
                        'before' => $old, 'after' => $new, 'override_preserved' => $attempt->counselor_override_stream,
                        'recommendations' => $rows->all()];
                    if ($this->option('apply')) {
                        $service->saveRecommendations($attempt, $rows->all());
                    }
                }
                // Fail before commit if the detailed comparison cannot be written.
                if (file_put_contents($directory.'/comparison.json', json_encode($comparison, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR)) === false) {
                    throw new \RuntimeException('Cannot write comparison. Updates rolled back.');
                }
            });
            $summary['applied'] = (bool) $this->option('apply');
        }
        file_put_contents($directory.'/summary.json', json_encode($summary, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR));
        $html = view('career-counselor.kcat.reports.methodology', ['summary' => $summary,
            'weights' => $service::STREAM_WEIGHTS, 'careers' => $service::CAREERS])->render();
        file_put_contents($directory.'/KCAT-Results-Logic.html', $html);
        $pdf = app('dompdf.wrapper')->loadHTML($html)->setPaper('a4');
        $pdf->save($directory.'/KCAT-Results-Logic.pdf');
        $this->line(json_encode($summary, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR));
        $this->info('Private review files: '.$directory);
        if (! $summary['available']) {
            $this->warn('This database has no KCAT tables. Methodology PDF created; no existing data was updated.');
        }
        return self::SUCCESS;
    }
}
