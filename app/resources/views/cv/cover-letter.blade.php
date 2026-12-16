<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<title>{{ $cv['name'] }} – Cover letter</title>
<style>
    @page { margin: 22mm 22mm 20mm; }
    body { font-family: DejaVu Sans, sans-serif; font-size: 10.5pt; line-height: 1.5; color: #1d2433; }
    .from { margin-bottom: 18pt; color: #4a5468; font-size: 9.5pt; }
    .from strong { color: #1d2433; font-size: 12pt; }
    p { margin: 0 0 9pt; }
</style>
</head>
<body>
    <div class="from">
        <strong>{{ $cv['name'] }}</strong><br>
        {{ collect([$cv['location'] ?? null, $cv['email'] ?? null, $cv['phone'] ?? null])->filter()->implode('  ·  ') }}
    </div>
    @foreach (preg_split('/\n\s*\n/', trim($body)) as $paragraph)
        <p>{!! nl2br(e($paragraph)) !!}</p>
    @endforeach
</body>
</html>
