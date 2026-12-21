<?php

namespace App\Http\Controllers;

use App\Actions\Suppliers\SupplierLinkAction;
use App\Http\Requests\ToolDestroyRequest;
use App\Http\Requests\ToolReadRequest;
use App\Http\Requests\ToolStoreRequest;
use App\Http\Requests\ToolUpdateRequest;
use App\Models\AssistantFilter;
use App\Models\Supplier;
use App\Models\Tool;
use App\Models\User;
use App\Models\Vehicle;
use App\Support\QrCode;
use Illuminate\Support\Facades\DB;

class ToolController extends Controller
{
    private const SUPPLIER_AJAX_THRESHOLD = 50;

    public function index(ToolReadRequest $request)
    {
        $search = $request->input('search');

        $tools = Tool::query()
            ->with($this->linkedRecords($request->user()))
            ->when($search !== null && $search !== '', fn ($query) => $query->where(fn ($q) => $q
                ->where('name', 'like', "%{$search}%")
                ->orWhere('model', 'like', "%{$search}%")
                ->orWhere('code', 'like', "%{$search}%")
                ->when($request->user()->can('viewAny', Supplier::class), fn ($q) => $q
                    ->orWhereHas('suppliers', fn ($supplier) => $supplier->where('suppliers.name', 'like', "%{$search}%")))))
            ->tap(AssistantFilter::from($request))
            ->orderBy('name')
            ->paginate(25)
            ->withQueryString();

        return inertia('Tools/IndexPage', [
            'tools' => $tools,
            ...$this->choices($request->user()),
        ]);
    }

    public function show(ToolReadRequest $request, Tool $tool)
    {
        $user = $request->user();

        $tool->load([
            ...$this->linkedRecords($user),
            'images',
            'activities' => fn ($query) => $query->visibleTo($user)
                ->with(['user:id,name', 'fieldChanges'])
                ->orderByDesc('activityables.created_at'),
        ]);

        return inertia('Tools/ShowPage', [
            'tool' => $tool,
            'qr' => QrCode::svg($tool->labelUrl(), 240),
            ...$this->choices($user),
        ]);
    }

    /** Where a scanned label lands: the page of the tool that carries this code. */
    public function byCode(ToolReadRequest $request, string $code)
    {
        $tool = Tool::where('code', $code)->firstOrFail();

        return redirect()->route('tools.show', $tool);
    }

    public function store(ToolStoreRequest $request, SupplierLinkAction $links)
    {
        $tool = DB::transaction(function () use ($request, $links) {
            $tool = Tool::create($request->safe()->except('supplier_id'));
            $this->linkPickedSupplier($request, $tool, $links);

            return $tool;
        });

        return redirect()->route('tools.show', $tool)->with('success', 'Gereedschap aangemaakt.');
    }

    public function update(ToolUpdateRequest $request, Tool $tool, SupplierLinkAction $links)
    {
        DB::transaction(function () use ($request, $tool, $links) {
            $tool->update($request->safe()->except('supplier_id'));
            $this->linkPickedSupplier($request, $tool, $links);
        });

        return redirect()->back()->with('success', 'Gereedschap bijgewerkt.');
    }

    public function destroy(ToolDestroyRequest $request, Tool $tool)
    {
        $tool->delete();

        return redirect()->route('tools.index')->with('success', 'Gereedschap verwijderd.');
    }

    /**
     * Makes the supplier picked on the form the tool's one supplier. A form that
     * does not send the field leaves the supplier as it is: the tool's page sends
     * only the field that changed.
     */
    private function linkPickedSupplier(ToolStoreRequest|ToolUpdateRequest $request, Tool $tool, SupplierLinkAction $links): void
    {
        if ($request->safe()->has('supplier_id')) {
            $links->linkOnly($tool, $request->pickedSupplier());
        }
    }

    /**
     * The supplier and vehicle a tool points at, named only to whoever may read
     * suppliers and vehicles: someone who may not open the supplier list does not
     * learn from a tool who it was bought from.
     *
     * @return array<int, string>
     */
    private function linkedRecords(User $user): array
    {
        return array_keys(array_filter([
            'suppliers:id,name' => $user->can('viewAny', Supplier::class),
            'vehicle:id,license_plate,brand,model' => $user->can('viewAny', Vehicle::class),
        ]));
    }

    /** What the pickers on these pages offer, to whoever may read it. */
    private function choices(User $user): array
    {
        $reads_suppliers = $user->can('viewAny', Supplier::class);
        $supplier_count = $reads_suppliers ? Supplier::count() : 0;

        return [
            'vehicles' => $user->can('viewAny', Vehicle::class)
                ? Vehicle::query()->orderBy('brand')->orderBy('model')->get(['id', 'license_plate', 'brand', 'model'])
                    ->map(fn (Vehicle $vehicle) => ['id' => $vehicle->id, 'name' => $vehicle->name])
                : [],
            'allSuppliers' => $reads_suppliers && $supplier_count <= self::SUPPLIER_AJAX_THRESHOLD
                ? Supplier::orderBy('name')->get(['id', 'name'])
                : [],
            'suppliersUseAjax' => $supplier_count > self::SUPPLIER_AJAX_THRESHOLD,
            'readsSuppliers' => $reads_suppliers,
        ];
    }
}
