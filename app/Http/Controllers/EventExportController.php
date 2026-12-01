<?php

namespace App\Http\Controllers;

use App\Http\Requests\EventExportRequest;
use App\Services\PlannerExportService;
use App\Support\Spreadsheets\XlsxDownload;
use Carbon\Carbon;

class EventExportController extends Controller
{
    public function __invoke(EventExportRequest $request, PlannerExportService $service)
    {
        $spreadsheet = $service->build(
            array_map('intval', $request->validated('user_ids')),
            $request->validated('start'),
            $request->validated('end'),
            $request->validated('tz') ?: config('app.display_timezone'),
        );

        $filename = 'planning-export ' . Carbon::parse($request->validated('start'))->format('d-m-Y')
            . ' tot ' . Carbon::parse($request->validated('end'))->format('d-m-Y') . '.xlsx';

        return XlsxDownload::response($spreadsheet, $filename);
    }
}
