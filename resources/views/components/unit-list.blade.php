@props(['units'])

<ul class="units">
    @foreach ($units as $unit)
        <li>
            <a href="{{ route('units.show', $unit->id) }}">
                <x-floor-plan :plan="$unit->floor->plan" :code="$unit->plan_code" />
                <span class="units-name">
                    <strong>{{ $unit->rooms && $unit->type === App\Enums\UnitType::Apartment ? __('site.layouts.item', ['rooms' => $unit->rooms]) : $unit->type->getLabel() }}</strong>
                    <span class="quiet">{{ __('catalog.ui.number') }} {{ $unit->number }}</span>
                </span>
                <span class="units-area">{{ Number::format($unit->area, locale: app()->getLocale()) }} {{ __('catalog.ui.sqm') }}</span>
                <span class="units-place">{{ $unit->block->project->name }}<br>{{ __('site.unit.place', ['block' => $unit->block->name, 'floor' => $unit->floor->number]) }}</span>
                <span class="units-price">{{ $unit->formattedPrice() ?? __('catalog.ui.price_on_request') }}</span>
            </a>
        </li>
    @endforeach
</ul>
