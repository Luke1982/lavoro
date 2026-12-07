<?php

namespace App\Http\Controllers\Rme;

use App\Domain\Rme\Batcher;
use App\Domain\Rme\Exchange;
use App\Domain\Rme\Gateways;
use App\Domain\Rme\ReportApplier;
use App\Domain\Rme\RmeQueue;
use App\Domain\Rme\Sheets;
use App\Http\Controllers\Controller;
use App\Http\Requests\Rme\RmeManageRequest;
use App\Http\Requests\Rme\RmeReadRequest;
use App\Http\Requests\Rme\RmeReportStoreRequest;
use App\Models\Rme\RmeBatch;
use App\Models\Rme\RmeCertificate;
use App\Models\Rme\RmeCustomer;
use App\Models\Rme\RmeReport;
use App\Models\Rme\RmeSetting;
use App\Models\Rme\RmeSubmission;
use App\Support\Counted;
use App\Support\Spreadsheets\XlsxDownload;

/**
 * The RME page: what is on its way, what went, and what RME said about it.
 */
class RmeController extends Controller
{
    /** How long a handled keuring stays in sight. */
    private const RECENT_DAYS = 30;

    public function index(RmeReadRequest $request)
    {
        $settings = RmeSetting::current();
        $certificate = RmeCertificate::current();

        $submissions = RmeSubmission::query()
            ->with(['asset.product.brand', 'asset.customer', 'serviceJob.serviceOrder', 'serviceJob.completedBy'])
            ->where(fn ($query) => $query
                ->whereIn('status', [...RmeSubmission::WAITING, RmeSubmission::SENT, RmeSubmission::REJECTED])
                ->orWhere('resolved_at', '>=', now()->subDays(self::RECENT_DAYS)))
            ->orderBy('due_on')->orderBy('id')
            ->get();

        $customers = RmeCustomer::query()->get()->keyBy('customer_id');

        return inertia('Rme/IndexPage', [
            'settings' => [
                'offers_manual' => Gateways::offersManual($settings),
                'environment' => $settings->environment,
                'environment_label' => RmeSetting::environmentName($settings->environment),
                'last_exchange_at' => $settings->last_exchange_at,
                'last_exchange_error' => $settings->last_exchange_error,
                'has_certificate' => $certificate !== null,
            ],
            'submissions' => $submissions->map(fn (RmeSubmission $submission) => $this->submission($submission, $customers->all())),
            'batches' => RmeBatch::query()
                ->with(['reports' => fn ($query) => $query->latest('id'), 'sender:id,name'])
                ->withCount(['submissions as accepted_count' => fn ($query) => $query->where('status', RmeSubmission::ACCEPTED)])
                ->withCount(['submissions as rejected_count' => fn ($query) => $query->where('status', RmeSubmission::REJECTED)])
                ->latest('id')->limit(50)->get()
                ->map(fn (RmeBatch $batch) => [
                    'id' => $batch->id,
                    'process' => $batch->process->label(),
                    'reference' => $batch->reference,
                    'filename' => $batch->filename,
                    'status' => $batch->status,
                    'environment' => $batch->environment,
                    'record_count' => $batch->record_count,
                    'accepted_count' => $batch->accepted_count,
                    'rejected_count' => $batch->rejected_count,
                    'created_at' => $batch->created_at,
                    'sent_at' => $batch->sent_at,
                    'sent_by' => $batch->sender?->name,
                    'error' => $batch->error,
                    'reports' => $batch->reports->map(fn (RmeReport $report) => $this->report($report)),
                ]),
            'unmatchedReports' => RmeReport::query()->whereNull('rme_batch_id')->latest('id')->limit(20)->get()
                ->map(fn (RmeReport $report) => $this->report($report)),
        ]);
    }

    public function exchange(RmeManageRequest $request, Exchange $exchange)
    {
        $result = $exchange->run($request->user());
        $batches = collect($result['batches']);

        $sent = $batches->isEmpty()
            ? 'Niets nieuws om naar RME te sturen.'
            : Counted::of($batches->sum('record_count'), 'keuring', 'keuringen') . ' naar RME verstuurd.';
        $answered = $result['reports'] > 0 ? Counted::of($result['reports'], 'verslag', 'verslagen') . ' van RME verwerkt. ' : '';

        return back()->with('success', $answered . $sent);
    }

