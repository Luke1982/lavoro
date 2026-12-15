<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

abstract class Controller
{
    /**
     * The answer to a save that made something. Who asks for JSON gets the new
     * id with the message: a phone sending what it kept without internet puts
     * the id in place of the temporary one in the saves still waiting, and the
     * assistant (RouteRunner) reports the message. A screen goes back to its
     * page with the message.
     */
    protected function created(Request $request, int $id, string $message): JsonResponse|RedirectResponse
    {
        return $request->expectsJson()
            ? response()->json(['id' => $id, 'message' => $message], 201)
            : redirect()->back()->with('success', $message);
    }
}
