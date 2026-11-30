@extends('emails.layouts.frame')

@section('legacy', 'emails.legacy.document')

@section('title', 'Werkbon #' . $serviceOrder->id)

@section('content')
    <h1>Werkbon #{{ $serviceOrder->id }}</h1>
    <p>Beste {{ $serviceOrder->customer->contact_person ?? $serviceOrder->customer->name }},</p>
    <p>In de bijlage vindt u de PDF van de uitgevoerde werkzaamheden (werkbon).</p>
    <p class="meta">
        <span class="label">Datum opdracht:</span> {{ optional($serviceOrder->order_date)->format('d-m-Y') }}<br>
        <span class="label">Klant:</span> {{ $serviceOrder->customer->name }}
    </p>
    @php($desc = trim((string) ($serviceOrder->description ?? '')))
    <p><span class="label">Omschrijving:</span><br>
        <span class="desc">{{ $desc !== '' ? $desc : 'Geen omschrijving opgegeven.' }}</span>
    </p>
    <p>Met vriendelijke groet,</p>
    <p>{{ $company_name }}</p>
@endsection
