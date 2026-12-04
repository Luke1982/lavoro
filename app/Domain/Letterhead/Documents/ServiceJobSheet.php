<?php

namespace App\Domain\Letterhead\Documents;

use App\Domain\Letterhead\LetterheadKind;
use App\Models\ServiceJob;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/** The keuring as a PDF: what its letterhead can say about the inspection and the machine. */
final class ServiceJobSheet implements LetterheadDocument
{
    public function __construct(private ServiceJob $job) {}

    public static function kind(): LetterheadKind
    {
        return LetterheadKind::servicejob;
    }

    public static function placeholders(): array
    {
        return [
            'service_job_id' => 'Keuringnummer',
            'product_type' => 'Soort installatie',
            'product_type_lower' => 'Soort installatie in kleine letters',
            'customer_name' => 'Klant of eigenaar',
            'customer_phone' => 'Telefoon klant',
            'location_label' => 'Het woord Locatie of Adres',
            'location_address' => 'Adres of locatie',
            'inspection_date' => 'Datum keuring',
            'inspector' => 'Keurmeester',
            'service_order_id' => 'Werkbon',
            'brand' => 'Merk',
            'model_serial' => 'Model / serienummer',
            'new_expiry_date' => 'Nieuwe verloopdatum',
            'asset_id' => 'Machinenummer',
            'generated_at' => 'Gemaakt op',
        ];
    }

    public static function sample(): ?self
    {
        $job = ServiceJob::query()->latest('id')->first();

        return $job ? new self($job) : null;
    }

    /**
     * The address is the machine's linked location when it has one, with its
     * name above it, and its customer's otherwise. A new expiry date only
     * shows once the inspection moved it.
     */
    public function values(): array
    {
        $this->job->loadMissing(['asset.product.brand', 'asset.product.productType', 'completedBy']);
        $asset = $this->job->asset;
        $product = $asset?->product;
        $customer = $asset?->resolvedCustomer();
        $location = $asset?->resolvedLinkedLocation();
        $source = $location ?? $customer;
        $address = collect([$source?->address, trim($source?->postal_code . ' ' . $source?->city)])->filter()->implode(', ');
        $product_type = trim((string) ($product?->productType?->name ?? 'installatie'));
        $moved = $this->job->completed_on && $asset?->next_service_date
            && $this->job->getDaysToAdvanceNextServiceDate($this->job->days_temporary_approval) !== null;

        return [
            'service_job_id' => (string) $this->job->id,
            'product_type' => $product_type,
            'product_type_lower' => Str::lower($product_type),
            'customer_name' => $customer?->name,
            'customer_phone' => $customer?->phone ?? '—',
            'location_label' => $location ? 'Locatie' : 'Adres',
            'location_address' => collect([$location?->title, $address ?: '—'])->filter()->implode("\n"),
            'inspection_date' => $this->job->created_at?->format('d-m-Y'),
            'inspector' => $this->job->completedBy?->name ?? '—',
            'service_order_id' => $this->job->service_order_id ? (string) $this->job->service_order_id : null,
            'brand' => $product?->brand?->name ?? '—',
            'model_serial' => trim(($product?->model ?? '') . ' / ' . ($asset?->serial_number ?? '')),
            'new_expiry_date' => $moved ? Carbon::parse($asset->next_service_date)->format('d-m-Y') : '—',
            'asset_id' => $asset?->id ? (string) $asset->id : null,
            'generated_at' => now()->format('d-m-Y H:i'),
        ];
    }
}
