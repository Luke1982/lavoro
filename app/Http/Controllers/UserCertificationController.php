<?php

namespace App\Http\Controllers;

use App\Domain\Signals\Signals;
use App\Domain\Signals\Users\UserCertificationChanged;
use App\Http\Requests\UserCertificationDestroyRequest;
use App\Http\Requests\UserCertificationStoreRequest;
use App\Http\Requests\UserCertificationUpdateRequest;
use App\Models\Certification;
use App\Models\User;
use Illuminate\Http\RedirectResponse;

/**
 * Grants, renews and revokes one person's certifications. The widget reloads
 * only its own props, so the change on screen is the confirmation, not a flash.
 */
class UserCertificationController extends Controller
{
    public function store(UserCertificationStoreRequest $request, User $user): RedirectResponse
    {
        $certification = Certification::findOrFail($request->validated('certification_id'));
        $valid_until = $request->validated('valid_until');

        $user->certifications()->attach($certification->id, ['valid_until' => $valid_until]);

        Signals::dispatch(UserCertificationChanged::granted($user, $certification, $valid_until));

        return back();
    }

    public function update(UserCertificationUpdateRequest $request, User $user, Certification $certification): RedirectResponse
    {
        $previous_valid_until = $this->heldUntil($user, $certification);
        $valid_until = $request->validated('valid_until');

        if ($valid_until !== $previous_valid_until) {
            $user->certifications()->updateExistingPivot($certification->id, ['valid_until' => $valid_until]);

            Signals::dispatch(UserCertificationChanged::renewed($user, $certification, $previous_valid_until, $valid_until));
        }

        return back();
    }

    public function destroy(UserCertificationDestroyRequest $request, User $user, Certification $certification): RedirectResponse
    {
        $previous_valid_until = $this->heldUntil($user, $certification);

        $user->certifications()->detach($certification->id);

        Signals::dispatch(UserCertificationChanged::revoked($user, $certification, $previous_valid_until));

        return back();
    }

    /** The date the person's certification runs out; not found when they do not hold it. */
    private function heldUntil(User $user, Certification $certification): ?string
    {
        return $user->certifications()->whereKey($certification->id)->firstOrFail()->pivot->valid_until;
    }
}
