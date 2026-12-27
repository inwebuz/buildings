@extends('layouts.app')

@php
    $ui = __('catalog.ui');
    $number = fn (float $value): string => Number::format($value, locale: app()->getLocale());
    $free = $status === App\Enums\UnitStatus::Free;
    $title = $unit->title();
    $size = $number($unit->area).' '.$ui['sqm'];
    $facts = array_filter([
        $ui['area'] => $size,
        __('site.unit.living') => $unit->living_area ? $number($unit->living_area).' '.$ui['sqm'] : null,
        $ui['rooms'] => $unit->rooms,
        $ui['block'] => $unit->block->name,
        $ui['entrance'] => $unit->entrance,
        $ui['floor'] => __('site.unit.floor', ['floor' => $unit->floor->number, 'total' => $unit->block->floors->max('number')]),
        $ui['completion'] => $project->completion_date ? __('site.facts.quarter', ['q' => $project->completion_date->quarter, 'year' => $project->completion_date->year]) : null,
    ]);
@endphp

@section('title', $title.', '.$size.', '.mb_strtolower($ui['block']).' '.$unit->block->name.' — '.$project->name)
@section('description', collect([$title, $size, $project->name, __('site.unit.place', ['block' => $unit->block->name, 'floor' => $unit->floor->number]), $price])->filter()->implode(', '))

@section('content')
    <x-structured-data :items="[
        App\Support\StructuredData::unit($unit, $project),
        App\Support\StructuredData::path([$project->name => route('projects.show', $project->slug), $title => route('units.show', $unit->id)]),
    ]" />
    <section class="wrap unit-top">
        <div class="unit-text">
            <nav class="crumbs" aria-label="{{ __('site.unit.path') }}">
                <a class="link" href="{{ route('units.index') }}">{{ __('site.search.title') }}</a>
                <a class="link" href="{{ route('projects.show', $project->slug) }}">{{ $project->name }}</a>
            </nav>
            <h1 data-split>{{ $title }}</h1>
            <p class="badge" data-status="{{ $status->value }}">{{ $status->getLabel() }}</p>
            @if ($free)
                <p class="unit-price">{{ $price ?? $ui['price_on_request'] }}</p>
                @if ($pricePerMeter)
                    <p class="quiet">{{ __('site.unit.per_meter', ['price' => $pricePerMeter]) }}</p>
                @endif
            @else
                <p class="lede">{{ __('site.unit.taken') }}</p>
            @endif
            <dl class="facts-row">
                @foreach ($facts as $name => $value)
                    <div><dt>{{ $name }}</dt><dd>{{ $value }}</dd></div>
                @endforeach
            </dl>
            <div class="unit-actions">
                <a href="#{{ $free || $similar->isEmpty() ? 'lead' : 'similar' }}" class="button">{{ $free || $similar->isEmpty() ? __('site.hero.request') : __('site.unit.similar') }}</a>
                <a href="{{ route('projects.select', [$project->slug, $unit->block_id, $unit->floor->number, $unit->id]) }}" class="link">{{ __('site.layouts.show') }}</a>
            </div>
        </div>
        @if ($shape)
            <figure class="unit-drawing">
                <x-unit-shape :shape="$shape" labels role="img" :aria-label="__('site.unit.drawing', ['width' => $number($shape['width']), 'depth' => $number($shape['depth'])])" />
                <figcaption>{{ __($shape['rooms'] ? 'site.unit.drawing_rooms' : 'site.unit.drawing_note') }}</figcaption>
            </figure>
        @endif
    </section>

    @if ($shape && $shape['rooms'])
        @push('scripts')
            @vite('resources/js/apartment.js')
        @endpush
        @php $render = App\Support\ApartmentRender::find($shape); @endphp
        @if ($render['photos'])
            <x-apartment-photos :photos="$render['photos']" />
        @endif
        <x-apartment-model :shape="$shape" :render="$render['model']" />
    @endif

    @if ($unit->floor->plan->geometry)
        <section class="wrap section unit-floor">
            <h2 data-split>{{ __('site.unit.on_floor', ['floor' => $unit->floor->number]) }}</h2>
            <p class="lede">{{ __('site.unit.on_floor_text') }}</p>
            <x-floor-plan :plan="$unit->floor->plan" :code="$unit->plan_code" :units="$unit->floor->units" />
        </section>
    @endif

    @if ($similar->isNotEmpty())
        <section class="wrap section unit-similar" id="similar">
            <h2 data-split>{{ __('site.unit.similar') }}</h2>
            <x-unit-list :units="$similar" />
        </section>
    @endif

    <x-lead-section :project="$project" :unit="$free ? $unit : null" />
@endsection
