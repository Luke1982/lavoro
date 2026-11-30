<?php

namespace App\Domain\Letterhead\Documents;

use App\Domain\Letterhead\LetterheadKind;
use App\Models\ServiceOrder;

/** The werkbon as a PDF: what its letterhead can say about the order. */
final class ServiceOrderSheet implements LetterheadDocument
{
    public function __construct(private ServiceOrder $order) {}

    public static function kind(): LetterheadKind
    {
        return LetterheadKind::serviceorder;
    }

    public static function placeholders(): array
    {
        return [
            'service_order_id' => 'Ordernummer',
            'service_order_number' => 'Werkbonnummer',
            'service_order_status' => 'Status',
            'project' => 'Project',
            'external_reference' => 'Externe referentie',
            'customer_name' => 'Klant',
            'customer_contact' => 'Contactpersoon',
            'customer_address' => 'Adres klant',
            'customer_postal_city' => 'Postcode en plaats klant',
            'planned_date' => 'Datum',
            'start_time' => 'Starttijd',
            'end_time' => 'Eindtijd',
            'execution_location' => 'Uitvoeringslocatie',
        ];
    }

    public static function sample(): ?self
    {
        $order = ServiceOrder::query()->latest('id')->first();

        return $order ? new self($order) : null;
    }

    /** The planned day is the first appointment's, or the order date when nothing is planned. */
    public function values(): array
    {
        $this->order->loadMissing(['customer', 'project', 'serviceOrderStage', 'events']);
        $customer = $this->order->customer;
        $first_event = $this->order->events->sortBy('start')->first();
        $planned_date = $first_event
            ? $first_event->start->copy()->setTimezone(config('app.display_timezone'))
            : $this->order->order_date;

        return [
            'service_order_id' => (string) $this->order->id,
            'service_order_number' => $this->order->number,
            'service_order_status' => $this->order->serviceOrderStage?->name,
            'project' => $this->order->project?->label(),
            'external_reference' => $this->order->external_purchaseorder_no,
            'customer_name' => $customer?->name,
            'customer_contact' => $customer?->contact_person ?? '—',
            'customer_address' => $customer?->address,
            'customer_postal_city' => trim($customer?->postal_code . ' ' . $customer?->city) ?: null,
            'planned_date' => $planned_date?->format('d-m-Y'),
            'start_time' => $this->order->actual_start_time ? substr($this->order->actual_start_time, 0, 5) : null,
            'end_time' => $this->order->actual_end_time ? substr($this->order->actual_end_time, 0, 5) : null,
            'execution_location' => $this->order->location_id
                ? $this->order->resolved_location
                : ($first_event?->location ?: $this->order->resolved_location),
        ];
    }
}
