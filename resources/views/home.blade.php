@extends('layouts.app')

@php $main = $projects->first(fn ($item) => $item['project']->blocks->isNotEmpty()); @endphp

@section('title', __('site.hero.title').' — '.config('app.name'))
@section('body', $main ? 'has-hero' : '')

@push('scripts')
    @vite('resources/js/home.js')
@endpush

@section('content')
    <x-structured-data :items="[App\Support\StructuredData::company()]" />
    @if ($main)
        @php
            $project = $main['project'];
            $url = route('projects.show', $project->slug);
            $config = [
                'baseUrl' => $url,
                'sceneUrl' => route('projects.scene', $project->slug),
                'unitsUrl' => route('projects.units', $project->slug),
                'colors' => config('catalog.status_colors'),
                'text' => __('catalog.ui'), 'type' => __('catalog.type'), 'status' => __('catalog.status'),
            ];
        @endphp
        <section class="hero-track" data-hero data-config="{{ json_encode($config) }}">
            <div class="hero" data-stage>
                <div class="hero-canvas" data-canvas role="img" aria-label="{{ __('site.hero.model', ['name' => $project->name]) }}"></div>
                <div class="hero-beat" data-beat="day">
                    <h1 data-split>{{ __('site.hero.title') }}</h1>
                    <p class="lede">{{ __('site.hero.text') }}</p>
                    <a href="{{ $url }}#choose" class="button">{{ __('site.hero.choose') }}</a>
                </div>
                <div class="hero-beat hero-dusk" data-beat="dusk">
                    <h2>{{ __('site.hero.lights') }}</h2>
                    <p class="lede">{{ trans_choice('site.hero.count', $main['units']->count()) }} <span class="only-mouse">{{ __('site.hero.hover') }}</span></p>
                    <a href="{{ $url }}#choose" class="button button-lamp">{{ __('site.hero.choose') }}</a>
                </div>
                <p class="hero-name">{{ $project->name }}</p>
                <div class="tip" data-tip hidden></div>
            </div>
        </section>
    @else
        <section class="wrap plain-top"><h1>{{ __('site.projects.title') }}</h1><p class="lede">{{ __('site.hero.empty') }}</p></section>
    @endif

    @if ($projects->isNotEmpty())
        <section class="wrap section" id="projects">
            <h2 data-split>{{ __('site.projects.title') }}</h2>
            @foreach ($projects as $item)
                @php $url = route('projects.show', $item['project']->slug); @endphp
                <article class="project">
                    <div class="project-text">
                        <h3><a href="{{ $url }}">{{ $item['project']->name }}</a></h3>
                        @if ($item['project']->address)
                            <p>{{ $item['project']->address }}</p>
                        @endif
                        @if ($item['project']->description)
                            <p class="project-about">{{ $item['project']->description }}</p>
                        @endif
                        <x-facts :project="$item['project']" :units="$item['units']" :price="$item['price']" :floors="$item['floors']" />
                        <a href="{{ $url }}" class="button">{{ __('site.projects.open') }}</a>
                    </div>
                    @if ($item['project']->cover)
                        <a href="{{ $url }}" class="project-cover" tabindex="-1" aria-hidden="true"><img src="{{ Storage::disk('public')->url($item['project']->cover) }}" alt="" loading="lazy"></a>
                    @else
                        {{-- A shortcut for the mouse. Keyboard and screen reader users get the same list on the project page. --}}
                        <div class="facade" aria-hidden="true" data-facade>
                            <div class="facade-blocks">
                                @foreach ($item['facade'] as $part)
                                    <div class="facade-block" style="--units: {{ $part['floors']->max(fn ($floor) => $floor['units']->count()) }}">
                                        @foreach ($part['floors'] as $floor)
                                            <div class="facade-floor">
                                                @foreach ($floor['units'] as $unit)
                                                    @if ($unit->status === App\Enums\UnitStatus::Free)
                                                        <a tabindex="-1" class="lit" href="{{ $url }}/blocks/{{ $part['block']->id }}/{{ $floor['number'] }}/{{ $unit->id }}"
                                                           title="{{ __('catalog.type.apartment') }} {{ __('catalog.ui.number') }} {{ $unit->number }}, {{ Number::format($unit->area, locale: app()->getLocale()) }} {{ __('catalog.ui.sqm') }}"></a>
                                                    @else
                                                        <span></span>
                                                    @endif
                                                @endforeach
                                            </div>
                                        @endforeach
                                        <p>{{ __('catalog.ui.block') }} {{ $part['block']->name }}</p>
                                    </div>
                                @endforeach
                            </div>
                            <p class="facade-note">{{ __('site.projects.facade') }}</p>
                        </div>
                    @endif
                </article>
            @endforeach
        </section>
    @endif

    @if ($main && $main['rooms']->isNotEmpty())
        <section class="wrap section" id="apartments">
            <h2 data-split>{{ __('site.rooms.title') }}</h2>
            <x-rooms :rooms="$main['rooms']" :project="$projects->count() > 1 ? $main['project'] : null" />
        </section>
    @endif

    <section class="wrap section" id="steps">
        <h2 data-split>{{ __('site.steps.title') }}</h2>
        <ol class="steps">
            @foreach (__('site.steps.items') as [$title, $text])
                <li>
                    <h3>{{ $title }}</h3>
                    <p>{{ strtr($text, [':days' => trans_choice('site.steps.days', config('sales.reservation_days.default'))]) }}</p>
                </li>
            @endforeach
        </ol>
    </section>

    <x-lead-section :project="$main['project'] ?? null" />
@endsection
