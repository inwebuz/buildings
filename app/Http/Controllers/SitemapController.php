<?php

namespace App\Http\Controllers;

use App\Models\Project;
use App\Models\Unit;
use App\Services\Catalog\UnitSearch;
use Illuminate\Http\Response;

/** Pages for search engines: every language, published projects and units that can be bought now. */
class SitemapController extends Controller
{
    /** A sitemap may hold 50 000 addresses, every unit takes one per language. */
    private const int MAX_UNITS = 16000;

    public function __invoke(): Response
    {
        $pages = collect([route('home'), route('units.index'), route('contacts')])->map(fn (string $url): array => ['url' => $url, 'updated' => null])
            ->concat(Project::query()->published()->orderBy('id')->get()
                ->map(fn (Project $project): array => ['url' => route('projects.show', $project->slug), 'updated' => $project->updated_at]))
            ->concat(UnitSearch::available()->orderBy('units.id')->limit(self::MAX_UNITS)->get(['units.id', 'units.updated_at'])
                ->map(fn (Unit $unit): array => ['url' => route('units.show', $unit->id), 'updated' => $unit->updated_at]));

        return response()->view('sitemap', ['pages' => $pages])->header('Content-Type', 'application/xml; charset=utf-8');
    }
}