    /**
     * The override for when the automatic way is stuck: today's files made here, to
     * send in WEBREB by hand. They wait as 'ready' until someone marks them sent.
     */
    public function manualExport(RmeManageRequest $request, Batcher $batcher)
    {
        $settings = RmeSetting::current();
        $batches = collect($batcher->run(Gateways::manual($settings), $settings, $request->user()));

        return back()->with('success', $batches->isEmpty()
            ? 'Niets om in een bestand te zetten.'
            : Counted::of($batches->count(), 'bestand', 'bestanden') . ' klaar om met de hand in WEBREB te versturen.');
    }

    public function markSent(RmeManageRequest $request, RmeBatch $rme_batch, Batcher $batcher)
    {
        $batcher->markSent($rme_batch, $request->user());

        return back()->with('success', 'Gemarkeerd als verstuurd. Het verslag van RME komt de volgende werkdag.');
    }

    /** RME's answer, fetched from WEBREB by hand. */
    public function storeReport(RmeReportStoreRequest $request, ReportApplier $applier)
    {
        $file = $request->file('report');
        $report = Gateways::manual(RmeSetting::current())->read($file->getClientOriginalName(), $file->get());
        $stored = $applier->apply($report);

        return back()->with('success', $stored->summary ?? 'Verslag opgeslagen.');
    }

    public function downloadBatch(RmeReadRequest $request, RmeBatch $rme_batch)
    {
        return response($rme_batch->contents, 200, [
            'Content-Type' => 'text/plain; charset=us-ascii',
            'Content-Disposition' => 'attachment; filename="' . $rme_batch->filename . '"',
        ]);
    }

    /** The file as it went, as a workbook for the spreadsheet viewer. */
    public function batchSheet(RmeReadRequest $request, RmeBatch $rme_batch)
    {
        return XlsxDownload::response(Sheets::batch($rme_batch), pathinfo($rme_batch->filename, PATHINFO_FILENAME) . '.xlsx');
    }

    /** RME's answer, as a workbook for the spreadsheet viewer. */
    public function reportSheet(RmeReadRequest $request, RmeReport $rme_report)
    {
        return XlsxDownload::response(Sheets::report($rme_report), $rme_report->remote_name . '.xlsx');
    }

    public function downloadReport(RmeReadRequest $request, RmeReport $rme_report)
    {
        return response($rme_report->contents, 200, [
            'Content-Type' => 'text/plain; charset=us-ascii',
            'Content-Disposition' => 'attachment; filename="' . $rme_report->remote_name . '.txt"',
        ]);
    }

    public function retry(RmeManageRequest $request, RmeSubmission $rme_submission, RmeQueue $queue)
    {
        $queue->retry($rme_submission);

        return back()->with('success', 'Gaat mee met het volgende bestand.');
    }

    /** A keuring RME does not need to hear about after all; it leaves the list. */
    public function destroy(RmeManageRequest $request, RmeSubmission $rme_submission, RmeQueue $queue)
    {
        $queue->drop($rme_submission);

        return back()->with('success', 'Deze keuring gaat niet naar RME.');
    }

    /** @param  array<int, RmeCustomer>  $customers */
    private function submission(RmeSubmission $submission, array $customers): array
    {
        $asset = $submission->asset;
        $customer = $asset?->resolvedCustomer();
        $rme_customer = $customer ? ($customers[$customer->id] ?? null) : null;
        $service_order = $submission->serviceJob?->serviceOrder;

        return [
            'id' => $submission->id,
            'status' => $submission->status,
            'process' => $submission->process?->label(),
            'held_reason' => $submission->held_reason,
            'result_message' => $submission->result_message,
            'inspected_on' => $submission->inspected_on?->toDateString(),
            'due_on' => $submission->due_on?->toDateString(),
            'resolved_at' => $submission->resolved_at,
            'technician' => $submission->serviceJob?->completedBy?->name,
            'asset' => $asset ? [
                'id' => $asset->id,
                'label' => $asset->historyLabel(),
            ] : null,
            'customer' => $customer ? [
                'id' => $customer->id,
                'name' => $customer->name,
                'rdw_numbers' => collect([$rme_customer?->ki_number, $rme_customer?->company_number])->filter()->implode(' · '),
            ] : null,
            'service_order' => $service_order ? ['id' => $service_order->id, 'number' => $service_order->number] : null,
        ];
    }

    private function report(RmeReport $report): array
    {
        return [
            'id' => $report->id,
            'remote_name' => $report->remote_name,
            'has_errors' => $report->hasErrors(),
            'summary' => $report->summary,
            'created_at' => $report->created_at,
        ];
    }
}
