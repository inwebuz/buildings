<?php

namespace App\Support;

use App\Enums\OpeningType;
use App\Enums\RoomKind;
use App\Enums\UnitType;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Floor plan geometry in metres: x goes right, y goes down, as on the drawing.
 * The same shapes feed the 2D plan, the sales grid and the 3D building.
 */
final class PlanGeometry
{
    /** Tolerance in metres for shapes that share a wall. */
    private const EPSILON = 0.02;

    /** A window or a door may stand this far from the wall line. */
    private const WALL_REACH = 0.05;

    /** @return array{outline: array, units: array, common: array} */
    public static function validate(array $geometry): array
    {
        $point = ['required', 'numeric', 'between:-1000,1000'];
        $data = Validator::make($geometry, [
            'outline' => ['required', 'array', 'min:3', 'max:200'],
            'outline.*' => ['required', 'array', 'size:2'],
            'outline.*.*' => $point,
            'units' => ['present', 'array', 'max:300'],
            'units.*.code' => ['required', 'string', 'max:30', 'distinct:strict', 'regex:/^[\pL\pN_-]+$/u'],
            'units.*.entrance' => ['nullable', 'integer', 'between:1,50'],
            'units.*.type' => ['required', Rule::enum(UnitType::class)],
            'units.*.rooms' => ['nullable', 'integer', 'between:0,20'],
            'units.*.polygon' => ['required', 'array', 'min:3', 'max:100'],
            'units.*.polygon.*' => ['required', 'array', 'size:2'],
            'units.*.polygon.*.*' => $point,
            'units.*.layout' => ['nullable', 'array:rooms,openings'],
            'units.*.layout.rooms' => ['required_with:units.*.layout', 'array', 'min:1', 'max:30'],
            'units.*.layout.rooms.*.kind' => ['required', Rule::enum(RoomKind::class)],
            'units.*.layout.rooms.*.area' => ['nullable', 'numeric', 'between:0.1,1000'],
            'units.*.layout.rooms.*.polygon' => ['required', 'array', 'min:3', 'max:60'],
            'units.*.layout.rooms.*.polygon.*' => ['required', 'array', 'size:2'],
            'units.*.layout.rooms.*.polygon.*.*' => $point,
            'units.*.layout.openings' => ['array', 'max:60'],
            'units.*.layout.openings.*.type' => ['required', Rule::enum(OpeningType::class)],
            'units.*.layout.openings.*.swing' => ['nullable', Rule::in([1, -1])],
            'units.*.layout.openings.*.line' => ['required', 'array', 'size:2'],
            'units.*.layout.openings.*.line.*' => ['required', 'array', 'size:2'],
            'units.*.layout.openings.*.line.*.*' => $point,
            'common' => ['present', 'array', 'max:100'],
            'common.*.polygon' => ['required', 'array', 'min:3', 'max:100'],
            'common.*.polygon.*' => ['required', 'array', 'size:2'],
            'common.*.polygon.*.*' => $point,
        ], attributes: [
            'outline' => 'контур этажа',
            'units.*.code' => 'код помещения',
            'units.*.polygon' => 'контур помещения',
            'units.*.layout.rooms' => 'комнаты',
        ])->validate();

        $outline = self::normalize($data['outline']);
        $units = array_map(fn (array $unit): array => [
            'code' => $unit['code'],
            'entrance' => isset($unit['entrance']) ? (int) $unit['entrance'] : null,
            'type' => $unit['type'],
            'rooms' => isset($unit['rooms']) ? (int) $unit['rooms'] : null,
            'polygon' => self::normalize($unit['polygon']),
            'layout' => empty($unit['layout']) ? null : self::layout($unit['layout']),
        ], array_values($data['units']));
        $common = array_map(
            fn (array $shape): array => ['polygon' => self::normalize($shape['polygon'])],
            array_values($data['common']),
        );

        self::assertConsistent($outline, $units, $common);

        return compact('outline', 'units', 'common');
    }

    /** What the building needs from the rooms: windows and balconies of the unit. */
    public static function facadeOpenings(array $unit): ?array
    {
        return isset($unit['layout']) ? array_values(array_map(
            fn (array $opening): array => ['line' => $opening['line'], 'balcony' => $opening['type'] === OpeningType::Balcony->value],
            array_filter($unit['layout']['openings'], fn (array $opening): bool => OpeningType::from($opening['type'])->isFacade()),
        )) : null;
    }

    private static function layout(array $layout): array
    {
        return [
            'rooms' => array_map(fn (array $room): array => [
                'kind' => $room['kind'],
                'area' => isset($room['area']) ? round((float) $room['area'], 2) : null,
                'polygon' => self::normalize($room['polygon']),
            ], array_values($layout['rooms'])),
            'openings' => array_map(fn (array $opening): array => [
                'type' => $opening['type'],
                'swing' => (int) ($opening['swing'] ?? 1),
                'line' => self::normalize($opening['line']),
            ], array_values($layout['openings'] ?? [])),
        ];
    }

