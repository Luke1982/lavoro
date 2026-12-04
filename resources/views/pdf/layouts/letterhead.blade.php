{{--
    Every PDF to a customer on its letterhead: the header on top of the first
    page, the footer at the foot of every page, on the page the document always
    had. PdfDocument passes the kind of letterhead and what the document fills
    in about itself; $letterhead only comes along in the preview of a letterhead
    that is not saved yet.

    Until a letterhead of this kind is saved, the document keeps the header and
    footer it had before they could be designed (pdf.legacy.*), so an
    update changes nothing on paper.

    The closing follows the content once. Unlike the header and footer it is
    printed from the starting point too, so the keuring's warning stays where
    it always was when nobody designed anything.

    The footer stands in the bottom margin of the page, so a footer higher than
    that margin runs off the paper.
--}}
@php
    $page = $letterhead_kind->page();
    $design = $letterhead ?? \App\Domain\Letterhead\Letterhead::designed($letterhead_kind);
    $frame = $design ? \App\Domain\Letterhead\LetterheadRenderer::forPdf($design, $letterhead_values) : null;
    $closing = ($frame ?? \App\Domain\Letterhead\LetterheadRenderer::forPdf(\App\Domain\Letterhead\Letterhead::default($letterhead_kind), $letterhead_values))->closing();
    $company = \App\Models\Company::main();
    $legacy = [
        'values' => \App\Domain\Letterhead\Letterhead::values($company, $letterhead_values),
        'company' => $company,
        'logo' => $frame ? null : \App\Models\Company::pdfLogo($company),
    ];
@endphp
<!doctype html>
<html lang="nl">

<head>
    <meta charset="utf-8">
    <title>@yield('title')</title>
    <style>
        @page {
            margin: {{ implode('mm ', $page['margins']) }}mm;
        }

        body {
            font-family: DejaVu Sans, sans-serif;
            color: #333;
            font-size: 12px;
        }

        .letterhead-footer {
            position: fixed;
            left: 0;
            right: 0;
            bottom: -{{ $page['footer'] }}mm;
        }

        .letterhead-text p {
            margin: 0 0 4px 0;
        }

        .letterhead-text * {
            font-size: inherit;
            line-height: inherit;
        }

        @yield('styles')
    </style>
</head>

<body>
    @if ($frame)
        <div class="letterhead-footer">{!! $frame->footer() !!}</div>
        {!! $frame->header() !!}
    @else
        @include('pdf.legacy.' . $letterhead_kind->value, [...$legacy, 'part' => 'footer'])
        @include('pdf.legacy.' . $letterhead_kind->value, [...$legacy, 'part' => 'header'])
    @endif

    @yield('content')

    {!! $closing !!}
</body>

</html>
