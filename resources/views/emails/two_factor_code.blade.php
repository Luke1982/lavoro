{{--
    The login code. It comes from Lavoro itself, not from the customer, so it
    wears Lavoro's colours rather than the customer's letterhead. Tables and
    inline styles throughout: that is what every mail client still agrees on.
    The logo is a PNG embedded in the message, because Gmail and Outlook show
    no SVG and a linked image waits for "show images".
--}}
@php
    $logo = public_path('img/logo-neg-mail.png');
    $logo_src = isset($message) ? $message->embed($logo) : asset('img/logo-neg-mail.png');
    $grouped = substr($code, 0, 3) . ' ' . substr($code, 3);
    $font = "-apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,Helvetica,Arial,sans-serif";
@endphp
<!DOCTYPE html>
<html lang="nl">

<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="color-scheme" content="light">
    <meta name="supported-color-schemes" content="light">
    <title>Je inlogcode voor Lavoro</title>
</head>

<body style="margin:0; padding:0; background-color:#eef1f6;">
    <div style="display:none; max-height:0; overflow:hidden; opacity:0; color:transparent;">
        Je code is {{ $grouped }}. Hij werkt {{ $minutes }} minuten.
    </div>

    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0"
        style="background-color:#eef1f6; padding:40px 16px;">
        <tr>
            <td align="center">
                <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0"
                    style="max-width:520px; background-color:#ffffff; border-radius:16px; overflow:hidden;
                           box-shadow:0 1px 3px rgba(8,16,32,0.08);">
                    <tr>
                        <td bgcolor="#081020" style="background-color:#081020; padding:28px 36px;">
                            <img src="{{ $logo_src }}" alt="Lavoro" width="125" height="36"
                                style="display:block; width:125px; height:36px; border:0;">
                        </td>
                    </tr>
                    <tr>
                        <td bgcolor="#2563ff" height="4"
                            style="height:4px; line-height:4px; font-size:0; background-color:#2563ff;
                                   background-image:linear-gradient(90deg,#2563ff,#c6ff00);">&nbsp;</td>
                    </tr>

                    <tr>
                        <td style="padding:40px 36px 8px 36px; font-family:{!! $font !!}; color:#334155;">
                            <p style="margin:0 0 8px 0; font-size:12px; font-weight:700; letter-spacing:1.5px;
                                      text-transform:uppercase; color:#2563ff;">Inloggen in twee stappen</p>
                            <h1 style="margin:0 0 16px 0; font-size:26px; line-height:1.25; font-weight:700; color:#081020;">
                                Je inlogcode</h1>
                            <p style="margin:0; font-size:15px; line-height:1.6;">
                                Hoi {{ $name }}, vul deze code in op het inlogscherm van Lavoro om verder te gaan.</p>
                        </td>
                    </tr>

                    <tr>
                        <td style="padding:28px 36px;">
                            <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0">
                                <tr>
                                    <td align="center" bgcolor="#081020"
                                        style="background-color:#081020; border-radius:12px; padding:26px 16px 28px 16px;">
                                        <p style="margin:0 0 10px 0; font-family:{!! $font !!}; font-size:12px;
                                                  font-weight:600; letter-spacing:1.5px; text-transform:uppercase; color:#c6ff00;">
                                            Je code</p>
                                        <p style="margin:0; font-family:'SF Mono',Menlo,Consolas,'Courier New',monospace;
                                                  font-size:40px; line-height:1; font-weight:700; letter-spacing:8px; padding-left:8px; color:#ffffff;">
                                            {{ $grouped }}</p>
                                    </td>
                                </tr>
                            </table>
                            <p style="margin:14px 0 0 0; font-family:{!! $font !!}; font-size:13px; color:#64748b;
                                      text-align:center;">
                                De code werkt {{ $minutes }} minuten en maar één keer.</p>
                        </td>
                    </tr>

                    <tr>
                        <td style="padding:8px 36px 36px 36px;">
                            <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0">
                                <tr>
                                    <td style="background-color:#f8fafc; border-left:3px solid #2563ff; border-radius:8px;
                                               padding:14px 16px; font-family:{!! $font !!}; font-size:13px;
                                               line-height:1.55; color:#475569;">
                                        <strong style="color:#081020;">Niet zelf ingelogd?</strong>
                                        Dan kent iemand anders je wachtwoord. Wijzig het meteen en laat het je beheerder
                                        weten. Geef deze code nooit aan een ander, ook niet aan iemand die zegt van Lavoro
                                        te zijn.
                                    </td>
                                </tr>
                            </table>
                        </td>
                    </tr>
                </table>

                <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="max-width:520px;">
                    <tr>
                        <td align="center"
                            style="padding:20px 24px 0 24px; font-family:{!! $font !!}; font-size:12px; line-height:1.6;
                                   color:#94a3b8;">
                            Je krijgt deze e-mail omdat er met jouw wachtwoord is ingelogd op Lavoro.<br>
                            Lavoro &middot; software voor de buitendienst, van MajorLabel
                        </td>
                    </tr>
                </table>
            </td>
        </tr>
    </table>
</body>

</html>
