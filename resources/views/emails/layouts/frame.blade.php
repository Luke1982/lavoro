{{--
    Every mail to a customer: the header and footer from the e-mail layout around
    what the mail itself says. $email_layout is only passed by the preview of a
    layout that is not saved yet; $message only exists while actually sending.
--}}
@php
    $frame = new \App\Domain\Mail\Layout\EmailLayoutRenderer(
        $email_layout ?? \App\Domain\Mail\Layout\EmailLayout::current(),
        $message ?? null,
    );
@endphp
<!DOCTYPE html>
<html lang="nl">

<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title')</title>
    <style>
        .email-layout-text p { margin: 0 0 4px 0; }
        .email-layout-text a { color: inherit; }
        .email-content h1 { font-size: 18px; margin: 0 0 20px 0; color: #1a202c; }
        .email-content p { margin: 0 0 16px 0; }
        .email-content .label { font-weight: 600; }
        .email-content .desc { white-space: pre-line; }
    </style>
</head>

<body style="margin:0; padding:0; background-color:#f4f5f7;">
    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0"
        style="background-color:#f4f5f7; padding:24px 12px;">
        <tr>
            <td align="center">
                <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0"
                    style="max-width:600px; background-color:#ffffff; border-radius:8px; overflow:hidden;">
                    <tr>
                        <td>{!! $frame->header() !!}</td>
                    </tr>
                    <tr>
                        <td class="email-content"
                            style="padding:24px 32px; font-family:Arial,Helvetica,sans-serif; color:#1f2933;
                                   font-size:15px; line-height:1.6; text-align:left;">
                            @yield('content')
                        </td>
                    </tr>
                    <tr>
                        <td>{!! $frame->footer() !!}</td>
                    </tr>
                </table>
            </td>
        </tr>
    </table>
</body>

</html>
