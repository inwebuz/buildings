<?php

namespace Database\Seeders;

/** Rooms, windows and doors of the fictional apartments on the demo floor. */
final class DemoLayouts
{
    public static function apply(array $geometry): array
    {
        $layouts = [
            '1A' => [self::small(), [0, 0], 7, false],
            '1B' => [self::small(), [11, 0], 7, true],
            '2A' => [self::small(), [18, 0], 7, false],
            '2B' => [self::corner(), [29, 0], 9, false],
            '1C' => [self::wide(8.5), [9.5, 6.4], 8.5, false],
            '1D' => [self::wide(9.5), [0, 6.4], 9.5, true],
            '2C' => [self::wide(11, true), [27, 6.4], 11, false],
            '2D' => [self::wide(9), [18, 6.4], 9, true],
        ];
        foreach ($geometry['units'] as &$unit) {
            if (isset($layouts[$unit['code']])) {
                $unit['layout'] = self::place(...$layouts[$unit['code']]);
            }
        }

        return $geometry;
    }

    /** Moves a layout to its place on the floor; a mirrored one is flipped left to right. */
    private static function place(array $layout, array $origin, float $width, bool $mirrored): array
    {
        $point = fn (array $point): array => [$origin[0] + ($mirrored ? $width - $point[0] : $point[0]), $origin[1] + $point[1]];

        return [
            'rooms' => array_map(fn (array $room): array => ['kind' => $room[0], 'polygon' => array_map($point, $room[1])], $layout[0]),
            'openings' => array_map(fn (array $opening): array => [
                'type' => $opening[0],
                'line' => array_map($point, [$opening[1], $opening[2]]),
                'swing' => ($opening[3] ?? 1) * ($mirrored ? -1 : 1),
            ], $layout[1]),
        ];
    }

    private static function rect(float $x1, float $y1, float $x2, float $y2): array
    {
        return [[$x1, $y1], [$x2, $y1], [$x2, $y2], [$x1, $y2]];
    }

    /** 7 × 6.4 m, windows on one side. */
    private static function small(): array
    {
        return [[
            ['living', self::rect(0, 0, 3.8, 4.6)],
            ['kitchen', self::rect(3.8, 0, 7, 3.6)],
            ['bath', self::rect(0, 4.6, 2.4, 6.4)],
            ['hall', [[2.4, 4.6], [3.8, 4.6], [3.8, 3.6], [7, 3.6], [7, 4.4], [5.4, 4.4], [5.4, 6.4], [2.4, 6.4]]],
            ['storage', self::rect(5.4, 4.4, 7, 6.4)],
        ], [
            ['window', [1, 0], [2.8, 0]],
            ['balcony', [4.6, 0], [6.2, 0]],
            ['door', [2.7, 4.6], [3.5, 4.6], -1],
            ['door', [4.2, 3.6], [5, 3.6], -1],
            ['door', [2.4, 5.2], [2.4, 5.9]],
            ['door', [5.4, 4.9], [5.4, 5.6], -1],
            ['entrance', [4, 6.4], [4.9, 6.4], -1],
        ]];
    }

    /** 9 × 6.4 m, windows on two sides. */
    private static function corner(): array
    {
        return [[
            ['kitchen', self::rect(0, 0, 2.8, 4.2)],
            ['living', self::rect(2.8, 0, 6, 4.2)],
            ['bedroom', self::rect(6, 0, 9, 4.2)],
            ['bath', self::rect(0, 4.2, 1.8, 6.4)],
            ['hall', self::rect(1.8, 4.2, 7, 6.4)],
            ['storage', self::rect(7, 4.2, 9, 6.4)],
        ], [
            ['window', [0.7, 0], [2.1, 0]],
            ['balcony', [3.6, 0], [5.2, 0]],
            ['window', [6.8, 0], [8.2, 0]],
            ['window', [9, 1.3], [9, 2.7]],
            ['door', [1.95, 4.2], [2.65, 4.2], -1],
            ['door', [4, 4.2], [4.8, 4.2], -1],
            ['door', [6.1, 4.2], [6.9, 4.2], -1],
            ['door', [1.8, 5], [1.8, 5.7]],
            ['door', [7, 4.9], [7, 5.6], -1],
            ['entrance', [3.2, 6.4], [4.1, 6.4], -1],
        ]];
    }

    /** L-shaped, 8 m deep, with a 3 m wing beside the corridor on the right. */
    private static function wide(float $w, bool $kids = false): array
    {
        [$living, $kitchen, $bedroom] = $kids ? [3.4, 5.8, 8.3] : [round(3.3 + ($w - 8.5) * 0.6, 2), $w - 2.8, $w - 2.8];
        $rooms = [
            ['living', self::rect(0, 3.9, $living, 8)],
            ['kitchen', self::rect($living, 3.9, $kitchen, 8)],
            ['bedroom', self::rect($bedroom, 3.9, $w, 8)],
            ['storage', self::rect(0, 1.6, 1.8, 3.9)],
            ['hall', [[1.8, 1.6], [$w - 3, 1.6], [$w - 3, 1.9], [$w - 1.5, 1.9], [$w - 1.5, 3.9], [1.8, 3.9]]],
            ['bath', self::rect($w - 3, 0, $w, 1.9)],
            ['toilet', self::rect($w - 1.5, 1.9, $w, 3.9)],
        ];
        $openings = [
            ['balcony', [0.9, 8], [2.5, 8]],
            ['window', [($living + $kitchen) / 2 - 0.7, 8], [($living + $kitchen) / 2 + 0.7, 8]],
            ['window', [($bedroom + $w) / 2 - 0.75, 8], [($bedroom + $w) / 2 + 0.75, 8]],
            ['door', [2.1, 3.9], [2.9, 3.9]],
            ['door', [$living + 0.4, 3.9], [$living + 1.2, 3.9]],
            ['door', [$bedroom + 0.2, 3.9], [$bedroom + 1, 3.9]],
            ['door', [1.8, 2.4], [1.8, 3.1]],
            ['door', [$w - 2.7, 1.9], [$w - 2, 1.9], -1],
            ['door', [$w - 1.5, 2.4], [$w - 1.5, 3.1], -1],
            ['entrance', [3, 1.6], [3.9, 1.6]],
        ];
        if ($kids) {
            $rooms[] = ['kids', self::rect($kitchen, 3.9, $bedroom, 8)];
            $openings[] = ['window', [$kitchen + 0.55, 8], [$kitchen + 1.95, 8]];
            $openings[] = ['door', [$kitchen + 0.2, 3.9], [$kitchen + 1, 3.9]];
            $openings[] = ['window', [$w, 5.3], [$w, 6.7]];
        }

        return [$rooms, $openings];
    }
}
