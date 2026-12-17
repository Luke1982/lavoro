<?php

namespace App\Http\Controllers;

use App\Actions\Materials\FindMaterialsByCodeAction;
use App\Domain\Search\SearchTerm;
use App\Http\Requests\AddressSearchRequest;
use App\Http\Requests\AssetSearchRequest;
use App\Http\Requests\CustomerSearchRequest;
use App\Http\Requests\EventTypeSearchRequest;
use App\Http\Requests\LocationSearchRequest;
use App\Http\Requests\MaterialCodeLookupRequest;
use App\Http\Requests\MaterialSearchRequest;
use App\Http\Requests\ProductSearchRequest;
use App\Http\Requests\ServiceOrderSearchRequest;
use App\Http\Requests\SupplierSearchRequest;
use App\Http\Requests\UserSearchRequest;
use App\Models\Asset;
use App\Models\Customer;
use App\Models\EventType;
use App\Models\Location;
use App\Models\Material;
use App\Models\Product;
use App\Models\Project;
use App\Models\ServiceOrder;
use App\Models\Supplier;
use App\Models\User;
use App\Services\AddressFinder;
use Illuminate\Http\JsonResponse;

class ComboSearchController extends Controller
{
    /** Dutch addresses matching what was typed; the id is PDOK's, for GeocodeController::address. */
    public function addresses(AddressSearchRequest $request, AddressFinder $finder): JsonResponse
    {
        return response()->json($finder->suggest($request->validated('q')));
    }

    public function customers(CustomerSearchRequest $request): JsonResponse
    {
        $q = trim((string) $request->query('q', ''));

        $results = Customer::query()
            ->when($q !== '', fn ($query) => $query->where('name', 'like', "%{$q}%"))
            ->orderBy('name')
            ->limit(25)
            ->get(['id', 'name', 'city'])
            ->map->toComboOption();

        return response()->json($results);
    }

    /**
     * Machines om een storing aan te hangen. Alleen wat deze gebruiker mag zien:
     * de zoeker mag geen machines tonen die de lijst zelf zou verbergen.
     *
     * De machines gaan er heel uit en niet als id met naam: aan de andere kant
     * staat AssetSelectMenu, en die toont merk, model, serienummer en locatie.
     * mapAssetForSelect maakt daar in de browser het juiste van.
     */
    public function assets(AssetSearchRequest $request): JsonResponse
    {
        $q = trim((string) $request->query('q', ''));

        $results = Asset::visibleTo($request->user())
            ->when($q !== '', fn ($query) => $query->where('serial_number', 'like', "%{$q}%"))
            ->when(
                $request->filled('customer_id'),
                fn ($query) => $query->where('customer_id', $request->integer('customer_id'))
            )
            ->with(['product.brand', 'product.productType', 'linkedLocation', 'childAssets.product.brand'])
            ->orderBy('serial_number')

            /*
             * Op één klant mag de lijst compleet zijn: AssetSelectMenu zoekt in wat
             * het krijgt, dus wat hier wegvalt is aan de andere kant onvindbaar. Het
             * machinepark van één klant is te overzien; dat van iedereen niet.
             */
            ->limit($request->filled('customer_id') ? 200 : 25)
            ->get();

        return response()->json($results);
    }

    public function users(UserSearchRequest $request): JsonResponse
    {
        $q = trim((string) $request->query('q', ''));

        $results = User::query()
            ->when($q !== '', fn ($query) => $query->where('name', 'like', "%{$q}%"))
            ->orderBy('name')
            ->limit(50)
            ->get(['id', 'name']);

        return response()->json($results);
    }

    public function eventTypes(EventTypeSearchRequest $request): JsonResponse
    {
        $q = trim((string) $request->query('q', ''));

        $results = EventType::query()
            ->when($q !== '', fn ($query) => $query->where('name', 'like', "%{$q}%"))
            ->orderBy('name')
            ->limit(50)
            ->get(['id', 'name']);

        return response()->json($results);
    }