    public static function area(array $polygon): float
    {
        $sum = 0.0;
        foreach (self::edges($polygon) as [$a, $b]) {
            $sum += $a[0] * $b[1] - $b[0] * $a[1];
        }

        return round(abs($sum) / 2, 2);
    }

    private static function assertConsistent(array $outline, array $units, array $common): void
    {
        $shapes = [];
        foreach ($units as $unit) {
            $shapes[] = ['Помещение '.$unit['code'], $unit['polygon']];
        }
        foreach ($common as $index => $shape) {
            $shapes[] = ['Общая зона '.($index + 1), $shape['polygon']];
        }

        self::assertShapes(['Контур этажа', $outline], $shapes, 'контур этажа');
        foreach ($units as $unit) {
            if ($unit['layout']) {
                self::assertLayout($unit, $outline);
            }
        }
    }

    private static function assertLayout(array $unit, array $outline): void
    {
        $name = 'Помещение '.$unit['code'];
        $rooms = array_map(fn (array $room, int $index): array => [
            "$name, ".mb_strtolower(RoomKind::from($room['kind'])->getLabel()).' ('.($index + 1).')', $room['polygon'],
        ], $unit['layout']['rooms'], array_keys($unit['layout']['rooms']));
        self::assertShapes([$name, $unit['polygon']], $rooms, 'контур помещения');

        foreach ($unit['layout']['openings'] as $index => $opening) {
            $type = OpeningType::from($opening['type']);
            $title = "$name, ".mb_strtolower($type->getLabel()).' ('.($index + 1).')';
            [$a, $b] = $opening['line'];
            $length = hypot($b[0] - $a[0], $b[1] - $a[1]);
            if ($length < 0.4 || $length > 8) {
                self::fail("$title: ширина должна быть от 0,4 до 8 м.");
            }
            $onRoom = array_filter($unit['layout']['rooms'], fn (array $room): bool => self::onOneEdge($room['polygon'], $a, $b));
            if (! $onRoom) {
                self::fail("$title: должно стоять на стене одной из комнат.");
            }
            $outside = self::onOneEdge($unit['polygon'], $a, $b);
            if ($type->isFacade() && ! self::onOneEdge($outline, $a, $b)) {
                self::fail("$title: должно стоять на наружной стене дома.");
            }
            if ($type === OpeningType::Entrance && ! $outside) {
                self::fail("$title: должно стоять на границе помещения.");
            }
            if (in_array($type, [OpeningType::Door, OpeningType::Passage], true) && $outside) {
                self::fail("$title: ведёт за пределы помещения. Для входа есть отдельный тип.");
            }
        }
    }

    private static function onOneEdge(array $polygon, array $a, array $b): bool
    {
        foreach (self::edges($polygon) as $edge) {
            if (self::distance($edge, $a) <= self::WALL_REACH && self::distance($edge, $b) <= self::WALL_REACH) {
                return true;
            }
        }

        return false;
    }

    /** Every shape is sound, stays inside the outer one and does not cover the others. */
    private static function assertShapes(array $outer, array $shapes, string $outerName): void
    {
        $outline = $outer[1];
        foreach ([$outer, ...$shapes] as [$name, $polygon]) {
            if (self::area($polygon) < 0.5) {
                self::fail("$name: слишком маленькая площадь.");
            }
            if (self::selfIntersects($polygon)) {
                self::fail("$name: линии пересекают сами себя.");
            }
        }

        foreach ($shapes as [$name, $polygon]) {
            foreach (self::samples($polygon) as $point) {
                if (! self::contains($outline, $point) && self::distance($outline, $point) > self::EPSILON) {
                    self::fail("$name: выходит за $outerName.");
                }
            }
        }

        foreach ($shapes as $i => [$name, $polygon]) {
            foreach (array_slice($shapes, $i + 1) as [$otherName, $other]) {
                if (self::overlap($polygon, $other)) {
                    self::fail("$name и $otherName накладываются друг на друга.");
                }
            }
        }
    }

    /** Shared walls are fine: only points clearly inside the other shape count. */
    private static function overlap(array $first, array $second): bool
    {
        foreach ([[$first, $second], [$second, $first]] as [$shape, $target]) {
            foreach ([...self::samples($shape), self::interiorPoint($shape)] as $point) {
                if (self::contains($target, $point) && self::distance($target, $point) > self::EPSILON) {
                    return true;
                }
            }
        }

        return false;
    }

    /** Points along every edge, at most 0.25 m apart. */
    private static function samples(array $polygon): array
    {
        $points = [];
        foreach (self::edges($polygon) as [$a, $b]) {
            $steps = max(1, (int) ceil(hypot($b[0] - $a[0], $b[1] - $a[1]) / 0.25));
            for ($i = 0; $i < $steps; $i++) {
                $t = $i / $steps;
                $points[] = [$a[0] + ($b[0] - $a[0]) * $t, $a[1] + ($b[1] - $a[1]) * $t];
            }
        }

        return $points;
    }

