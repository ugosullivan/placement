{{-- Inline styles: the panel ships no custom theme. --}}
<div style="display:flex; flex-direction:column; gap:1rem; font-size:.875rem">
    <div>
        Your CV covers <strong>{{ $report['coverage'] ?? 0 }}%</strong> of the advert's keywords.
        Add the missing ones to your CV profile where they are true for you, then rebuild the CV.
    </div>
    <div>
        <div style="font-weight:600; margin-bottom:.35rem">Missing</div>
        <div style="display:flex; flex-wrap:wrap; gap:.35rem">
            @forelse ($report['missing'] ?? [] as $word)
                <x-filament::badge color="danger">{{ $word }}</x-filament::badge>
            @empty
                <span style="opacity:.6">None</span>
            @endforelse
        </div>
    </div>
    <div>
        <div style="font-weight:600; margin-bottom:.35rem">Covered</div>
        <div style="display:flex; flex-wrap:wrap; gap:.35rem">
            @forelse ($report['matched'] ?? [] as $word)
                <x-filament::badge color="success">{{ $word }}</x-filament::badge>
            @empty
                <span style="opacity:.6">None</span>
            @endforelse
        </div>
    </div>
</div>
