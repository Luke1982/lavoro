{{--
    The werkbon and keuring mails as they went out before mails had a
    letterhead: the logo above a white card, a copyright line below.
--}}
@php
    $company = \App\Models\Company::main();
    $company_name = $company?->name;
    $logo_file = $company?->logoFile();
    $logo_src = $logo_file ? (isset($message) ? $message->embed($logo_file) : route('files.companyLogo', $company)) : null;
@endphp
<!DOCTYPE html>
<html lang="nl">

<head>
    <meta charset="utf-8">
    <title>@yield('title')</title>
    <style>
        body {
            font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, Helvetica, Arial, 'Noto Sans', sans-serif, 'Apple Color Emoji', 'Segoe UI Emoji';
            margin: 0;
            padding: 0;
            background: #f4f6f8;
        }

        .wrapper {
            width: 100%;
            padding: 24px 0;
        }

        .container {
            max-width: 570px;
            margin: 0 auto;
            background: #ffffff;
            border-radius: 4px;
            box-shadow: 0 1px 3px rgba(0, 0, 0, .05);
            padding: 24px;
        }

        h1 {
            font-size: 18px;
            margin: 0 0 20px;
            color: #1a202c;
        }

        p {
            line-height: 1.55;
            font-size: 14px;
            color: #374151;
            margin: 0 0 16px;
        }

        .meta strong {
            color: #2d3748;
        }

        .footer {
            text-align: center;
            font-size: 12px;
            color: #a0aec0;
            margin-top: 28px;
            padding: 24px 0 0;
        }

        .logo {
            text-align: center;
            margin-bottom: 24px;
        }

        .logo img {
            max-height: 56px;
        }

        .label {
            font-weight: 600;
        }

        .desc {
            white-space: pre-line;
        }

        ul {
            padding-left: 18px;
            margin: 0 0 16px;
        }
    </style>
</head>

<body>
    <div class="wrapper">
        <div class="logo">
            @if ($logo_src)
                <img src="{{ $logo_src }}" alt="{{ $company_name }}">
            @elseif ($company_name)
                <span style="font-size:20px;font-weight:600;color:#2d3748;">{{ $company_name }}</span>
            @endif
        </div>
        <div class="container">
            @yield('content')
        </div>
        <div class="footer">&copy; {{ date('Y') }} {{ $company_name ?? config('app.name') }}. Alle rechten voorbehouden.</div>
    </div>
</body>

</html>
