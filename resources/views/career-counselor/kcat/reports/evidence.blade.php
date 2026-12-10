<section class="card rounded-2xl border border-slate-200 bg-white p-6 text-sm">
    <h3>Supporting subject performance and interests</h3>
    <p>{{ $report['evidence']['guidance'] }}</p>
    @forelse ($report['evidence']['subjects'] as $subject)
        <p>{{ $subject['subject'] }}: {{ $subject['percentage'] }}% ({{ $subject['date'] }}; latest recorded exam at submission)</p>
    @empty
        <p>No eligible science or mathematics marks available at submission in this session. Counselor verification needed.</p>
    @endforelse
    <p>Recorded interests: {{ $report['evidence']['interests'] }}</p>
    <p>Preferred subjects: {{ $report['evidence']['preferred_subjects'] }}</p>
    <p>Career goals: {{ $report['evidence']['career_goals'] }}</p>
</section>
