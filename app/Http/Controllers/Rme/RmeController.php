<?php

namespace App\Http\Controllers\Rme;

use App\Domain\Rme\Batcher;
use App\Domain\Rme\Exchange;
use App\Domain\Rme\Gateways;
use App\Domain\Rme\ReportApplier;
use App\Domain\Rme\RmeQueue;
use App\Domain\Rme\Sheets;
use App\Http\Controllers\Controller;
use App\Http\Requests\Rme\RmeIndexRequest;
use App\Http\Requests\Rme\RmeManageRequest;
use App\Http\Requests\Rme\RmeReadRequest;
use App\Http\Requests\Rme\RmeReportStoreRequest;
use App\Models\Rme\RmeBatch;
use App\Models\Rme\RmeCertificate;
use App\Models\Rme\RmeCustomer;
use App\Models\Rme\RmeReport;
use App\Models\Rme\RmeSetting;
use App\Models\Rme\RmeSubmission;
use App\Models\ServiceOrder;
use App\Support\Counted;
use App\Support\Spreadsheets\XlsxDownload;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * The RME page: what is on its way, what went, and what RME said about it.
 */
class RmeController extends Controller
{
    /** What a row of a keuring needs: its machine, customer, werkbon and who did it. */
    private const WITH = ['asset.product.brand', 'asset.customer', 'serviceJob.serviceOrder', 'serviceJob.completedBy'];

