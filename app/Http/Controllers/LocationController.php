<?php

namespace App\Http\Controllers;

use App\Actions\Locations\CreateLocationAction;
use App\Actions\Locations\DeleteLocationAction;
use App\Domain\Search\SearchTerm;
use App\Http\Requests\LocationDestroyRequest;
use App\Http\Requests\LocationReadRequest;
use App\Http\Requests\LocationStoreRequest;
use App\Http\Requests\LocationUpdateCoordsRequest;
use App\Http\Requests\LocationUpdateRequest;
use App\Models\AssistantFilter;
use App\Models\Location;
use App\Models\ServiceOrderStage;
use App\Support\NewMachineForm;
use App\Support\ServiceOrderCards;

class LocationController extends Controller
{
    public function index(LocationReadRequest $request)
    {
        $search = $request->input('search');
        $customer_id = $request->input('customer_id');
        $like = filled($search) ? SearchTerm::like($search) : null;

        $locations = Location::with('customer:id,name')
            ->withCount(['assets', 'serviceOrders', 'events'])
            ->when($customer_id, fn ($query) => $query->where('customer_id', $customer_id))
            ->when($like, fn ($query) => $query->where(fn ($q) => $q
                ->matchesText($like)
                ->orWhereHas('customer', fn ($c) => $c->where('name', 'like', $like))))
            ->tap(AssistantFilter::from($request))
            ->orderBy('title')
            ->paginate(25)
            ->appends(['search' => $search, 'customer_id' => $customer_id])
            ->withQueryString();

        return inertia('Locations/IndexPage', [
            'locations' => $locations,
            'filters' => ['search' => $search, 'customer_id' => $customer_id],
        ]);
    }

    public function show(LocationReadRequest $request, Location $location)
    {
        $user = $request->user();

        $location->load([
            'customer:id,name',
            'assets.product.brand',
            'assets.product.productType',
            'serviceOrders' => fn ($query) => $query->visibleTo($user),
            ...ServiceOrderCards::relations('serviceOrders', $user),
        ])->loadCount(['serviceOrders', 'events']);

        return inertia('Locations/ShowPage', [
            'location' => $location,
            'serviceOrderStages' => ServiceOrderStage::orderBy('order')->get(),
            ...NewMachineForm::propsFor($user),
        ]);
    }

    public function store(LocationStoreRequest $request)
    {
        $location = app(CreateLocationAction::class)->execute($request->sanitized());

        if ($request->wantsJson()) {
            return response()->json($location->toComboOption(), 201);
        }

        return redirect()->back()->with('success', 'Locatie aangemaakt.');
    }

    public function update(LocationUpdateRequest $request, Location $location)
    {
        $location->update($request->sanitized());

        return redirect()->back()->with('success', 'Locatie bijgewerkt.');
    }

    public function destroy(LocationDestroyRequest $request, Location $location)
    {
        $disposition = $request->input('disposition', 'detach');
        $target = $disposition === 'move' ? $request->integer('target_location_id') : null;

        app(DeleteLocationAction::class)->execute($location, $target);

        return redirect()->route('locations.index')->with('success', 'Locatie verwijderd.');
    }

    public function updateCoords(LocationUpdateCoordsRequest $request, Location $location)
    {
        $location->update($request->validated());

        return response()->json(['ok' => true]);
    }
}
