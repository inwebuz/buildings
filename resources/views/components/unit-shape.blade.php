@props(['shape', 'side' => null, 'ratio' => 0.8, 'labels' => false])

{{-- Outline of a unit with its rooms, when they are marked, and its overall size in metres. The same side gives drawings the same scale. --}}
@php
    $side ??= max($shape['width'] + 2.4, ($shape['depth'] + 1.8) / $ratio);
    $meters = fn (float $value): string => Number::format($value, locale: app()->getLocale());
    $points = fn (array $polygon): string => collect($polygon)->map(fn (array $point): string => implode(',', $point))->implode(' ');
    $number = fn (float $value): float => round($value, 3);
@endphp
<svg viewBox="-0.2 {{ $shape['depth'] + 1.6 - $side * $ratio }} {{ $side }} {{ $side * $ratio }}" {{ $attributes->class(['drawing', 'has-rooms' => $shape['rooms']]) }}>
    @foreach ($shape['rooms'] as $room)
        <polygon points="{{ $points($room['polygon']) }}" class="drawing-room" data-kind="{{ $room['kind'] }}" />
    @endforeach
    <polygon points="{{ $points($shape['polygon']) }}" class="drawing-outline" />
    @foreach ($shape['openings'] as $opening)
        @php
            [[$x1, $y1], [$x2, $y2]] = $opening['line'];
            // The leaf is drawn open: a quarter of a circle around the hinge.
            [$tipX, $tipY] = [$number($x1 - ($y2 - $y1) * $opening['swing']), $number($y1 + ($x2 - $x1) * $opening['swing'])];
            $radius = $number(hypot($x2 - $x1, $y2 - $y1));
        @endphp
        <line x1="{{ $x1 }}" y1="{{ $y1 }}" x2="{{ $x2 }}" y2="{{ $y2 }}" class="drawing-{{ $opening['type'] }}" />
        @if (in_array($opening['type'], ['door', 'entrance'], true))
            <path d="M{{ $x1 }} {{ $y1 }}L{{ $tipX }} {{ $tipY }}A{{ $radius }} {{ $radius }} 0 0 {{ $opening['swing'] > 0 ? 0 : 1 }} {{ $x2 }} {{ $y2 }}" class="drawing-leaf" />
        @endif
    @endforeach
    @if ($labels)
        @foreach ($shape['rooms'] as $room)
            @php [$x, $y] = App\Support\PlanGeometry::labelPoint($room['polygon']); @endphp
            <text x="{{ $x }}" y="{{ $y + 0.15 }}" text-anchor="middle" class="drawing-area">{{ $meters($room['area']) }}</text>
        @endforeach
    @endif
    <text x="{{ $shape['width'] / 2 }}" y="{{ $shape['depth'] + 1.1 }}" text-anchor="middle">{{ $meters($shape['width']) }}</text>
    <text x="{{ $shape['width'] + 0.4 }}" y="{{ $shape['depth'] / 2 + 0.25 }}">{{ $meters($shape['depth']) }}</text>
</svg>
