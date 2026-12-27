@props(['project', 'units', 'price', 'floors'])

<dl class="facts-row">
    <div><dt>{{ __('site.facts.free') }}</dt><dd>{{ $units->count() }}</dd></div>
    @if ($price)
        <div><dt>{{ __('site.facts.price') }}</dt><dd>{{ $price }}</dd></div>
    @endif
    <div><dt>{{ __('site.facts.blocks') }}</dt><dd>{{ $project->blocks->pluck('name')->implode(', ') }}</dd></div>
    @if ($floors)
        <div><dt>{{ __('site.facts.floors') }}</dt><dd>{{ $floors }}</dd></div>
    @endif
    @if ($project->completion_date)
        <div><dt>{{ __('site.facts.completion') }}</dt><dd>{{ __('site.facts.quarter', ['q' => $project->completion_date->quarter, 'year' => $project->completion_date->year]) }}</dd></div>
    @endif
</dl>
