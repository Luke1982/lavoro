@extends('emails.layouts.frame')

@section('legacy', 'emails.legacy.access_link')

@section('title', $button_label)

@section('content')
    {!! $body !!}

    @if ($link_url)
        {{-- Een tabel en geen knop met randen: Outlook tekent alleen dit betrouwbaar. --}}
        <table role="presentation" cellpadding="0" cellspacing="0" border="0" style="margin:28px 0 8px 0;">
            <tr>
                <td align="center" bgcolor="#1d4ed8" style="border-radius:6px;">
                    <a href="{{ $link_url }}"
                        style="display:inline-block; padding:14px 28px; font-family:Arial,Helvetica,sans-serif;
                               font-size:15px; font-weight:bold; color:#ffffff; text-decoration:none; border-radius:6px;">
                        {{ $button_label }}
                    </a>
                </td>
            </tr>
        </table>

        <p style="padding-top:16px; font-size:12px; color:#6b7280;">
            Werkt de knop niet? Kopieer dan deze link naar uw browser:<br>
            <span style="word-break:break-all;">{{ $link_url }}</span>
            @if ($expires_on)
                <br><br>Deze link werkt tot en met {{ $expires_on }}.
            @endif
        </p>
    @endif
@endsection