    public function index(RmeIndexRequest $request)
    {
        $settings = RmeSetting::current();
        $search = trim((string) $request->validated('zoek'));

        $open = RmeSubmission::query()->with(self::WITH)
            ->whereIn('status', [...RmeSubmission::WAITING, RmeSubmission::SENT, RmeSubmission::REJECTED])
            ->orderBy('due_on')->orderBy('id')
            ->get();

        $accepted = RmeSubmission::query()->with(self::WITH)
            ->where('status', RmeSubmission::ACCEPTED)
            ->when($search !== '', fn (Builder $query) => $this->search($query, $search))
            ->orderByDesc('resolved_at')->orderByDesc('id')
            ->paginate(25, ['*'], 'verwerkt')->withQueryString();

        $batches = $this->batches()->latest('id')->paginate(20, ['*'], 'bestanden')->withQueryString();

        $customers = $this->rmeCustomersOf($open->concat($accepted->items()));
        $linked = $request->validated('report') ? RmeReport::query()->find($request->validated('report')) : null;

        return inertia('Rme/IndexPage', [
            'settings' => [
                'offers_manual' => Gateways::offersManual($settings),
                'environment' => $settings->environment,
                'environment_label' => RmeSetting::environmentName($settings->environment),
                'last_exchange_at' => $settings->last_exchange_at,
                'last_exchange_error' => $settings->last_exchange_error,
                'has_certificate' => RmeCertificate::current() !== null,
            ],
            'submissions' => $open->map(fn (RmeSubmission $submission) => $this->submission($submission, $customers)),
            'accepted' => $accepted->through(fn (RmeSubmission $submission) => $this->submission($submission, $customers)),
            'search' => $search,
            'batches' => $batches->through(fn (RmeBatch $batch) => $this->batch($batch)),
            'unmatchedReports' => RmeReport::query()->whereNull('rme_batch_id')->latest('id')->limit(20)->get()
                ->map(fn (RmeReport $report) => $this->report($report)),
            'linkedReport' => $linked ? $this->report($linked) : null,
            'history' => fn () => $this->history($request),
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

    /**
     * The keuring or the file whose history is open (?keuring= or ?bestand=): what it
     * is, what is in it, and everything that happened to it, newest first.
     */
    private function history(RmeIndexRequest $request): ?array
    {
        if ($id = $request->validated('keuring')) {
            $submission = RmeSubmission::query()->with(self::WITH)->find($id);

            if ($submission === null) {
                return null;
            }

            $batch = $submission->rme_batch_id ? $this->batches()->find($submission->rme_batch_id) : null;

            return [
                'kind' => 'keuring',
                'submission' => $this->submission($submission, $this->rmeCustomersOf(collect([$submission]))),
                'batch' => $batch ? $this->batch($batch) : null,
                'activities' => $this->activitiesOf($submission, $request),
            ];
        }

        if ($id = $request->validated('bestand')) {
            $batch = $this->batches()->find($id);

            if ($batch === null) {
                return null;
            }

            $submissions = $batch->submissions()->with(self::WITH)->orderBy('id')->get();
            $customers = $this->rmeCustomersOf($submissions);

            return [
                'kind' => 'bestand',
                'batch' => $this->batch($batch),
                'submissions' => $submissions->map(fn (RmeSubmission $submission) => $this->submission($submission, $customers)),
                'activities' => $this->activitiesOf($batch, $request),
            ];
        }

        return null;
    }

    /** Files with what a row of one shows: RME's reports, who sent it, how many keuringen RME took in and refused. */
    private function batches(): Builder
    {
        return RmeBatch::query()
            ->with(['reports' => fn ($query) => $query->latest('id'), 'sender:id,name'])
            ->withCount([
                'submissions as accepted_count' => fn (Builder $query) => $query->where('status', RmeSubmission::ACCEPTED),
                'submissions as rejected_count' => fn (Builder $query) => $query->where('status', RmeSubmission::REJECTED),
            ]);
    }

    private function activitiesOf(RmeSubmission|RmeBatch $record, RmeIndexRequest $request): Collection
    {
        return $record->activities()
            ->visibleTo($request->user())
            ->with(['user:id,name', 'fieldChanges'])
            ->orderByDesc('activityables.created_at')
            ->get();
    }

    /**
     * @param  Collection<int, RmeSubmission>  $submissions
     * @return array<int, RmeCustomer> by customer id
     */
    private function rmeCustomersOf(Collection $submissions): array
    {
        $ids = $submissions->map(fn (RmeSubmission $submission) => $submission->asset?->resolvedCustomer()?->id)->filter()->unique();

        return RmeCustomer::query()->whereIn('customer_id', $ids)->get()->keyBy('customer_id')->all();
    }

    /** A processed keuring by its machine's serial number, its customer or its werkbon. */
    private function search(Builder $query, string $search): void
    {
        $like = '%' . addcslashes($search, '%_\\') . '%';
        $service_order_id = ServiceOrder::idFromNumber($search);

        $query->where(fn (Builder $query) => $query
            ->whereHas('asset', fn (Builder $asset) => $asset
                ->where('serial_number', 'like', $like)
                ->orWhereHas('customer', fn (Builder $customer) => $customer->where('name', 'like', $like)))
            ->when($service_order_id, fn (Builder $query, int $id) => $query
                ->orWhereHas('serviceJob', fn (Builder $job) => $job->where('service_order_id', $id))));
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
            'status_label' => RmeSubmission::LABELS[$submission->status] ?? $submission->status,
            'process' => $submission->process?->label(),
            'held_reason' => $submission->held_reason,
            'result_message' => $submission->result_message,
            'inspected_on' => $submission->inspected_on?->toDateString(),
            'due_on' => $submission->due_on?->toDateString(),
            'resolved_at' => $submission->resolved_at,
            'technician' => $submission->serviceJob?->completedBy?->name,
            'batch_id' => $submission->rme_batch_id,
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

    private function batch(RmeBatch $batch): array
    {
        return [
            'id' => $batch->id,
            'process' => $batch->process->label(),
            'reference' => $batch->reference,
            'filename' => $batch->filename,
            'status' => $batch->status,
            'status_label' => RmeBatch::LABELS[$batch->status] ?? $batch->status,
            'environment' => $batch->environment,
            'record_count' => $batch->record_count,
            'records' => Counted::of((int) $batch->record_count, 'keuring', 'keuringen'),
            'accepted_count' => $batch->accepted_count,
            'rejected_count' => $batch->rejected_count,
            'created_at' => $batch->created_at,
            'sent_at' => $batch->sent_at,
            'sent_by' => $batch->sender?->name,
            'error' => $batch->error,
            'reports' => $batch->reports->map(fn (RmeReport $report) => $this->report($report)),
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
