<?php

namespace App\Support;

use App\Enums\Currency;
use App\Enums\UnitStatus;
use App\Enums\UnitType;
use App\Models\Project;
use App\Models\Unit;

/** Descriptions of pages for search engines in the schema.org vocabulary. */
final class StructuredData
{
    public static function company(): array
    {
        $contacts = config('site');

        return self::clean([
            '@type' => 'Organization',
            'name' => config('app.name'),
            'url' => url('/'),
            'telephone' => $contacts['phone'],
            'email' => $contacts['email'],
            'address' => $contacts['address'][app()->getLocale()] ?? null,
        ]);
    }

    public static function project(Project $project): array
    {
        return self::clean([
            '@type' => 'ApartmentComplex',
            'name' => $project->name,
            'description' => $project->description,
            'address' => $project->address,
            'url' => route('projects.show', $project->slug),
            'geo' => $project->latitude && $project->longitude
                ? ['@type' => 'GeoCoordinates', 'latitude' => $project->latitude, 'longitude' => $project->longitude] : null,
        ]);
    }

    /** An offer exists only while the unit is free and its price is shown to everyone. */
    public static function unit(Unit $unit, Project $project): array
    {
        $home = self::clean([
            '@type' => $unit->type === UnitType::Apartment ? 'Apartment' : 'Place',
            'name' => $unit->title(),
            'url' => route('units.show', $unit->id),
            'containedInPlace' => self::project($project),
            ...($unit->type === UnitType::Apartment ? [
                'floorLevel' => (string) $unit->floor->number,
                'numberOfRooms' => $unit->rooms,
                'floorSize' => ['@type' => 'QuantitativeValue', 'value' => $unit->area, 'unitCode' => 'MTK'],
            ] : []),
        ]);

        return $unit->status !== UnitStatus::Free || $unit->price === null ? $home : [
            '@type' => 'Offer',
            'price' => number_format($unit->price / Currency::MINOR_UNITS, 2, '.', ''),
            'priceCurrency' => $unit->currency->value,
            'availability' => 'https://schema.org/InStock',
            'itemOffered' => $home,
        ];
    }

    /** @param array<string, string> $links name => address */
    public static function path(array $links): array
    {
        return ['@type' => 'BreadcrumbList', 'itemListElement' => array_map(
            fn (string $name, string $url, int $index): array => ['@type' => 'ListItem', 'position' => $index + 1, 'name' => $name, 'item' => $url],
            array_keys($links), $links, array_keys(array_keys($links)),
        )];
    }

    /** Tags inside the data are escaped, so a text from the admin panel cannot close the script. */
    public static function script(array ...$items): string
    {
        return json_encode(['@context' => 'https://schema.org', '@graph' => $items], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_THROW_ON_ERROR);
    }

    private static function clean(array $data): array
    {
        return array_filter($data, filled(...));
    }
}
