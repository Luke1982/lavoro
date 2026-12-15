<?php

namespace App\Http\Controllers;

use App\Http\Requests\ToolReadRequest;
use App\Models\Tool;
use App\Support\ToolLabel;

class ToolLabelController extends Controller
{
    /** The sticker for a tool, as a PDF that stays sharp on any label printer. */
    public function show(ToolReadRequest $request, Tool $tool)
    {
        return ToolLabel::pdf($tool)
            ->download('etiket-' . preg_replace('/[^A-Za-z0-9_-]+/', '-', $tool->code) . '.pdf');
    }
}
