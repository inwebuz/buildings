@props(['plan', 'code', 'units' => null])

{{-- With units it is a full plan with links, without them a small picture of the place on the floor. --}}
@php
    $geometry = $plan->geometry;
    $points = fn (array $polygon): string => collect($polygon)->map(fn (array $point): string => implode(',', $point))->implode(' ');
    [$xs, $ys] = [array_column($geometry['outline'], 0), array_column($geometry['outline'], 1)];
    $box = [min($xs) - 0.4, min($ys) - 0.4, max($xs) - min($xs) + 0.8, max($ys) - min($ys) + 0.8];
    $byCode = $units?->keyBy('plan_code');
@endphp
<svg viewBox="{{ implode(' ', $box) }}" {{ $attributes->class(['plan', 'plan-mini' => ! $units]) }} @if (! $units) aria-hidden="true" @endif>
    @if (! $units)
        <polygon points="{{ $points($geometry['outline']) }}" class="plan-common" />
    @endif
    @if ($units)
        @foreach ($geometry['common'] as $shape)
            <polygon points="{{ $points($shape['polygon']) }}" class="plan-common" />
        @endforeach
    @endif
    @foreach ($geometry['units'] as $shape)
        @php
            $unit = $byCode?->get($shape['code']);
            $current = $shape['code'] === $code;
            $status = $unit?->status->forPublic();
            $link = $unit && ! $current && $status === App\Enums\UnitStatus::Free;
            $label = $unit ? $unit->title().', '.Number::format($unit->area, locale: app()->getLocale()).' '.__('catalog.ui.sqm').', '.($current ? __('site.unit.this') : $status->getLabel()) : null;
        @endphp
        @if ($link)
            <a href="{{ route('units.show', $unit->id) }}" class="plan-unit" data-status="free" aria-label="{{ $label }}">
        @elseif ($current || $units)
            <g class="plan-unit" @if ($current) data-current @endif>
        @endif
        @if ($units || $current)
            <polygon points="{{ $points($shape['polygon']) }}" />
        @endif
        @if ($unit)
            @php [$x, $y] = App\Support\PlanGeometry::interiorPoint($shape['polygon']); @endphp
            <title>{{ $label }}</title>
            <text x="{{ $x }}" y="{{ $y - 0.1 }}" class="plan-number">{{ $unit->number }}</text>
            <text x="{{ $x }}" y="{{ $y + 1.15 }}" class="plan-area">{{ Number::format($unit->area, locale: app()->getLocale()) }}</text>
        @endif
        @if ($link)
            </a>
        @elseif ($current || $units)
            </g>
        @endif
    @endforeach
</svg>
