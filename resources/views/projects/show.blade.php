@extends('layouts.app')

@section('title', $project->name.' — '.config('app.name'))

@push('scripts')
    @vite('resources/js/explorer.js')
@endpush

@php
    $ui = __('catalog.ui');
    $config = [
        'baseUrl' => rtrim(route('projects.show', $project->slug), '/'),
        'sceneUrl' => route('projects.scene', $project->slug),
        'unitsUrl' => route('projects.units', $project->slug),
        'unitUrl' => route('units.index'),
        'selection' => compact('block', 'floor', 'unit'),
        'colors' => config('catalog.status_colors'),
        'text' => [...$ui, 'request' => __('site.hero.request'), 'more' => __('site.unit.more')],
        'type' => __('catalog.type'),
        'status' => __('catalog.status'),
    ];
@endphp

@section('description', $project->description ?: __('site.hero.text'))
@if ($project->cover)
    @section('image', Storage::disk('public')->url($project->cover))
@elseif ($photos)
    @section('image', url($photos[0]['url']))
@endif

@section('content')
    <x-structured-data :items="[App\Support\StructuredData::project($project)]" />
    <section class="wrap project-top">
        <div>
            <h1 data-split>{{ $project->name }}</h1>
            @if ($project->address)
                <p class="lede">{{ $project->address }}
                    <x-map-link :project="$project" />
                </p>
            @endif
            @if ($project->description)
                <p class="lede">{{ $project->description }}</p>
            @endif
        </div>
        <x-facts :project="$project" :units="$units" :price="$price" :floors="$floors" />
    </section>

    <section class="explorer" id="choose" data-explorer data-config="{{ json_encode($config) }}" aria-label="{{ $ui['choose'] }}">
        <div class="stage" data-stage>
            <div class="labels" data-labels aria-hidden="true"></div>
            <div class="tip" data-tip hidden></div>
            <div class="stage-top">
                <button type="button" class="back" data-back hidden>← {{ $ui['back'] }}</button>
                <p class="hint" data-hint role="status"></p>
            </div>
            <div class="zoom" data-zoom hidden>
                <button type="button" data-zoom-by="0.75" aria-label="{{ __('site.zoom_in') }}">+</button>
                <button type="button" data-zoom-by="1.33" aria-label="{{ __('site.zoom_out') }}">−</button>
            </div>
        </div>
        <div class="panel">
            <div class="chips" data-blocks></div>
            <div class="floors" data-floors hidden></div>
            <div class="card" data-card aria-live="polite" hidden></div>
            <div data-plan hidden></div>
            <div class="filters">
                <label>{{ $ui['type'] }}
                    <select data-filter="type">
                        <option value="">{{ $ui['any'] }}</option>
                        @foreach (__('catalog.type') as $value => $label)
                            <option value="{{ $value }}">{{ $label }}</option>
                        @endforeach
                    </select>
                </label>
                <label>{{ $ui['rooms'] }}
                    <select data-filter="rooms">
                        <option value="">{{ $ui['any'] }}</option>
                        @foreach (['1' => '1', '2' => '2', '3' => '3', '4' => '4+'] as $value => $label)
                            <option value="{{ $value }}">{{ $label }}</option>
                        @endforeach
                    </select>
                </label>
                <label class="check"><input type="checkbox" data-filter="free"> {{ $ui['only_free'] }}</label>
            </div>
            <div>
                <p class="mb-2 font-semibold" data-count></p>
                <div class="list" data-list data-lenis-prevent></div>
            </div>
        </div>
    </section>

    @if ($photos)
        <x-project-photos :photos="$photos" />
    @endif

    @if ($layouts->isNotEmpty())
        @php
            // One scale for every drawing.
            $side = $layouts->max(fn (array $layout): float => max($layout['width'], $layout['depth'])) + 2.4;
        @endphp
        <section class="wrap section" id="layouts">
            <h2 data-split>{{ __('site.layouts.title') }}</h2>
            <p class="lede">{{ __('site.layouts.text') }}</p>
            <ul class="layouts">
                @foreach ($layouts as $layout)
                    @php $item = $layout['unit']; @endphp
                    <li>
                        <a href="{{ route('projects.show', $project->slug) }}/blocks/{{ $item->block_id }}/{{ $item->floor->number }}/{{ $item->id }}">
                            <x-unit-shape :shape="$layout" :side="$side" aria-hidden="true" />
                            @if ($item->rooms)
                                <h3>{{ __('site.layouts.item', ['rooms' => $item->rooms]) }}</h3>
                            @endif
                            <p>{{ Number::format($item->area, locale: app()->getLocale()) }} {{ __('catalog.ui.sqm') }}</p>
                            <p>{{ $layout['price'] ? __('site.rooms.from', ['price' => $layout['price']]) : __('site.rooms.on_request') }}</p>
                            <p class="quiet">{{ trans_choice('site.layouts.count', $layout['count']) }}</p>
                        </a>
                    </li>
                @endforeach
            </ul>
        </section>
    @endif

    <x-lead-section :project="$project" />

    <dialog class="lead-dialog" data-lead-dialog aria-labelledby="lead-dialog-title" data-lenis-prevent>
        <button type="button" class="dialog-close" data-close aria-label="{{ __('site.form.close') }}">×</button>
        <h2 id="lead-dialog-title">{{ __('site.form.unit_title') }}</h2>
        <p class="dialog-unit" data-unit-title></p>
        <p>{{ __('site.form.unit_text') }}</p>
        <x-lead-form id="lead-unit" :project="$project" />
    </dialog>
@endsection
