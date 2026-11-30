{{--
    The quote's header, addressee and footer as they were before they could be
    designed, printed unchanged until a letterhead for the quote is saved. The
    seller is the one the version was sent by.
--}}
@php
    $quote = $document['quote'];
    $seller = $document['seller'] ?? [];
    $registration = collect([
        'KvK' => $seller['coc_number'] ?? null,
        'Btw' => $seller['vat_number'] ?? null,
        'IBAN' => $seller['iban'] ?? null,
    ])
        ->filter()
        ->map(fn ($value, $label) => $label . ' ' . $value)
        ->all();
@endphp
@if ($part === 'footer')
    <div style="position: fixed; left: 0; right: 0; bottom: -16mm; font-size: 8.5px; color: #777; text-align: center;">
        {{ implode(' · ', array_filter([$seller['name'] ?? null, ...$registration])) }}
    </div>
@else
    <table width="100%" class="header">
        <tr>
            <td>
                @if ($logo['data'] ?? null)
                    <img src="{{ $logo['data'] }}" alt="Logo" style="{{ $logo['style'] }}" />
                @else
                    <strong style="font-size: 15px;">{{ $seller['name'] ?? '' }}</strong>
                @endif
            </td>
            <td class="seller">
                <strong>{{ $seller['name'] ?? '' }}</strong><br>
                @foreach (array_filter([
                    $seller['address_line1'] ?? null,
                    $seller['address_line2'] ?? null,
                    trim(($seller['postal_code'] ?? '') . ' ' . ($seller['city'] ?? '')),
                    $seller['phone'] ?? null,
                    $seller['email'] ?? null,
                    $seller['website'] ?? null,
                ]) as $row)
                    {{ $row }}<br>
                @endforeach
            </td>
        </tr>
    </table>

    <table width="100%" class="addressee" style="margin-top: 14px;">
        <tr>
            <td>
                <strong>{{ $quote['customer'] }}</strong><br>
                @if ($quote['contact'])
                    t.a.v. {{ $quote['contact'] }}<br>
                @endif
                @foreach ($quote['address'] ?? [] as $row)
                    {{ $row }}<br>
                @endforeach
            </td>
            <td class="right">
                <table class="meta" style="margin-left: auto;">
                    <tr><td class="label">Offerte</td><td>{{ $quote['number'] }}</td></tr>
                    <tr><td class="label">Versie</td><td>{{ $quote['version'] }}</td></tr>
                    <tr><td class="label">Datum</td><td>{{ \Illuminate\Support\Carbon::parse($quote['quote_date'])->format('d-m-Y') }}</td></tr>
                    @if ($quote['valid_until'])
                        <tr><td class="label">Geldig tot en met</td><td>{{ \Illuminate\Support\Carbon::parse($quote['valid_until'])->format('d-m-Y') }}</td></tr>
                    @endif
                    @if ($quote['location'] ?? null)
                        <tr><td class="label">Locatie</td><td>{{ $quote['location'] }}</td></tr>
                    @endif
                </table>
            </td>
        </tr>
    </table>
@endif
