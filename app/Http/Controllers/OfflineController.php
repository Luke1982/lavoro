<?php

namespace App\Http\Controllers;

use App\Domain\Offline\OfflineDay;
use App\Domain\Offline\OfflineMaterials;
use App\Domain\Offline\OfflineProducts;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Requests\OfflineDayRequest;
use App\Http\Requests\OfflineMaterialsRequest;
use App\Http\Requests\OfflineProductsRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class OfflineController extends Controller
{
    /** The addresses of today's werkbonnen, keuringen and storingen for this mechanic. */
    public function day(OfflineDayRequest $request): JsonResponse
    {
        return response()->json(OfflineDay::for($request->user()));
    }

    /** The material list for scanning on the phone: whole, or what changed since the last one. */
    public function materials(OfflineMaterialsRequest $request): JsonResponse
    {
        return response()->json(OfflineMaterials::since($request->date('since')));
    }

    /** The product codes and the tasks that deliver them, for scanning on the phone. */
    public function products(OfflineProductsRequest $request): JsonResponse
    {
        return response()->json(OfflineProducts::since($request->date('since'), $request->user()));
    }

    /**
     * The page a phone shows when it starts without internet: the app itself and
     * nothing of anybody's data, so it may be kept by the service worker and
     * shown to whoever opens the app. The app then looks in this login's own
     * storage for the page that was asked for.
     */
    public function shell(Request $request): Response
    {
        $page = [
            'component' => 'Offline/ShellPage',
            'props' => [
                'errors' => (object) [],
                'auth' => ['user' => null, 'permissions' => [], 'isAdmin' => false, 'isSuperAdmin' => false, 'can' => []],
                'flash' => ['success' => null, 'error' => null, 'warning' => null, 'extra' => null],
                'title' => 'Lavoro',
            ],
            'url' => '/offline-shell',
            'version' => app(HandleInertiaRequests::class)->version($request),
            'clearHistory' => false,
            'encryptHistory' => false,
        ];

        return response()
            ->view('app', ['page' => $page])
            ->header('Cache-Control', 'no-store');
    }
}
