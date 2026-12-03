<?php

namespace App\Http\Controllers;

use App\Http\Requests\CertificationDeleteRequest;
use App\Http\Requests\CertificationReadRequest;
use App\Http\Requests\CertificationStoreUpdateRequest;
use App\Models\Certification;
use App\Models\Product;
use App\Models\ProductType;

class CertificationController extends Controller
{
    public function index(CertificationReadRequest $request)
    {
        $type_paths = ProductType::pathMap();

        $certifications = Certification::orderBy('name')
            ->with([
                'users' => fn ($query) => $query->select('users.id', 'users.name')->orderBy('users.name'),
                'productTypes:product_types.id',
                'products.brand',
            ])
            ->get()
            ->map(fn (Certification $certification) => [
                'id' => $certification->id,
                'name' => $certification->name,
                'description' => $certification->description,
                'users' => $certification->users->map(fn ($holder) => [
                    'id' => $holder->id,
                    'name' => $holder->name,
                    'valid_until' => $holder->pivot->valid_until,
                ]),
                'product_types' => $certification->productTypes
                    ->map(fn (ProductType $type) => ['id' => $type->id, 'name' => $type_paths[$type->id] ?? $type->name])
                    ->sortBy('name')->values(),
                'products' => $certification->products
                    ->map(fn (Product $product) => ['id' => $product->id, 'name' => $product->display_name])
                    ->sortBy('name')->values(),
            ]);

        return inertia('Certifications/IndexPage', [
            'certifications' => $certifications,
            'productTypes' => ProductType::flatListWithPath(),
        ]);
    }

    public function store(CertificationStoreUpdateRequest $request)
    {
        Certification::create($request->validated());

        return redirect()->back()->with('success', 'Certificering is aangemaakt');
    }

    public function update(CertificationStoreUpdateRequest $request, Certification $certification)
    {
        $certification->update($request->validated());

        return redirect()->back()->with('success', 'Certificering is bijgewerkt');
    }

    public function destroy(CertificationDeleteRequest $request, Certification $certification)
    {
        $certification->delete();

        return redirect()->back()->with('success', 'Certificering is verwijderd');
    }
}
