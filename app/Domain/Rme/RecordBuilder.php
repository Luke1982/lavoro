<?php

namespace App\Domain\Rme;

use App\Domain\Rme\Contracts\RmeGateway;
use App\Domain\Rme\Data\RmeRecord;
use App\Models\Rme\RmeAsset;
use App\Models\Rme\RmeCustomer;
use App\Models\Rme\RmeProduct;
use App\Models\Rme\RmeSubmission;
use App\Models\Rme\RmeTechnician;
use Carbon\CarbonImmutable;

/**
 * Turns a queued keuring into what RME is told, or says why it cannot go yet.
 *
 * Built when the batch is made rather than when the keuring was finished: by then
 * the machine's new expiry date has been set, a KI-nummer filled in since is picked
 * up, and a registration that went yesterday decides that today is a result.
 *
 * Everything any way of reaching RME asks is gathered here, once; the gateway's
 * rules (RecordCheck) then say whether what this way needs is there and fits.
 */
final class RecordBuilder
{
    /**
     * @param  array<int, int>  $registering  machines whose registration is on its way
     * @return array{0: ?RmeRecord, 1: ?string} the record, or the reason it is held
     */
    public function build(RmeSubmission $submission, array $registering, RmeGateway $gateway): array
    {
        $service_job = $submission->serviceJob;
        $asset = $submission->asset;
        $product = $asset?->product;
        $rme_product = $product ? RmeProduct::query()->where('product_id', $product->id)->first() : null;

        if ($rme_product === null) {
            return [null, 'Het product van deze machine is geen RME-meetmiddel (meer).'];
        }

        $rme_asset = RmeAsset::query()->where('asset_id', $asset->id)->first();
        $registered = $rme_asset?->isRegistered() ?? false;

        if (!$registered && in_array($asset->id, $registering, true)) {
            return [null, 'Wacht tot RME de registratie van deze machine heeft verwerkt.'];
        }

        $expires_on = $this->expiresOn($submission);

        if ($expires_on === null) {
            return [null, 'Deze machine heeft geen nieuwe keuringsdatum na de keuring. Heeft het product een keuringstermijn?'];
        }

        $owner = RmeCustomer::query()->where('customer_id', $asset->resolvedCustomerId())->first();
        $technician = RmeTechnician::query()->where('user_id', $service_job->completed_by)->first();

        $record = new RmeRecord(
            $registered ? RmeProcess::Result : RmeProcess::Register,
            $owner?->ki_number,
            $owner?->company_number,
            $product->brand?->name,
            $product->model,
            $asset->serial_number,
            $rme_asset?->sequence_number,
            $rme_asset?->nmi_certificate_number ?: $rme_product->nmi_certificate_number,
            $rme_product->instrument_kind,
            ($rme_asset?->first_inspection_on ?? $submission->inspected_on)->toDateString(),
            $rme_asset?->remark,
            $expires_on,
            $technician?->name ?: $service_job->completedBy?->name,
            $technician?->code,
        );

        $problem = RecordCheck::problem($record, $gateway::rules($record->process));

        return $problem === null ? [$record, null] : [null, $problem];
    }

    /**
     * The machine's next keuring date, which the keuring moved: what the keuringsrapport
     * prints as the new expiry date. Only when it lies after the keuring.
     */
    private function expiresOn(RmeSubmission $submission): ?string
    {
        $next = $submission->asset->next_service_date;

        if ($next === null) {
            return null;
        }

        $next = CarbonImmutable::parse($next);

        return $next->greaterThan($submission->inspected_on) ? $next->toDateString() : null;
    }
}
