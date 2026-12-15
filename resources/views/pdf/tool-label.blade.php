<!DOCTYPE html>
<html lang="nl">
<head>
    <meta charset="utf-8">
    <style>
        @page { margin: 0; }
        body { margin: 0; font-family: Helvetica, sans-serif; }
        .label { width: {{ $width_mm }}mm; text-align: center; padding-top: 3mm; }
        .qr { width: {{ $qr_mm }}mm; height: {{ $qr_mm }}mm; }
        .name { margin: 1.5mm 2mm 0; font-size: 8pt; line-height: 1.15; max-height: 7mm; overflow: hidden; }
        .code { margin-top: 0.8mm; font-family: Courier, monospace; font-weight: bold; font-size: 9pt; }
    </style>
</head>
<body>
    <div class="label">
        <img class="qr" src="data:image/svg+xml;base64,{{ base64_encode($svg) }}" alt="">
        <div class="name">{{ $tool->name }}</div>
        <div class="code">{{ $tool->code }}</div>
    </div>
</body>
</html>
