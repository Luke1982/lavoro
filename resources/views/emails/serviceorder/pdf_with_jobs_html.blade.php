@extends('emails.layouts.frame')

@section('legacy', 'emails.legacy.document')

@section('title', 'Werkbon #' . $serviceOrder->id . ' + keuringen')

@section('content')
    <h1>Werkbon #{{ $serviceOrder->id }} + keuringen</h1>
    <p>Beste {{ $serviceOrder->customer->contact_person ?? $serviceOrder->customer->name }},</p>
    <p>In de bijlage vindt u de PDF van de uitgevoerde werkzaamheden (werkbon) <strong>én</strong> alle
        bijbehorende keuringen ({{ $serviceOrder->servicejobs->count() }} stuks) als afzonderlijke
        PDF-bestanden.</p>
    <p class="meta">
        <span class="label">Datum opdracht:</span> {{ optional($serviceOrder->order_date)->format('d-m-Y') }}<br>
        <span class="label">Klant:</span> {{ $serviceOrder->customer->name }}
    </p>
    @php($desc = trim((string) ($serviceOrder->description ?? '')))
    <p><span class="label">Omschrijving:</span><br>
        <span class="desc">{{ $desc !== '' ? $desc : 'Geen omschrijving opgegeven.' }}</span>
    </p>
    @if ($serviceOrder->servicejobs->count())
        <p><span class="label">Overzicht keuringen:</span></p>
        <ul>
            @foreach ($serviceOrder->servicejobs as $job)
                <li>Keuring #{{ $job->id }} – {{ $job->asset?->product?->product_type?->name }}
                    {{ $job->asset?->product?->brand?->name }} {{ $job->asset?->product?->model }}
                    ({{ $job->asset?->serial_number }}) – Uitkomst: {{ $job->outcome }}</li>
            @endforeach
        </ul>
    @endif
    <p>Met vriendelijke groet,</p>
    <p>{{ $company_name }}</p>
@endsection
