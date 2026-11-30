<?php

namespace App\Actions\ServiceOrders;

use App\Domain\Signals\Projects\ServiceOrderMovedBetweenProjects;
use App\Domain\Signals\ServiceOrders\ServiceOrderInvoiceRecorded;
use App\Domain\Signals\ServiceOrders\ServiceOrderSigned;
use App\Domain\Signals\Signals;
use App\Models\ServiceOrder;

/**
 * Writes validated fields onto a werkbon and announces what has a name of its
 * own: an invoice number filled in for the first time, a move to another
 * project, a signature. Editing one werkbon and changing a selection of them
 * both go through here, so a factuurnummer set in bulk is recorded the same way.
 */
class UpdateServiceOrderAction
{
    /** @param  array<string, mixed>  $data */
    public function handle(ServiceOrder $service_order, array $data): void
    {
        $previous_external_invoice_no = $service_order->external_invoice_no;
        $previous_signed_by = $service_order->signed_by;
        $previous_project = array_key_exists('project_id', $data) ? $service_order->project : null;

        $service_order->update($data);

        if (
            array_key_exists('external_invoice_no', $data)
            && filled($data['external_invoice_no'])
            && blank($previous_external_invoice_no)
        ) {
            Signals::dispatch(new ServiceOrderInvoiceRecorded($service_order, $data['external_invoice_no']));
        }

        if ($service_order->wasChanged('project_id')) {
            Signals::dispatch(new ServiceOrderMovedBetweenProjects(
                $service_order,
                $previous_project,
                $service_order->project()->first(),
            ));
        }

        if ($service_order->wasChanged(['signed_by', 'signature_base64'])) {
            Signals::dispatch(new ServiceOrderSigned($service_order, $previous_signed_by, $service_order->signed_by));
        }
    }
}
