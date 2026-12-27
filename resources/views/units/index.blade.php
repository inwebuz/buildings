@extends('layouts.app')

@section('title', __('site.search.title').' — '.config('app.name'))
@section('description', __('site.search.text'))

@push('scripts')
    @vite('resources/js/search.js')
@endpush

@php
    $ui = __('catalog.ui');
    $currency = $currencies->contains($search->currency) ? $search->currency : ($currencies->first() ?? $search->currency);
@endphp

@section('content')
    <section class="wrap search-top">
        <h1 data-split>{{ __('site.search.title') }}</h1>
        <p class="lede">{{ __('site.search.text') }}</p>

        <form class="search-form" action="{{ route('units.index') }}" autocomplete="off" data-search-form>
            @if ($projects->count() > 1)
                <label class="search-field">{{ __('site.search.project') }}
                    <select name="project">
                        <option value="">{{ $ui['any'] }}</option>
                        @foreach ($projects as $project)
                            <option value="{{ $project->slug }}" @selected($search->project === $project->slug)>{{ $project->name }}</option>
                        @endforeach
                    </select>
                </label>
            @endif
            <label class="search-field">{{ $ui['type'] }}
                <select name="type" data-type>
                    @foreach ($types as $type)
                        <option value="{{ $type->value }}" @selected($search->type === $type)>{{ $type->getLabel() }}</option>
                    @endforeach
                </select>
            </label>
            <fieldset class="search-field" data-rooms @if ($search->type !== App\Enums\UnitType::Apartment) hidden @endif>
                <legend>{{ $ui['rooms'] }}</legend>
                <div class="pills">
                    @foreach ($search::ROOMS as $rooms)
                        <label><input type="checkbox" name="rooms[]" value="{{ $rooms }}" @checked(in_array($rooms, $search->rooms, true))><span>{{ $rooms }}{{ $loop->last ? '+' : '' }}</span></label>
                    @endforeach
                </div>
            </fieldset>
            <div class="search-field">
                <label for="price_to">{{ __('site.search.price_to') }}{{ $currencies->count() > 1 ? '' : ', '.__('site.search.unit.'.$currency->value) }}</label>
                <div class="pair">
                    <input id="price_to" name="price_to" type="number" min="0" step="any" inputmode="decimal" value="{{ $search->priceTo }}">
                    @if ($currencies->count() > 1)
                        <select name="currency" aria-label="{{ __('site.search.currency') }}">
                            @foreach ($currencies as $item)
                                <option value="{{ $item->value }}" @selected($currency === $item)>{{ __('site.search.unit.'.$item->value) }}</option>
                            @endforeach
                        </select>
                    @elseif ($currency !== App\Enums\Currency::UZS)
                        <input type="hidden" name="currency" value="{{ $currency->value }}">
                    @endif
                </div>
            </div>
            <label class="search-field">{{ __('site.search.sort') }}
                <select name="sort">
                    @foreach ($search::SORTS as $sort)
                        <option value="{{ $sort }}" @selected($search->sort === $sort)>{{ __('site.search.sorts.'.$sort) }}</option>
                    @endforeach
                </select>
            </label>
            <details class="search-more" @if ($search->hasMore()) open @endif>
                <summary>{{ __('site.search.more') }}</summary>
                <div>
                    @foreach ([
                        [$ui['area'].', '.$ui['sqm'], 'area', $search->areaFrom, $search->areaTo, 'any'],
                        [$ui['floor'], 'floor', $search->floorFrom, $search->floorTo, '1'],
                    ] as [$label, $name, $from, $to, $step])
                        <fieldset class="search-field">
                            <legend>{{ $label }}</legend>
                            <div class="pair">
                                @foreach (['from' => $from, 'to' => $to] as $end => $value)
                                    <input name="{{ $name }}_{{ $end }}" type="number" step="{{ $step }}" inputmode="decimal" value="{{ $value }}"
                                           placeholder="{{ __('site.search.'.$end) }}" aria-label="{{ $label }}, {{ __('site.search.'.$end) }}">
                                @endforeach
                            </div>
                        </fieldset>
                    @endforeach
                </div>
            </details>
            <button type="submit" class="button" data-submit>{{ __('site.search.submit') }}</button>
        </form>
    </section>

    <section class="wrap search-results" id="results" data-results aria-label="{{ __('site.search.results') }}">
        <div class="search-head">
            <p role="status" data-count>{{ trans_choice('site.search.count', $units->total()) }}</p>
            <a class="link" href="{{ route('units.index') }}">{{ __('site.search.reset') }}</a>
        </div>
        @if ($units->isNotEmpty())
            <x-unit-list :units="$units" />
            <x-pager :paginator="$units" />
        @else
            <p class="search-empty">{{ __('site.search.empty') }}</p>
        @endif
    </section>

    <x-lead-section />
@endsection
