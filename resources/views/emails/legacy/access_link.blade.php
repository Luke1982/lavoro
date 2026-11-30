{{--
    A mail with a button to a link (a quote, a request for information) as it
    went out before mails had a letterhead: the logo on a white card.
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
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $company_name ?? $button_label }}</title>
</head>

<body style="margin:0; padding:0; background-color:#f4f5f7;">
    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0"
        style="background-color:#f4f5f7; padding:24px 12px;">
        <tr>
            <td align="center">
                <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0"
                    style="max-width:600px; background-color:#ffffff; border-radius:8px; padding:32px;
                           font-family:Arial,Helvetica,sans-serif; color:#1f2933; font-size:15px; line-height:1.6;">

                    @if ($logo_src)
                        <tr>
                            <td style="padding-bottom:24px;">
                                <img src="{{ $logo_src }}" alt="{{ $company_name }}" height="40"
                                    style="height:40px; width:auto; display:block; border:0;">
                            </td>
                        </tr>
                    @elseif ($company_name)
                        <tr>
                            <td style="padding-bottom:24px; font-size:18px; font-weight:bold;">
                                {{ $company_name }}
                            </td>
                        </tr>
                    @endif

                    <tr>
                        <td>{!! $body !!}</td>
                    </tr>

                    @if ($link_url)
                    <tr>
                        <td style="padding:28px 0 8px 0;">
                            {{-- Een tabel en geen knop met randen: Outlook tekent alleen dit betrouwbaar. --}}
                            <table role="presentation" cellpadding="0" cellspacing="0" border="0">
                                <tr>
                                    <td align="center" bgcolor="#1d4ed8" style="border-radius:6px;">
                                        <a href="{{ $link_url }}"
                                            style="display:inline-block; padding:14px 28px; font-family:Arial,Helvetica,sans-serif;
                                                   font-size:15px; font-weight:bold; color:#ffffff; text-decoration:none;
                                                   border-radius:6px;">
                                            {{ $button_label }}
                                        </a>
                                    </td>
                                </tr>
                            </table>
                        </td>
                    </tr>

                    <tr>
                        <td style="padding-top:16px; font-size:12px; color:#6b7280;">
                            Werkt de knop niet? Kopieer dan deze link naar uw browser:<br>
                            <span style="word-break:break-all;">{{ $link_url }}</span>
                            @if ($expires_on)
                                <br><br>Deze link werkt tot en met {{ $expires_on }}.
                            @endif
                        </td>
                    </tr>
                    @endif
                </table>
            </td>
        </tr>
    </table>
</body>

</html>
