<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<title>{{ $cv['name'] }} – CV</title>
<style>
    @page { margin: 16mm 16mm 14mm; }
    body { font-family: DejaVu Sans, sans-serif; font-size: 9.6pt; line-height: 1.38; color: #1d2433; }
    h1 { font-size: 19pt; margin: 0 0 2pt; letter-spacing: .3pt; }
    .contact { color: #4a5468; font-size: 8.8pt; margin-bottom: 8pt; }
    h2 { font-size: 10pt; text-transform: uppercase; letter-spacing: 1pt; color: #8a5a00; border-bottom: .8pt solid #d9b25c; padding-bottom: 1.5pt; margin: 10pt 0 5pt; }
    .entry { margin-bottom: 6pt; page-break-inside: avoid; }
    table.head { width: 100%; border-collapse: collapse; }
    table.head td { padding: 0; vertical-align: top; }
    .title { font-weight: bold; }
    .org { color: #4a5468; }
    .period { text-align: right; white-space: nowrap; color: #4a5468; font-size: 8.8pt; }
    ul { margin: 2pt 0 0 0; padding-left: 12pt; }
    li { margin-bottom: 1.2pt; }
    .skills td { padding: 1pt 8pt 1pt 0; vertical-align: top; }
    .skills td.cat { font-weight: bold; white-space: nowrap; }
</style>
</head>
<body>
    <h1>{{ $cv['name'] }}</h1>
    <div class="contact">
        {{ collect([$cv['location'] ?? null, $cv['email'] ?? null, $cv['phone'] ?? null])->concat($cv['links'] ?? [])->filter()->implode('  ·  ') }}
    </div>

    @foreach ($sections as $section => $entries)
        @continue(empty($entries))
        <h2>{{ \App\Enums\ProfileSection::from($section)->getLabel() }}</h2>

        @if ($section === 'skill')
            <table class="skills">
                @foreach ($entries as $entry)
                    <tr>
                        <td class="cat">{{ $entry['item']->title }}</td>
                        <td>{{ implode(', ', $entry['bullets']) }}</td>
                    </tr>
                @endforeach
            </table>
        @else
            @foreach ($entries as $entry)
                <div class="entry">
                    <table class="head">
                        <tr>
                            <td>
                                <span class="title">{{ $entry['item']->title }}</span>
                                @if ($entry['item']->organisation)<span class="org"> · {{ $entry['item']->organisation }}</span>@endif{{-- no gap before the comma --}}@if ($entry['item']->location)<span class="org">, {{ $entry['item']->location }}</span>@endif
                            </td>
                            <td class="period">{{ $entry['item']->period }}</td>
                        </tr>
                    </table>
                    @if (! empty($entry['bullets']))
                        <ul>
                            @foreach ($entry['bullets'] as $bullet)
                                <li>{{ $bullet }}</li>
                            @endforeach
                        </ul>
                    @endif
                </div>
            @endforeach
        @endif
    @endforeach
</body>
</html>
