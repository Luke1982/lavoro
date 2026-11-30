<?php

namespace App\Http\Controllers\Admin;

use App\Domain\Mail\Layout\EmailLayout;
use App\Http\Controllers\Controller;
use App\Http\Requests\EmailImageStoreRequest;
use App\Http\Requests\EmailLayoutPreviewRequest;
use App\Http\Requests\EmailLayoutReadRequest;
use App\Http\Requests\EmailLayoutUpdateRequest;
use App\Models\Company;
use App\Models\EmailImage;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

class EmailLayoutController extends Controller
{
    private const PREVIEW_BODY = '<p>Beste klant,</p><p>Hier staat de tekst van de e-mail zelf: een afspraakbevestiging,'
        . ' een werkbon of een offerte. Daaromheen staan de kop en de voet.</p>'
        . '<p>Met vriendelijke groet,</p>';

    public function show(EmailLayoutReadRequest $request): Response
    {
        $layout = EmailLayout::current();
        $company = Company::main();

        return Inertia::render('Admin/EmailLayout/EditPage', [
            'layout' => $layout,
            'images' => EmailLayout::images($layout)->values()->map(fn (EmailImage $image) => $this->describeImage($image)),
            'placeholders' => EmailLayout::placeholders(),
            'values' => EmailLayout::values($company),
            'logoUrl' => $company?->logoFile() ? route('files.companyLogo', $company) : null,
        ]);
    }

    public function update(EmailLayoutUpdateRequest $request): RedirectResponse
    {
        EmailLayout::save($request->validated('layout'));

        return redirect()->back()->with('success', 'Opmaak van de e-mails opgeslagen.');
    }

    public function preview(EmailLayoutPreviewRequest $request): JsonResponse
    {
        return response()->json([
            'html' => view('emails.standard_email', [
                'body' => self::PREVIEW_BODY,
                'email_layout' => EmailLayout::normalize($request->validated('layout')),
            ])->render(),
        ]);
    }

    public function storeImage(EmailImageStoreRequest $request): JsonResponse
    {
        return response()->json($this->describeImage(EmailImage::upload($request->file('image'))), 201);
    }

    /** @return array{id: int, url: string, width: int} */
    private function describeImage(EmailImage $image): array
    {
        return [
            'id' => $image->id,
            'url' => route('files.emailImage', $image),
            'width' => $image->width,
        ];
    }
}
