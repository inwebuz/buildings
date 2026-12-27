<?php

namespace App\Http\Controllers;

use App\Enums\Currency;
use App\Enums\UnitStatus;
use App\Models\Unit;
use App\Services\Catalog\Availability;
use App\Services\Catalog\UnitSearch;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

class UnitController extends Controller
{
    public function index(Request $request): View
    {
        $search = UnitSearch::fromQuery($request->query());

        $units = $search->results();

        return view('units.index', [
            'search' => $search,
            'units' => $units,
            ...$search->options(),
            // Endless combinations of filters are for people, search engines get the plain list page by page.
            'canonical' => route('units.index').($units->currentPage() > 1 ? '?page='.$units->currentPage() : ''),
            'hidden' => $request->except('page') !== [],
        ]);
    }

    /** Sold units keep their page: a buyer may come back by an old link and see similar ones. */
    public function show(int $id, Availability $availability): View
    {
        $unit = Unit::query()->with(['floor.plan', 'floor.units', 'block.project', 'block.floors'])
            ->whereHas('block.project', fn ($query) => $query->published())->findOrFail($id);
        $free = $unit->status === UnitStatus::Free;

        return view('units.show', [
            'unit' => $unit,
            'project' => $unit->block->project,
            'status' => $unit->status->forPublic(),
            'price' => $free ? $unit->formattedPrice() : null,
            'pricePerMeter' => $free && $unit->price && $unit->area
                ? $unit->currency->format((int) round($unit->price / $unit->area / Currency::MINOR_UNITS) * Currency::MINOR_UNITS) : null,
            'shape' => $availability->shape($unit),
            'similar' => UnitSearch::similar($unit),
            // A sold unit keeps its page for old links, but there is no reason to look for it.
            'hidden' => ! $free,
        ]);
    }
}
