<?php

namespace App\Http\Controllers;

use App\Domain\Dashboard\DashboardWidgets;
use App\Http\Requests\Dashboard\DashboardLayoutResetRequest;
use App\Http\Requests\Dashboard\DashboardLayoutUpdateRequest;
use Illuminate\Http\JsonResponse;

/**
 * Where somebody put the tiles on their dashboard. Only ever their own: the
 * person is the one signed in, never a number the screen sends.
 */
class DashboardLayoutController extends Controller
{
    public function update(DashboardLayoutUpdateRequest $request, DashboardWidgets $widgets): JsonResponse
    {
        $widgets->store($request->user(), $request->tiles());

        return response()->json(['tiles' => $widgets->layoutFor($request->user())]);
    }

    public function destroy(DashboardLayoutResetRequest $request, DashboardWidgets $widgets): JsonResponse
    {
        $widgets->forget($request->user());

        return response()->json(['tiles' => $widgets->standardLayout($request->user())]);
    }
}
