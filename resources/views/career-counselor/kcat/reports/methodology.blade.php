<!doctype html>
<html><head><meta charset="utf-8"><title>KCAT Results: Logic and Review</title>
<style>
@page { margin: 32px 38px; } body { font-family: DejaVu Sans, sans-serif; font-size: 10px; color: #172d46; line-height: 1.5; }
h1 { font-size: 24px; color: #163e6e; margin-bottom: 4px; } h2 { font-size: 15px; color: #163e6e; margin-top: 18px; }
table { width: 100%; border-collapse: collapse; margin: 12px 0; } td, th { border: 1px solid #d1dce7; padding: 6px; text-align: left; } th { background: #eaf1f8; }
.notice { background: #eef4fa; padding: 12px; border-left: 3px solid #275b91; } .page { page-break-before: always; } .muted { color: #51677e; }
</style></head><body>
<p class="muted">KORT SCHOOL | COUNSELING METHODOLOGY | VERSION {{ $summary['version'] }}</p>
<h1>Understanding KCAT Results</h1>
<p>Prepared {{ $summary['generated'] }}. This document explains the implemented rules and the status of the existing-data review.</p>
<div class="notice">KCAT suggests subjects and careers to explore. It measures reasoning performance, not medical knowledge, engineering competence, admission eligibility or the probability of career success. Rankings remain provisional.</div>
<h2>1. From answers to section scores</h2>
<p>Each correct answer earns the question's marks; incorrect answers earn zero. Section percentage = earned marks / available marks x 100. Fixed tests include all currently active, non-retired questions in the section, including unanswered questions in the denominator. Adaptive scoring uses the questions recorded in the attempt's answers. Overall percentage uses total earned marks divided by total available marks, rather than averaging section percentages.</p>
<p>The four sections are verbal, quantitative, non-verbal and spatial reasoning. Difficulty determines adaptive question selection; it does not independently adjust the score. Different adaptive question sets are not psychometrically equated. The refresh preserves existing scores and does not regrade old answers against a potentially changed question bank.</p>
<h2>2. Weighted stream calculation</h2>
<p>Stream match = (verbal x V + quantitative x Q + non-verbal x N + spatial x S) / 100. Each row totals 100. Values below are percentage weights.</p>
<table><thead><tr><th>Stream</th><th>V</th><th>Q</th><th>N</th><th>S</th></tr></thead><tbody>
@foreach ($weights as $name => $row)<tr><td>{{ $name }}</td>@foreach ($row as $weight)<td>{{ $weight }}</td>@endforeach</tr>@endforeach
</tbody></table>
<p>Example: V=50, Q=90, N=80, S=90 gives Pre-Engineering 5 + 31.5 + 20 + 27 = 83.5%. This remains a named leading stream even if other streams are close.</p>
<h2>3. Medical weighting revision</h2>
<p>The previous medical weights were 25/25/25/25, exactly the average of the engineering and humanities rows. Medical could never score above both. The revised 30/25/35/10 row removes that structural barrier. It provisionally emphasizes verbal and non-verbal reasoning and reduces spatial dependence. These are transparent school counseling rules, not weights derived from a validated medical-career study. They need school review and outcome validation.</p>
<p>Example: V=80, Q=80, N=90, S=20 gives Pre-Medical 77.5%, Commerce 73% and Law 73.5%. Medical can lead; the alternatives remain close. No student is assigned a career merely to improve the distribution.</p>
<div class="page"></div>
<h2>4. Ranking, close alternatives and score bands</h2>
<p>All eight named streams are calculated and sorted by match, rounded to two decimals. The top three are saved. Every stream within five percentage points of first place is named in the leading summary, including those outside the three cards. If two or more qualify, the report states that there is no clear separation. Exact ties use the table's display order only; first position is not evidence of superiority. “Multiple Pathways” is no longer inserted as a stream.</p>
<p>Score bands: 85 or above = very high; 70 to below 85 = high; 55 to below 70 = moderate; below 55 = exploratory. These labels describe score levels, not certainty about a career. A high score with a tie remains uncertain. If any of the four required sections is absent or has no scored questions, no stream ranking is generated.</p>
<p>Overall performance bands remain: 90+ exceptional, 75+ strong, 60+ above average, 45+ average, below 45 needs support. These are configured thresholds, not age-normalized population rankings.</p>
<h2>5. Subject performance and interests</h2>
<p>Counselor and principal reports show the latest eligible recorded exam mark per science/mathematics subject in the attempt's session, available by submission. Each mark includes its date. General Science does not substitute for separate Biology or Chemistry evidence. Null, invalid or zero-denominator marks are excluded. Records updated after submission are excluded because their earlier values cannot be reconstructed.</p>
<p>Career-profile interests, preferred subjects and goals are shown when a same-session profile last updated by submission is available. Missing records are explicitly marked as unverified. They contribute no numerical penalty or bonus. Free-text keywords are not treated as measured career preferences.</p>
<p>Medical review: check Biology and Chemistry performance, interest in healthcare, current course-specific entry requirements and the student's own preferences. Engineering review: check Mathematics and Physics performance and technical interests. A counselor may record an explained override; existing overrides and notes are preserved.</p>
<h2>6. Career examples</h2>
<table><thead><tr><th>Stream</th><th>Examples for exploration</th></tr></thead><tbody>
@foreach ($careers as $name => $examples)<tr><td>{{ $name }}</td><td>{{ $examples }}</td></tr>@endforeach
</tbody></table>
<p>Examples have distinct qualifications and entry routes. They are discussion prompts, not guarantees of admission, licensing or suitability.</p>
<div class="page"></div>
<h2>7. Existing-data review</h2>
<div class="notice">
@if (! $summary['available'])
The configured local database has no KCAT tables. No existing student results were recalculated here. Run the included refresh command against the confirmed KORT database to produce an actual comparison and an updated copy of this PDF.
@else
{{ $summary['applied'] ? 'Applied to completed attempts in this database.' : 'Preview only: saved results have not been changed.' }}
@endif
</div>
@if ($summary['available'])
<table><tbody>
<tr><th>Completed attempts reviewed</th><td>{{ $summary['attempts'] }}</td></tr>
<tr><th>Leading labels changed</th><td>{{ $summary['changed'] }}</td></tr>
<tr><th>Close or tied results</th><td>{{ $summary['close'] }}</td></tr>
<tr><th>Incomplete scoring evidence</th><td>{{ $summary['incomplete'] }}</td></tr>
<tr><th>Counselor overrides preserved</th><td>{{ $summary['overrides_preserved'] }}</td></tr>
</tbody></table>
<table><thead><tr><th>Leading stream</th><th>Before</th><th>After / proposed</th></tr></thead><tbody>
@foreach (array_unique(array_merge(array_keys($summary['before']), array_keys($summary['after']))) as $name)
<tr><td>{{ $name }}</td><td>{{ $summary['before'][$name] ?? 0 }}</td><td>{{ $summary['after'][$name] ?? 0 }}</td></tr>
@endforeach
</tbody></table>
<p>Counts concern algorithmic leading labels, before counselor overrides. They are not proof of improved predictive validity. Close results still require a conversation with the student.</p>
@else
<p>Attempt counts, stream distributions, changed recommendations and preserved overrides are unavailable until the KORT dataset is connected. No live-data outcome is claimed in this edition.</p>
@endif
<h2>8. Recalculation and audit procedure</h2>
<p>Command: php artisan kcat:refresh-recommendations previews completed (submitted/reviewed) attempts. Add --apply to save. In-progress attempts and question banks are untouched. Future completed tests use the new logic automatically. No schema migration is required.</p>
<p>Before applying, the command saves a private rollback snapshot of recommendation fields and rows. It updates the named top-three recommendations and interpretation summaries in a transaction. Answers, scores, notes and counselor overrides are preserved. It writes a per-attempt comparison, aggregate summary, this PDF and an HTML copy under private application storage. Preview the comparison and retain the snapshot for rollback. Attached historical narrative notes are retained as originally written.</p>
<h2>9. Validation and limits</h2>
<p>Automated checks cover named results for ties, engineering and medical leading profiles, missing sections, zero scores, complete weights, score boundaries, preservation of overrides and scoring data during refresh, and evidence selection. Report rendering is checked separately. Operational checks do not validate the assessment as a career-selection instrument. Review question quality, age appropriateness, adaptive scoring comparability and actual outcomes before making high-stakes decisions.</p>
</body></html>