    public function materials(MaterialSearchRequest $request): JsonResponse
    {
        $q = trim((string) $request->query('q', ''));

        $results = Material::query()
            ->when($q !== '', fn ($query) => $query->where('name', 'like', "%{$q}%"))
            ->with(['usageUnit', 'units'])
            ->orderBy('name')
            ->limit(25)
            ->get();

        return response()->json($results);
    }

    /** The materials a scanned code belongs to, by whole code only. */
    public function materialsByCode(MaterialCodeLookupRequest $request, FindMaterialsByCodeAction $find): JsonResponse
    {
        return response()->json($find->execute($request->validated('code')));
    }

    public function products(ProductSearchRequest $request): JsonResponse
    {
        $q = trim((string) $request->query('q', ''));

        $results = Product::query()
            ->when(
                $q !== '',
                fn ($query) => $query->where('model', 'like', "%{$q}%")
                    ->orWhereHas('brand', fn ($bq) => $bq->where('name', 'like', "%{$q}%"))
            )
            ->with(['brand', 'productType'])
            ->orderBy('model')
            ->limit(25)
            ->get()
            ->map->toMachineOption();

        return response()->json($results);
    }

    public function suppliers(SupplierSearchRequest $request): JsonResponse
    {
        $q = trim((string) $request->query('q', ''));

        $results = Supplier::query()
            ->when($q !== '', fn ($query) => $query->where('name', 'like', "%{$q}%"))
            ->orderBy('name')
            ->limit(25)
            ->get(['id', 'name']);

        return response()->json($results);
    }

    /**
     * The orders of one customer that still wait for an appointment, newest
     * first. The planner stays open for hours while orders are made elsewhere,
     * so its picker asks again on every use and leaves all matching to this
     * query: the number in any form it is written, the date as the picker shows
     * it, the title, the description and the customer's own order number. Each
     * comes with where it says the work is, so the planner can tell when an
     * appointment would stand somewhere else.
     */
    public function serviceOrders(ServiceOrderSearchRequest $request): JsonResponse
    {
        $user = $request->user();
        $customer_id = (int) $request->validated('customer_id');
        $include_id = $request->validated('include_id');
        $term = trim((string) $request->validated('q'));

        $results = ServiceOrder::query()
            ->where('customer_id', $customer_id)
            ->where(function ($query) use ($include_id) {
                $query->doesntHave('events');
                if ($include_id) {
                    $query->orWhere('id', $include_id);
                }
            })
            ->when($term !== '', fn ($query) => $query->where(function ($match) use ($term) {
                $like = SearchTerm::like($term);
                $match->where('title', 'like', $like)
                    ->orWhere('description', 'like', $like)
                    ->orWhere('external_purchaseorder_no', 'like', $like)
                    ->orWhereRaw("DATE_FORMAT(order_date, '%d-%m-%Y') like ?", [$like]);
                $id = ServiceOrder::idFromNumber($term);
                if ($id !== null) {
                    $match->orWhere('id', 'like', SearchTerm::like((string) $id));
                }
            }))
            ->visibleTo($user)
            ->orderByDesc('order_date')
            ->orderByDesc('id')
            ->limit(50)
            ->with(Project::relationsForAddress('project'))
            ->get(['id', 'order_date', 'location_id', 'execution_location', 'project_id'])
            ->map(fn (ServiceOrder $order) => [
                'id' => $order->id,
                'order_date' => $order->order_date?->format('Y-m-d'),
                'place' => $order->place(),
            ]);

        return response()->json($results);
    }

    /**
     * The whole list goes out at once and the picker filters it in the browser,
     * so everything you may search a location by has to travel with it. The
     * name carries only the title and the city; without `search` an address or
     * a location code could not be found, which is what the manual promises.
     */
    public function locationsForCustomer(LocationSearchRequest $request, Customer $customer): JsonResponse
    {
        $term = trim((string) $request->query('q', ''));

        $results = $customer->locations()
            ->when($term !== '', fn ($query) => $query->matchesText(SearchTerm::like($term)))
            ->orderBy('title')
            ->get(['id', 'title', 'location_code', 'address', 'postal_code', 'city', 'country'])
            ->map(fn (Location $location) => $location->toComboOption());

        return response()->json($results);
    }
}
