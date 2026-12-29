{{-- Inline styles: the panel ships no custom theme, so arbitrary Tailwind classes would not exist. --}}
<div style="display:flex; flex-direction:column; gap:1rem; font-size:.875rem; line-height:1.4">
    <div style="display:flex; flex-wrap:wrap; gap:.5rem; align-items:center">
        <x-filament::badge :color="$listing->score >= 75 ? 'success' : ($listing->score >= 60 ? 'info' : ($listing->score >= 40 ? 'warning' : 'danger'))">
            Score {{ $listing->score }}
        </x-filament::badge>
        <x-filament::badge :color="$listing->bu_flag->getColor()">BU: {{ $listing->bu_flag->getLabel() }}</x-filament::badge>
        @if ($listing->closing_on)
            <x-filament::badge color="gray">Closes {{ $listing->closing_on->format('j M Y') }}</x-filament::badge>
        @endif
        @if ($listing->salary_min)
            <x-filament::badge color="gray">£{{ number_format($listing->salary_min) }}@if ($listing->salary_max && $listing->salary_max != $listing->salary_min)–£{{ number_format($listing->salary_max) }}@endif</x-filament::badge>
        @endif
    </div>

    <div>
        @if ($listing->cv_match !== null)
            Score = average of role rules <strong>{{ $listing->rules_score }}</strong> and CV match <strong>{{ $listing->cv_match }}%</strong>@if ($listing->score < (int) round(($listing->rules_score + $listing->cv_match) / 2)), capped because it is not a finance role @endif.
            <br>Compared with {{ $listing->hasOwnCv() ? ($listing->cv_file_name ?: 'the CV you uploaded') : 'your CV profile' }}.
        @elseif ($listing->hasOwnCv() && blank($listing->cv_text))
            <strong>No text could be read from {{ $listing->cv_file_name ?: 'the CV you uploaded' }}</strong>, so the score is from the role rules only. A scanned CV is a picture: upload a PDF or .docx saved from Word or Google Docs.
        @else
            Score is from the role rules only. A CV match needs a CV (uploaded for this job, or in your CV profile) and an advert that names at least {{ \App\Services\Cv\CvMatch::MIN_SKILLS }} skills.
        @endif
    </div>

    @if ($listing->cv_match !== null)
        @foreach (['In your CV' => ['success', $listing->cv_matched], 'Not in your CV' => ['danger', $listing->cv_missing]] as $label => [$color, $skills])
            <div>
                <div style="font-weight:600; margin-bottom:.35rem">{{ $label }}</div>
                <div style="display:flex; flex-wrap:wrap; gap:.35rem">
                    @forelse ($skills ?? [] as $skill)
                        <x-filament::badge :color="$color">{{ $skill }}</x-filament::badge>
                    @empty
                        <span style="opacity:.6">None</span>
                    @endforelse
                </div>
            </div>
        @endforeach
    @endif

    <div>
        <div style="font-weight:600; margin-bottom:.25rem">Role rules (start at 40)</div>
        @foreach ($listing->reasons ?? [] as $reason)
            <div style="display:flex; gap:.5rem">
                <span style="width:2.5rem; flex-shrink:0; text-align:right; font-family:monospace; color: {{ $reason['points'] > 0 ? '#16a34a' : ($reason['points'] < 0 ? '#dc2626' : '#9ca3af') }}">{{ $reason['points'] > 0 ? '+'.$reason['points'] : ($reason['points'] < 0 ? $reason['points'] : '·') }}</span>
                <span>{{ $reason['text'] }}</span>
            </div>
        @endforeach
    </div>

    @if ($listing->start_text || $listing->duration_text || $listing->visa_text)
        <div style="display:grid; grid-template-columns:repeat(3, 1fr); gap:.5rem">
            <div><div style="opacity:.6">Start</div>{{ $listing->start_text ?? '—' }}</div>
            <div><div style="opacity:.6">Length</div>{{ $listing->duration_text ?? '—' }}</div>
            <div><div style="opacity:.6">Visa wording</div>{{ $listing->visa_text ?? '—' }}</div>
        </div>
    @endif

    <div>
        <div style="font-weight:600; margin-bottom:.25rem">Advert</div>
        <div style="white-space:pre-line; opacity:.85">{{ \Illuminate\Support\Str::limit(trim(html_entity_decode(strip_tags(str_replace(['<br>', '<br/>', '<br />', '</p>', '</li>'], "\n", (string) $listing->description)))), 6000) }}</div>
    </div>
</div>