    /** Where a caption fits best: prefers a wide and a tall strip, so it stays in the main part of an L-shaped room. */
    public static function labelPoint(array $polygon): array
    {
        $ys = array_values(array_unique(array_column($polygon, 1)));
        sort($ys);
        $best = $polygon[0];
        $score = -1.0;
        for ($i = 1; $i < count($ys); $i++) {
            $y = ($ys[$i - 1] + $ys[$i]) / 2;
            foreach (self::spans($polygon, $y) as [$from, $to]) {
                $current = ($to - $from) * ($ys[$i] - $ys[$i - 1]);
                if ($current > $score) {
                    [$score, $best] = [$current, [round(($from + $to) / 2, 3), round($y, 3)]];
                }
            }
        }

        return $best;
    }

    /** Parts of a horizontal line that lie inside the shape. */
    private static function spans(array $polygon, float $y): array
    {
        $xs = [];
        foreach (self::edges($polygon) as [$a, $b]) {
            if (($a[1] > $y) !== ($b[1] > $y)) {
                $xs[] = $a[0] + ($y - $a[1]) * ($b[0] - $a[0]) / ($b[1] - $a[1]);
            }
        }
        sort($xs);

        return array_chunk($xs, 2);
    }

    /** Middle of the widest horizontal span through the shape. */
    public static function interiorPoint(array $polygon): array
    {
        $ys = array_values(array_unique(array_column($polygon, 1)));
        sort($ys);
        $best = $polygon[0];
        $width = 0.0;
        for ($i = 1; $i < count($ys); $i++) {
            $y = ($ys[$i - 1] + $ys[$i]) / 2;
            foreach (self::spans($polygon, $y) as [$from, $to]) {
                if ($width < $to - $from) {
                    $width = $to - $from;
                    $best = [($from + $to) / 2, $y];
                }
            }
        }

        return $best;
    }

    private static function selfIntersects(array $polygon): bool
    {
        $edges = self::edges($polygon);
        $count = count($edges);
        for ($i = 0; $i < $count; $i++) {
            for ($j = $i + 2; $j < $count; $j++) {
                if ($i === 0 && $j === $count - 1) {
                    continue;
                }
                if (self::segmentsTouch(...$edges[$i], ...$edges[$j])) {
                    return true;
                }
            }
        }

        return false;
    }

    private static function segmentsTouch(array $a, array $b, array $c, array $d): bool
    {
        $side = fn (array $p, array $q, array $r): int => (($q[0] - $p[0]) * ($r[1] - $p[1]) - ($q[1] - $p[1]) * ($r[0] - $p[0])) <=> 0;
        if ($side($a, $b, $c) !== $side($a, $b, $d) && $side($c, $d, $a) !== $side($c, $d, $b)) {
            return true;
        }

        return $side($a, $b, $c) === 0 && $side($a, $b, $d) === 0
            && max(min($a[0], $b[0]), min($c[0], $d[0])) <= min(max($a[0], $b[0]), max($c[0], $d[0]))
            && max(min($a[1], $b[1]), min($c[1], $d[1])) <= min(max($a[1], $b[1]), max($c[1], $d[1]));
    }

    private static function contains(array $polygon, array $point): bool
    {
        $inside = false;
        foreach (self::edges($polygon) as [$a, $b]) {
            if (($a[1] > $point[1]) !== ($b[1] > $point[1])
                && $point[0] < ($b[0] - $a[0]) * ($point[1] - $a[1]) / ($b[1] - $a[1]) + $a[0]) {
                $inside = ! $inside;
            }
        }

        return $inside;
    }

    private static function distance(array $polygon, array $point): float
    {
        $best = INF;
        foreach (self::edges($polygon) as [$a, $b]) {
            $dx = $b[0] - $a[0];
            $dy = $b[1] - $a[1];
            $length = $dx ** 2 + $dy ** 2;
            $t = $length > 0 ? max(0, min(1, (($point[0] - $a[0]) * $dx + ($point[1] - $a[1]) * $dy) / $length)) : 0;
            $best = min($best, hypot($point[0] - $a[0] - $t * $dx, $point[1] - $a[1] - $t * $dy));
        }

        return $best;
    }

    private static function edges(array $polygon): array
    {
        $edges = [];
        foreach ($polygon as $i => $point) {
            $edges[] = [$point, $polygon[($i + 1) % count($polygon)]];
        }

        return $edges;
    }

    private static function normalize(array $polygon): array
    {
        return array_map(
            fn (array $point): array => array_map(fn ($value): float => round((float) $value, 3), array_values($point)),
            array_values($polygon),
        );
    }

    private static function fail(string $message): never
    {
        throw ValidationException::withMessages(['geometry' => $message]);
    }
}
