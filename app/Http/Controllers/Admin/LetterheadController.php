<?php

namespace App\Http\Controllers\Admin;

use App\Domain\Letterhead\Letterhead;
use App\Domain\Letterhead\LetterheadKind;
use App\Http\Controllers\Controller;
use App\Http\Requests\LetterheadImageStoreRequest;
use App\Http\Requests\LetterheadPreviewRequest;
use App\Http\Requests\LetterheadReadRequest;
use App\Http\Requests\LetterheadUpdateRequest;
use App\Models\Company;
use App\Models\LetterheadImage;
use App\Support\PdfDocument;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Response as HttpResponse;
use Inertia\Inertia;
use Inertia\Response;

class LetterheadController extends Controller
{
    public function show(LetterheadReadRequest $request, LetterheadKind $kind): Response
    {
        $layout = Letterhead::current($kind);
        $company = Company::main();

        return Inertia::render('Admin/Letterhead/EditPage', [
            'kind' => $kind->value,
            'kinds' => collect(LetterheadKind::cases())->map(fn (LetterheadKind $case) => ['value' => $case->value, 'label' => $case->label()]),
            'width' => $kind->width(),
            'paper' => $kind->page(),
            'designed' => Letterhead::designed($kind) !== null,
            'layout' => $layout,
            'images' => Letterhead::images($layout)->values()->map(fn (LetterheadImage $image) => $this->describeImage($image)),
            'placeholders' => Letterhead::placeholders($kind),
            'values' => Letterhead::values($company, $this->documentValues($kind)),
            'logoUrl' => $company?->logoFile() ? route('files.companyLogo', $company) : null,
        ]);
    }

    public function update(LetterheadUpdateRequest $request, LetterheadKind $kind): RedirectResponse
    {
        Letterhead::save($kind, $request->validated('layout'));

        return redirect()->back()->with('success', 'Briefpapier opgeslagen.');
    }

    /** The letterhead as it is not saved yet, around a sample: a mail as HTML, a document as a PDF. */
    public function preview(LetterheadPreviewRequest $request, LetterheadKind $kind): HttpResponse
    {
        $data = ['letterhead' => Letterhead::normalize($request->validated('layout'))];

        if (!$kind->isPdf()) {
            return response(view('emails.letterhead-preview', $data)->render(), 200, ['Content-Type' => 'text/html']);
        }

        $pdf = PdfDocument::onLetterhead('pdf.letterhead-preview', [...$data, 'letterhead_values' => $this->documentValues($kind)], $kind);

        return response($pdf->output(), 200, ['Content-Type' => 'application/pdf']);
    }

    public function storeImage(LetterheadImageStoreRequest $request): JsonResponse
    {
        return response()->json($this->describeImage(LetterheadImage::upload($request->file('image'))), 201);
    }

    /**
     * What the latest real document fills in, so the design shows real data;
     * without one, each placeholder's name between brackets.
     *
     * @return array<string, ?string>
     */
    private function documentValues(LetterheadKind $kind): array
    {
        $document = $kind->document();

        if ($document === null) {
            return [];
        }

        return $document::sample()?->values() ?? array_map(fn (string $label) => '[' . $label . ']', $document::placeholders());
    }

    /** @return array{id: int, url: string, width: int} */
    private function describeImage(LetterheadImage $image): array
    {
        return [
            'id' => $image->id,
            'url' => route('files.letterheadImage', $image),
            'width' => $image->width,
        ];
    }
}
