<?php

namespace App\Http\Controllers\Rme;

use App\Domain\Rme\Gateways;
use App\Domain\Signals\Rme\RmeCertificateRemoved;
use App\Domain\Signals\Rme\RmeCertificateUploaded;
use App\Domain\Signals\Signals;
use App\Enums\ServiceJobOutcomes;
use App\Http\Controllers\Controller;
use App\Http\Requests\Rme\RmeCertificateStoreRequest;
use App\Http\Requests\Rme\RmeManageRequest;
use App\Http\Requests\Rme\RmeSettingUpdateRequest;
use App\Http\Requests\Rme\RmeTechnicianStoreRequest;
use App\Models\Rme\RmeCertificate;
use App\Models\Rme\RmeSetting;
use App\Models\Rme\RmeTechnician;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * How this customer reaches RME: WEBREB or the RME-API, the RDW certificate,
 * production or acceptance, which outcomes go, and the keurmeesters as RME knows
 * them (a name for WEBREB, an ID for the API). What a product, customer or
 * machine needs is set on its own page (the RME blocks).
 */
class RmeSettingsController extends Controller
{
    public function index(RmeManageRequest $request)
    {
        $settings = RmeSetting::current();
        $certificate = RmeCertificate::current()?->load('uploader:id,name');
        $technicians = RmeTechnician::query()->get()->keyBy('user_id');

        return inertia('Rme/SettingsPage', [
            'settings' => $settings->only(['gateway', 'environment', 'trigger_outcomes']),
            'gateways' => Gateways::options(),
            'environments' => collect(RmeSetting::ENVIRONMENTS)->map(fn ($name, $id) => ['id' => $id, 'name' => $name])->values(),
            'outcomes' => collect([ServiceJobOutcomes::goedkeur, ServiceJobOutcomes::reparatie, ServiceJobOutcomes::tijdelijk_goedkeur])
                ->map(fn (ServiceJobOutcomes $outcome) => ['id' => $outcome->value, 'name' => $outcome->value]),
            'certificate' => $certificate ? [
                'filename' => $certificate->filename,
                'subject' => $certificate->subject,
                'issuer' => $certificate->issuer,
                'valid_from' => $certificate->valid_from,
                'valid_until' => $certificate->valid_until,
                'uploaded_by' => $certificate->uploader?->name,
                'uploaded_at' => $certificate->created_at,
            ] : null,
            'activities' => $settings->activities()
                ->visibleTo($request->user())
                ->with(['user:id,name', 'fieldChanges'])
                ->orderByDesc('activityables.created_at')
                ->get(),
            'technicians' => User::query()->orderBy('name')->get(['id', 'name'])
                ->map(fn (User $user) => [
                    'id' => $user->id,
                    'name' => $user->name,
                    'rme_name' => $technicians->get($user->id)?->name,
                    'rme_code' => $technicians->get($user->id)?->code,
                ]),
        ]);
    }

    public function update(RmeSettingUpdateRequest $request)
    {
        RmeSetting::current()->update($request->validated());

        return back()->with('success', 'RME-instellingen opgeslagen');
    }

    /** A new certificate replaces the old one, which is gone for good. */
    public function storeCertificate(RmeCertificateStoreRequest $request)
    {
        $file = $request->file('certificate');
        $read = $request->read;

        DB::transaction(function () use ($request, $file, $read) {
            RmeCertificate::query()->delete();

            $certificate = RmeCertificate::create([
                'filename' => $file->getClientOriginalName(),
                'contents' => base64_encode($file->get()),
                'password' => $request->input('password'),
                'subject' => $read->subject(),
                'issuer' => $read->issuer(),
                'valid_from' => $read->validFrom(),
                'valid_until' => $read->validUntil(),
                'fingerprint' => $read->fingerprint(),
                'uploaded_by' => $request->user()->id,
            ]);

            Signals::dispatch(new RmeCertificateUploaded(RmeSetting::current(), $certificate));
        });

        return back()->with('success', 'Certificaat opgeslagen, geldig tot ' . $read->validUntil()->format('d-m-Y') . '.');
    }

    public function destroyCertificate(RmeManageRequest $request)
    {
        DB::transaction(fn () => RmeCertificate::query()->get()->each(function (RmeCertificate $certificate) {
            $certificate->delete();
            Signals::dispatch(new RmeCertificateRemoved(RmeSetting::current(), $certificate));
        }));

        return back()->with('success', 'Certificaat verwijderd');
    }

    public function check(RmeManageRequest $request)
    {
        return back()->with('success', Gateways::for(RmeSetting::current())->check());
    }

    /** An empty name puts them back on their own; with neither name nor ID the row goes. */
    public function updateTechnician(RmeTechnicianStoreRequest $request, User $user)
    {
        $technician = RmeTechnician::query()->firstOrNew(['user_id' => $user->id]);
        $technician->fill(array_map(fn ($value) => blank($value) ? null : $value, $request->validated()));

        if (blank($technician->name) && blank($technician->code)) {
            $technician->exists && $technician->delete();
        } else {
            $technician->save();
        }

        return back()->with('success', 'Keurmeester voor RME opgeslagen');
    }
}
