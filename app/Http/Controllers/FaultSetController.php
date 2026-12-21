<?php

namespace App\Http\Controllers;

use App\Domain\Faults\FaultBlocking;
use App\Domain\Faults\FaultCanvas;
use App\Domain\Faults\FaultConfig;
use App\Domain\Faults\FaultEvaluator;
use App\Domain\Faults\FaultNumber;
use App\Domain\Faults\FaultSets;
use App\Http\Requests\Faults\FaultCanvasUpdateRequest;
use App\Http\Requests\Faults\FaultSetDestroyRequest;
use App\Http\Requests\Faults\FaultSetReadRequest;
use App\Http\Requests\Faults\FaultSetStoreUpdateRequest;
use App\Http\Requests\Faults\FaultTrialRequest;
use App\Models\FaultSet;
use App\Models\MeasurementUnit;
use App\Models\Product;
use App\Models\ProductType;
use App\Models\ServiceCheck;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Collection;
use Inertia\Response;

/**
 * Maximale afwijkingen: sets of maximum faults, each for product types or
 * single products, drawn on a canvas with groups that share one fault and
 * comparisons between loose keurpunten or between groups.
 */
class FaultSetController extends Controller
{
    public function index(FaultSetReadRequest $request): Response
    {
        return inertia('FaultSets/IndexPage', [
            'faultSets' => FaultSet::query()
                ->with(['productTypes:id,name', 'products.brand'])
                ->withCount(['faultGroups', 'faultComparisons'])
                ->orderBy('name')
                ->get()
                ->map(fn (FaultSet $set) => [
                    'id' => $set->id,
                    'name' => $set->name,
                    'product_types' => $set->productTypes->map(fn (ProductType $type) => ['id' => $type->id, 'name' => $type->name])->values(),
                    'products' => $this->products($set),
                    'groups_count' => $set->fault_groups_count,
                    'comparisons_count' => $set->fault_comparisons_count,
                    'numeric_checks_count' => $set->numericChecksQuery()->count(),
                ]),
            'productTypes' => $this->productTypesWithSet(),
            'productType' => $request->integer('productType') ?: null,
            'canCreate' => $request->user()->can('create', FaultSet::class),
        ]);
    }

    public function store(FaultSetStoreUpdateRequest $request, FaultSets $sets): RedirectResponse
    {
        $set = $sets->create($request->validated('name'), $request->productTypeIds(), $request->productIds());

        return redirect()->route('faultsets.show', $set)->with('success', 'Set aangemaakt');
    }

    public function show(FaultSetReadRequest $request, FaultSet $faultset, FaultCanvas $canvas): Response
    {
        $faultset->load(['productTypes:id,name', 'products.brand']);
        $user = $request->user();

        return inertia('FaultSets/ShowPage', [
            'faultSet' => [
                'id' => $faultset->id,
                'name' => $faultset->name,
                'product_type_ids' => $faultset->productTypes->pluck('id')->values(),
                'products' => $this->products($faultset),
            ],
            'canvas' => $canvas->forEditor($faultset),
            'productTypes' => $this->productTypesWithSet(),
            'units' => MeasurementUnit::options(),
            'canUpdate' => $user->can('update', FaultSet::class),
            'canUpdateChecks' => $user->can('update', ServiceCheck::class),
            'canDelete' => $user->can('delete', FaultSet::class),
            'blockedOutcomes' => FaultBlocking::blockedValues(),
        ]);
    }

    public function update(FaultSetStoreUpdateRequest $request, FaultSet $faultset, FaultSets $sets): RedirectResponse
    {
        $sets->update($faultset, $request->validated('name'), $request->productTypeIds(), $request->productIds());

        return redirect()->back()->with('success', 'Set bijgewerkt');
    }

    public function destroy(FaultSetDestroyRequest $request, FaultSet $faultset, FaultSets $sets): RedirectResponse
    {
        $sets->remove($faultset);

        return redirect()->route('faultsets.index')->with('success', 'Set verwijderd');
    }

    public function updateCanvas(FaultCanvasUpdateRequest $request, FaultSet $faultset, FaultCanvas $canvas): RedirectResponse
    {
        $canvas->save($faultset, $request->validated());

        return redirect()->back()->with('success', 'Maximale afwijkingen opgeslagen');
    }

    public function trial(FaultTrialRequest $request, FaultSet $faultset, FaultEvaluator $evaluator): JsonResponse
    {
        $readings = collect($request->validated('readings') ?? [])
            ->mapWithKeys(fn ($value, $id) => [(int) $id => FaultNumber::parse($value)])
            ->all();

        return response()->json($evaluator->evaluate(
            FaultConfig::fromCanvas($faultset, $request->validated()),
            $readings,
        ));
    }

    /** From a product type to its set; one without a set opens the list with a new set for it. */
    public function forProductType(FaultSetReadRequest $request, ProductType $producttype): RedirectResponse
    {
        $set = FaultSet::forProductType($producttype);

        return $set
            ? redirect()->route('faultsets.show', $set)
            : redirect()->route('faultsets.index', ['productType' => $producttype->id]);
    }

    /** Its single products as the combobox shows them: [{ id, name }]. */
    private function products(FaultSet $set): Collection
    {
        return $set->products->map(fn (Product $product) => ['id' => $product->id, 'name' => $product->display_name])->values();
    }

    /** Every product type with its path, and the set it is in if any: a product type has one set. */
    private function productTypesWithSet(): array
    {
        $sets = FaultSet::with('productTypes:id')->get(['id', 'name'])
            ->map(fn (FaultSet $set) => $set->productTypes
                ->mapWithKeys(fn (ProductType $type) => [$type->id => ['id' => $set->id, 'name' => $set->name]]))
            ->collapseWithKeys();

        return array_map(fn (array $type) => [...$type, 'fault_set' => $sets[$type['id']] ?? null], ProductType::flatListWithPath());
    }
}
