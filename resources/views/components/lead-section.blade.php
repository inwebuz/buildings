@props(['project' => null, 'unit' => null])

<section class="lead-section" id="lead">
    <div class="wrap lead-grid">
        <div>
            <h2 data-split>{{ __($unit ? 'site.form.unit_title' : 'site.form.title') }}</h2>
            @if ($unit)
                <p class="lede"><strong>{{ $unit->title() }}, {{ Number::format($unit->area, locale: app()->getLocale()) }} {{ __('catalog.ui.sqm') }}</strong><br>{{ __('site.unit.place', ['block' => $unit->block->name, 'floor' => $unit->floor->number]) }}</p>
            @endif
            <p class="lede">{{ __($unit ? 'site.form.unit_text' : 'site.form.text') }}</p>
            @if (config('site.phone'))
                <a class="big-phone" href="tel:{{ preg_replace('/[^+\d]/', '', config('site.phone')) }}">{{ config('site.phone') }}</a>
            @endif
        </div>
        <x-lead-form id="lead-main" :project="$project" :unit="$unit" />
    </div>
</section>
