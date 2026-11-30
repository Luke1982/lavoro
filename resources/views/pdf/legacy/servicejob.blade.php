{{--
    The keuring's header and footer as they were before they could be designed,
    printed unchanged until a letterhead for the keuring is saved.
--}}
@if ($part === 'footer')
    <div style="position: fixed; left: 14mm; right: 14mm; bottom: -4mm; font-size: 9px; color: #555; text-align: center;">{{ $company?->name }} {{ $company?->address_line1 }} @if ($company?->address_line2)
            {{ $company?->address_line2 }}
        @endif {{ $company?->postal_code }} {{ $company?->city }} {{ $company?->country }} |
        Gegenereerd op {{ $values['generated_at'] }} | Asset ID {{ $values['asset_id'] }} | Keuring
        #{{ $values['service_job_id'] }}</div>
@else
    <table style="width:100%; border-collapse:collapse; margin-bottom:6px;">
        <tr>
            <td style="width:35%; vertical-align:middle;">
                @if ($logo['data'] ?? null)
                    <img src="{{ $logo['data'] }}" alt="Logo" style="{{ $logo['style'] }}" />
                @endif
            </td>
            <td style="text-align:center; vertical-align:middle;">
                <h1 style="margin:0;">Checklist periodieke inspectie / keuring {{ $values['product_type'] }}</h1>
            </td>
        </tr>
    </table>

    <table class="small" style="margin-bottom:12px;">
        <tr>
            <th style="width:20%">Naam klant / eigenaar</th>
            <td style="width:30%">{{ $values['customer_name'] }}</td>
            <th style="width:20%">Tel.nr.</th>
            <td style="width:30%">{{ $values['customer_phone'] }}</td>
        </tr>
        <tr>
            <th style="width:20%">{{ $values['location_label'] }}</th>
            <td style="width:30%">
                {!! nl2br(e($values['location_address']), false) !!}
            </td>
            <th style="width:20%">Datum keuring</th>
            <td style="width:30%">{{ $values['inspection_date'] }}</td>
        </tr>
        <tr>
            <th style="width:20%">Naam keurmeester</th>
            <td style="width:30%">{{ $values['inspector'] }}</td>
            <th style="width:20%">Werkbon #</th>
            <td style="width:30%">{{ $values['service_order_id'] }}</td>
        </tr>
        <tr>
            <th style="width:20%">Merk</th>
            <td style="width:30%">{{ $values['brand'] }}</td>
            <th style="width:20%">Model / Serienummer</th>
            <td style="width:30%">{{ $values['model_serial'] }}</td>
        </tr>
        <tr>
            <th style="width:20%">Nieuwe verloopdatum</th>
            <td style="width:30%">{{ $values['new_expiry_date'] }}</td>
            <th style="width:20%">&nbsp;</th>
            <td style="width:30%">&nbsp;</td>
        </tr>
    </table>
@endif
