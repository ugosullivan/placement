{{-- Inline styles: the panel ships no custom theme, so arbitrary Tailwind classes would not exist. --}}
<div style="display:flex; flex-direction:column; gap:1rem; font-size:.875rem; line-height:1.4">
    <div style="display:flex; flex-wrap:wrap; gap:.5rem; align-items:center">
        <x-filament::badge :color="$listing->score >= 75 ? 'success' : ($listing->score >= 60 ? 'info' : ($listing->score >= 40 ? 'warning' : 'danger'))">
            Score {{ $listing->score }}
        </x-filament::badge>
        <x-filament::badge :color="$listing->bu_flag->getColor()">BU: {{ $listing->bu_flag->getLabel() }}</x-filament::badge>
        @if ($listing->is_sponsor)
            <x-filament::badge color="gray">Licensed sponsor</x-filament::badge>
        @endif
        @if ($listing->closing_on)
            <x-filament::badge color="gray">Closes {{ $listing->closing_on->format('j M Y') }}</x-filament::badge>
        @endif
        @if ($listing->salary_min)
            <x-filament::badge color="gray">£{{ number_format($listing->salary_min) }}@if ($listing->salary_max && $listing->salary_max != $listing->salary_min)–£{{ number_format($listing->salary_max) }}@endif</x-filament::badge>
        @endif
    </div>

    <div>
        <div style="font-weight:600; margin-bottom:.25rem">Why this score</div>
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
