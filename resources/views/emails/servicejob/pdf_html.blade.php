@extends('emails.layouts.frame')

@section('legacy', 'emails.legacy.document')

@section('title', 'Keuring #' . $serviceJob->id)

@section('content')
    <h1>Keuring #{{ $serviceJob->id }}</h1>
    <p>Beste {{ $serviceJob->asset->customer->contact_person ?? $serviceJob->asset->customer->name }},</p>
    <p>In de bijlage vindt u de PDF van de uitgevoerde keuring.</p>
    <p class="meta">
        <span class="label">Datum:</span> {{ optional($serviceJob->created_at)->format('d-m-Y') }}<br>
        <span class="label">Klant:</span> {{ $serviceJob->asset->customer->name }}<br>
        <span class="label">Asset:</span> {{ $serviceJob->asset->product->brand->name ?? '' }}
        {{ $serviceJob->asset->product->model ?? '' }} (SN: {{ $serviceJob->asset->serial_number ?? '-' }})
    </p>
    @php($desc = trim((string) ($serviceJob->description ?? '')))
    <p><span class="label">Opmerkingen:</span><br>
        <span class="desc">{{ $desc !== '' ? $desc : 'Geen opmerkingen opgegeven.' }}</span>
    </p>
    <p>Met vriendelijke groet,</p>
    <p>{{ $company_name }}</p>
@endsection
