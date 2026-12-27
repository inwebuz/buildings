@props(['project'])

@if ($project->latitude && $project->longitude)
    <a class="link" href="https://yandex.uz/maps/?pt={{ $project->longitude }},{{ $project->latitude }}&amp;z=16" target="_blank" rel="noopener">{{ __('site.facts.map') }}</a>
@endif
