<?php

namespace App\Http\Controllers;

use App\Http\Requests\ModuleFieldUpdateRequest;
use Illuminate\Support\Facades\DB;

/** The one route every module block on a record's page saves through. */
class ModuleFieldController extends Controller
{
    public function update(ModuleFieldUpdateRequest $request)
    {
        DB::transaction(fn () => $request->block()->save($request->record(), $request->validated()));

        return back()->with('success', $request->block()->title() . ' opgeslagen');
    }
}
