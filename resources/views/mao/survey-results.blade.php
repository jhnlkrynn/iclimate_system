{{-- SQA 2026-12-04 (TC-SRV-009): farmers' survey answers for MAO Staff, read-only (Mao\SurveyResultsController). --}}
@php $avg = fn (?float $v): string => $v === null ? '—' : number_format($v, 1).' / 5'; @endphp
<x-app-layout>
    <x-slot:title>Farmer Survey Results</x-slot:title>
    <div class="mfd itd itp" data-mao-survey-results>
        <x-shared.page-header
            kicker="Municipal Agriculture Office"
            title="Farmer Survey Results"
            :lede="'What farmers answered in the short survey (1 = not at all, 5 = very much), last '.$windowDays.' days'
                .($isFiltered ? ', farmers in your assigned barangays: '.implode(', ', $scopedBarangays ?? []) : ', all of Lian').'.'" />

        <section class="mfd-card p-0 mb-3" aria-label="Average answers per subject">
            @if ($all['total'] === 0)
                <div class="p-4 text-muted">No farmer has answered the survey in the last {{ $windowDays }} days{{ $isFiltered ? ' in your assigned barangays' : '' }}.</div>
            @else
                <div class="table-responsive">
                    <table class="table align-middle mb-0">
                        <thead>
                            <tr>
                                <th>Subject</th>
                                <th class="text-end">Answers</th>
                                <th class="text-end">Useful</th>
                                <th class="text-end">Correct</th>
                                <th class="text-end">Helped decide</th>
                                <th class="text-end">Positive</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($subjects as $key => $s)
                                <tr data-survey-subject="{{ $key }}">
                                    <td>{{ $s['label'] }}</td>
                                    <td class="text-end">{{ number_format($s['total']) }}</td>
                                    <td class="text-end">{{ $avg($s['useful']) }}</td>
                                    <td class="text-end">{{ $avg($s['accurate']) }}</td>
                                    <td class="text-end">{{ $avg($s['helpful']) }}</td>
                                    <td class="text-end">{{ $s['positive_percent'] === null ? '—' : $s['positive_percent'].'%' }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                        <tfoot>
                            <tr class="fw-bold">
                                <td>All subjects</td>
                                <td class="text-end">{{ number_format($all['total']) }}</td>
                                <td class="text-end">{{ $avg($all['useful']) }}</td>
                                <td class="text-end">{{ $avg($all['accurate']) }}</td>
                                <td class="text-end">{{ $avg($all['helpful']) }}</td>
                                <td class="text-end">{{ $all['positive_percent'] === null ? '—' : $all['positive_percent'].'%' }}</td>
                            </tr>
                        </tfoot>
                    </table>
                </div>
            @endif
        </section>

        <section class="mfd-card p-0" aria-label="Farmer comments">
            <h2 class="h6 p-3 mb-0 border-bottom">Comments</h2>
            @if (! $comments || $comments->isEmpty())
                <div class="p-4 text-muted">No written comments yet.</div>
            @else
                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0">
                        <thead><tr><th>Date</th><th>Farmer</th><th>Barangay</th><th>Subject</th><th>Comment</th></tr></thead>
                        <tbody>
                            @foreach ($comments as $c)
                                <tr>
                                    <td class="text-nowrap small text-muted">{{ $c->created_at?->timezone(\App\Support\BusinessClock::timezone())->format('M j, Y g:i A') }}</td>
                                    <td>{{ $c->user?->name ?? 'Unknown' }}</td>
                                    <td>{{ $c->barangay ?: '—' }}</td>
                                    <td>{{ __('farmer.survey.subjects.'.$c->subject) }}</td>
                                    <td>{{ $c->comment }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                @if ($comments->hasPages())
                    <div class="p-3 border-top">{{ $comments->links() }}</div>
                @endif
            @endif
        </section>
    </div>
</x-app-layout>
