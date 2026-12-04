<?php

namespace App\Http\Controllers\Admin;

use App\Domain\Certifications\CertifiedWork;
use App\Domain\Faults\FaultBlocking;
use App\Domain\ServiceOrders\ClosingMinimums;
use App\Domain\ServiceOrders\DailyPhotos;
use App\Enums\DailyPhotosEnforcement;
use App\Enums\RemarksAndPhotosLayout;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\UpdateAppointmentReminderRequest;
use App\Http\Requests\Admin\UpdateBooleanSettingRequest;
use App\Http\Requests\Admin\UpdateDailyPhotosRequest;
use App\Http\Requests\Admin\UpdateFaultBlockingRequest;
use App\Http\Requests\Admin\UpdateLocationTrackingSettingsRequest;
use App\Http\Requests\Admin\UpdateMapDueColorsRequest;
use App\Http\Requests\Admin\UpdateRemarksAndPhotosLayoutRequest;
use App\Http\Requests\Admin\UpdateServiceOrderClosingTextRequest;
use App\Http\Requests\Admin\UpdateServiceOrderMinimumsRequest;
use App\Models\GeneralSetting;
use App\Services\AppointmentReminders;
use App\Support\MapDueColors;
use App\Support\ServiceOrderClosingText;
use App\Support\UpcomingContractAssets;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

class GeneralSettingsController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('Admin/GeneralSettingsPage', [
            'locationTracking' => [
                'start' => GeneralSetting::get('location_tracking_start', '07:00'),
                'end' => GeneralSetting::get('location_tracking_end', '18:00'),
                'days' => array_map(
                    'intval',
                    explode(',', GeneralSetting::get('location_tracking_days', '1,2,3,4,5'))
                ),
            ],
            'serviceOrderClosingText' => ServiceOrderClosingText::html() ?? '',
            'allowOverrideUnavailability' => GeneralSetting::get('allow_override_unavailability', '0') === '1',
            'serviceOrderMinimums' => ClosingMinimums::forSettings(),
            'remarksAndPhotosLayout' => RemarksAndPhotosLayout::current(),
            'remarksAndPhotosLayouts' => RemarksAndPhotosLayout::comboBoxArray(),
            'mapDueColors' => MapDueColors::get(),
            'mapDueColorsDefaults' => MapDueColors::defaults(),
            'upcomingHideContractAssets' => UpcomingContractAssets::hiddenForEveryone(),
            'appointmentReminderMinutes' => AppointmentReminders::leadMinutes(),
            'dailyPhotos' => DailyPhotos::forSettings(),
            'dailyPhotosEnforcements' => DailyPhotosEnforcement::comboBoxArray(),
            'certificationsRestrict' => CertifiedWork::restricts(),
            'faultBlocking' => FaultBlocking::forSettings(),
        ]);
    }

    public function updateFaultBlocking(UpdateFaultBlockingRequest $request): RedirectResponse
    {
        FaultBlocking::save($request->boolean('enabled'), $request->validated('outcomes', []));

        return redirect()->back()->with('success', 'Instellingen opgeslagen.');
    }

    public function updateDailyPhotos(UpdateDailyPhotosRequest $request): RedirectResponse
    {
        DailyPhotos::save($request->integer('minimum'), $request->enum('enforcement', DailyPhotosEnforcement::class));

        return redirect()->back()->with('success', 'Instellingen opgeslagen.');
    }

    public function updateAppointmentReminder(UpdateAppointmentReminderRequest $request): RedirectResponse
    {
        AppointmentReminders::saveLeadMinutes($request->validated('minutes'));

        return redirect()->back()->with('success', 'Instellingen opgeslagen.');
    }

    public function updateServiceOrderClosingText(UpdateServiceOrderClosingTextRequest $request): RedirectResponse
    {
        ServiceOrderClosingText::save($request->validated('serviceorder_closing_text'));

        return redirect()->back()->with('success', 'Instellingen opgeslagen.');
    }

    public function updateLocationTracking(UpdateLocationTrackingSettingsRequest $request): RedirectResponse
    {
        $data = $request->validated();

        GeneralSetting::set('location_tracking_start', $data['start']);
        GeneralSetting::set('location_tracking_end', $data['end']);
        GeneralSetting::set('location_tracking_days', implode(',', $data['days']));

        return redirect()->back()->with('success', 'Instellingen opgeslagen.');
    }

    public function updateAllowOverrideUnavailability(UpdateBooleanSettingRequest $request): RedirectResponse
    {
        GeneralSetting::set('allow_override_unavailability', $request->validated()['value'] ? '1' : '0');

        return redirect()->back()->with('success', 'Instellingen opgeslagen.');
    }

    public function updateServiceOrderMinimums(UpdateServiceOrderMinimumsRequest $request): RedirectResponse
    {
        ClosingMinimums::save($request->validated());

        return redirect()->back()->with('success', 'Instellingen opgeslagen.');
    }

    public function updateRemarksAndPhotosLayout(UpdateRemarksAndPhotosLayoutRequest $request): RedirectResponse
    {
        $request->layout()->save();

        return redirect()->back()->with('success', 'Instellingen opgeslagen.');
    }

    public function updateUpcomingContractAssets(UpdateBooleanSettingRequest $request): RedirectResponse
    {
        UpcomingContractAssets::hideForEveryone($request->validated('value'));

        return redirect()->back()->with('success', 'Instellingen opgeslagen.');
    }

    public function updateCertificationRestriction(UpdateBooleanSettingRequest $request): RedirectResponse
    {
        CertifiedWork::restrict($request->validated('value'));

        return redirect()->back()->with('success', 'Instellingen opgeslagen.');
    }

    public function updateMapDueColors(UpdateMapDueColorsRequest $request): RedirectResponse
    {
        MapDueColors::save($request->validated());

        return redirect()->back()->with('success', 'Instellingen opgeslagen.');
    }
}
