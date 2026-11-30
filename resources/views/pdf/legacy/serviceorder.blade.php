{{--
    The werkbon's header and footer as they were before they could be designed,
    printed unchanged until a letterhead for the werkbon is saved.
--}}
@if ($part === 'footer')
    <div style="position: fixed; left: 0; right: 0; bottom: -22mm; font-size: 10px; color: #666; text-align: center;">{{ $company?->name }} {{ $company?->address_line1 }} @if ($company?->address_line2)
            {{ $company?->address_line2 }}
        @endif {{ $company?->postal_code }} {{ $company?->city }} {{ $company?->country }} | Op
        al onze offertes, opdrachten en overeenkomsten zijn onze algemene voorwaarden van toepassing. De algemene
        voorwaarden worden u op verzoek toegezonden.</div>
@else
    <table style="width:100%; border-collapse:collapse; margin-bottom:6px;">
        <tr>
            <td style="width:35%; vertical-align:middle;">
                @if ($logo['data'] ?? null)
                    <img src="{{ $logo['data'] }}" alt="Logo" style="{{ $logo['style'] }}" />
                @endif
            </td>
            <td style="text-align:center; vertical-align:middle;">
                <h1 style="margin:0;">WERKBON <span class="muted">{{ $serviceOrder->id }}</span></h1>
            </td>
            <td style="width:35%; text-align:right; vertical-align:middle;" class="small">
                @if ($serviceOrder->serviceOrderStage)
                    <div><span class="muted">Status:</span> {{ $serviceOrder->serviceOrderStage->name }}</div>
                @endif
                @if ($serviceOrder->project)
                    <div><span class="muted">Project:</span> {{ $serviceOrder->project->label() }}</div>
                @endif
                @if ($serviceOrder->external_purchaseorder_no)
                    <div><span class="muted">Externe referentie:</span> {{ $serviceOrder->external_purchaseorder_no }}</div>
                @endif
            </td>
        </tr>
    </table>
    <div class="hr" style="margin-top:4px;"></div>

    <h2>Ordergegevens</h2>
    <table class="columns">
        <tr>
            <td>
                <table class="grid">
                    <tr>
                        <td class="label">Ordernummer:</td>
                        <td>{{ $serviceOrder->id }}</td>
                    </tr>
                    <tr>
                        <td class="label">Klant:</td>
                        <td>{{ $serviceOrder->customer->name }}</td>
                    </tr>
                    <tr>
                        <td class="label">Contactpersoon:</td>
                        <td>{{ $serviceOrder->customer->contact_person ?? '—' }}</td>
                    </tr>
                </table>
            </td>
            <td>
                <table class="grid">
                    <tr>
                        <td class="label">Adres:</td>
                        <td>{{ $serviceOrder->customer->address }}</td>
                    </tr>
                    <tr>
                        <td class="label">PC / Plaats:</td>
                        <td>{{ $serviceOrder->customer->postal_code }} {{ $serviceOrder->customer->city }}</td>
                    </tr>
                    <tr>
                        <td class="label">Datum:</td>
                        <td>{{ $values['planned_date'] }}</td>
                    </tr>
                    @if ($serviceOrder->actual_start_time)
                        <tr>
                            <td class="label">Starttijd:</td>
                            <td>{{ substr($serviceOrder->actual_start_time, 0, 5) }}</td>
                        </tr>
                    @endif
                    @if ($serviceOrder->actual_end_time)
                        <tr>
                            <td class="label">Eindtijd:</td>
                            <td>{{ substr($serviceOrder->actual_end_time, 0, 5) }}</td>
                        </tr>
                    @endif
                    @if ($values['execution_location'])
                        <tr>
                            <td class="label">Uitvoeringslocatie:</td>
                            <td>{{ $values['execution_location'] }}</td>
                        </tr>
                    @endif
                </table>
            </td>
        </tr>
    </table>
@endif
