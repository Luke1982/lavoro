{{--
    Every PDF to a customer on its letterhead: the header on top of the first
    page, the footer at the foot of every page. PdfDocument passes the kind of
    letterhead and what the document fills in about itself; $letterhead only
    comes along in the preview of a letterhead that is not saved yet.

    The footer stands in the bottom margin of the page, so a footer higher than
    that margin runs off the paper.
--}}
@php
    $frame = \App\Domain\Letterhead\LetterheadRenderer::forPdf(
        $letterhead ?? \App\Domain\Letterhead\Letterhead::current($letterhead_kind),
        $letterhead_values,
    );
@endphp
<!doctype html>
<html lang="nl">

<head>
    <meta charset="utf-8">
    <title>@yield('title')</title>
    <style>
        @page {
            margin: 16mm 18mm 28mm 18mm;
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
            bottom: -24mm;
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
    <div class="letterhead-footer">{!! $frame->footer() !!}</div>

    {!! $frame->header() !!}

    @yield('content')
</body>

</html>
