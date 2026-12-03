<?php

namespace App\Http\Controllers;

use App\Domain\Search\SearchTerm;
use App\Enums\ServiceCheckTypes;
use App\Http\Requests\ServiceCheckDestroyRequest;
use App\Http\Requests\ServiceCheckReadRequest;
use App\Http\Requests\ServiceCheckReorderRequest;
use App\Http\Requests\ServiceCheckStoreUpdateRequest;
use App\Models\MeasurementUnit;
use App\Models\ProductType;
use App\Models\ServiceCheck;
use App\Models\ServiceCheckGroup;
use Illuminate\Support\Facades\DB;

class ServiceCheckController extends Controller
{
    /**
     * Keurpunten, all of them or those of one product type, in their order: the
     * page groups them by keurpuntgroep and reorders them by dragging, so there
     * are no pages to split them over.
     */
    public function index(ServiceCheckReadRequest $request)
    {
        $search = (string) $request->get('search', '');
        $product_type_id = $request->filled('onlyType') ? (int) $request->get('onlyType') : null;
        $query = ServiceCheck::with(['productTypes:id,name', 'values', 'group']);

        if ($search !== '') {
            $query->where('name', 'like', SearchTerm::like($search));
        }

        if ($product_type_id !== null) {
            $query->whereHas('productTypes', fn ($q) => $q->where('product_types.id', $product_type_id));
        }

        return inertia('ServiceChecks/IndexPage', [
            'serviceChecks' => $query->orderBy('order')->orderBy('id')->get(),
            'productTypes' => ProductType::flatListWithPath(),
            'units' => MeasurementUnit::orderBy('symbol')->get(['id', 'symbol'])
                ->map(fn (MeasurementUnit $unit) => ['id' => $unit->id, 'name' => $unit->symbol]),
            'usedProductTypeIds' => DB::table('producttypeables')
                ->where('producttypeable_type', ServiceCheck::class)
                ->distinct()
                ->pluck('product_type_id'),
            'groups' => ServiceCheckGroup::with('productTypes:id,name')->orderBy('order')->get(),
            'serviceCheckTypes' => ServiceCheckTypes::assocArray(),
            'serviceCheckTypesWithOptions' => ServiceCheckTypes::getTypesWithOptions(),
            'search' => $search,
            'onlyType' => $product_type_id,
            'canCreate' => $request->user()->can('create', ServiceCheck::class),
            'canUpdate' => $request->user()->can('update', ServiceCheck::class),
            'canDelete' => $request->user()->can('delete', ServiceCheck::class),
        ]);
    }

    /**
     * The dropped list takes the places its keurpunten held between them, so
     * keurpunten of other product types keep theirs.
     */
    public function reorder(ServiceCheckReorderRequest $request)
    {
        $ids = array_map('intval', $request->validated('ids'));
        $group_id = $request->validated('service_check_group_id');
        $checks = ServiceCheck::whereIn('id', $ids)->get()->keyBy('id');
        $slots = $checks->pluck('order')->map(fn ($order) => (int) $order)->sort()->values();

        if ($slots->unique()->count() < $slots->count()) {
            $start = (int) $slots->first();
            $slots = collect(range($start, $start + count($ids) - 1));
        }

        DB::transaction(function () use ($ids, $checks, $slots, $group_id) {
            foreach ($ids as $position => $id) {
                $checks[$id]->update([
                    'order' => $slots[$position],
                    'service_check_group_id' => $group_id,
                ]);
            }
        });

        return redirect()->back();
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(ServiceCheckStoreUpdateRequest $request)
    {
        $data = $this->withNominalOnlyForNumbers($request->validated());
        $productTypeIds = $data['product_type_ids'] ?? [];
        unset($data['product_type_ids']);
        $highestorder = ServiceCheck::whereHas('productTypes', function ($q) use ($productTypeIds) {
            if (count($productTypeIds)) {
                $q->whereIn('product_types.id', $productTypeIds);
            }
        })->max('order') ?? 0;
        $data['order'] = $highestorder + 1;

        $sc = ServiceCheck::create($data);
        if (count($productTypeIds)) {
            $sc->productTypes()->sync($productTypeIds);
        }
        $sc->load('productTypes', 'values', 'group');

        return redirect()->back()->with('success', 'Controlepunt is gemaakt');
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(ServiceCheckStoreUpdateRequest $request, ServiceCheck $servicecheck)
    {
        $data = $this->withNominalOnlyForNumbers($request->validated());
        $productTypeIds = $data['product_type_ids'] ?? [];
        unset($data['product_type_ids']);
        $servicecheck->update($data);
        if (!is_null($productTypeIds)) {
            $servicecheck->productTypes()->sync($productTypeIds);
        }
        $servicecheck->load('productTypes', 'values', 'group');

        return redirect()->back()->with('success', 'Controlepunt is aangepast');
    }

    /** A keurpunt that stops being a number loses its nominal value and unit. */
    private function withNominalOnlyForNumbers(array $data): array
    {
        if ($data['type'] !== ServiceCheckTypes::number->name) {
            $data['nominal'] = null;
            $data['measurement_unit_id'] = null;
        }

        return $data;
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(ServiceCheckDestroyRequest $request, ServiceCheck $servicecheck)
    {
        $servicecheck->delete();

        return redirect()->back();
    }
}
