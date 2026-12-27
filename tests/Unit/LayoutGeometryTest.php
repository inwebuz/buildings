<?php

namespace Tests\Unit;

use App\Support\PlanGeometry;
use Illuminate\Validation\ValidationException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class LayoutGeometryTest extends TestCase
{
    private static function rect(float $x1, float $y1, float $x2, float $y2): array
    {
        return [[$x1, $y1], [$x2, $y1], [$x2, $y2], [$x1, $y2]];
    }

    private static function plan(array $rooms, array $openings = []): array
    {
        return ['outline' => self::rect(0, 0, 20, 10), 'common' => [], 'units' => [[
            'code' => '1', 'type' => 'apartment', 'polygon' => self::rect(0, 0, 8, 6),
            'layout' => ['rooms' => $rooms, 'openings' => $openings],
        ]]];
    }

    private static function rooms(): array
    {
        return [['kind' => 'living', 'polygon' => self::rect(0, 0, 8, 4)], ['kind' => 'hall', 'polygon' => self::rect(0, 4, 8, 6), 'area' => 15.4]];
    }

    private static function opening(string $type, array $from, array $to): array
    {
        return ['type' => $type, 'line' => [$from, $to]];
    }

    public function test_layout_is_kept_and_facade_gets_only_windows(): void
    {
        $unit = PlanGeometry::validate(self::plan(self::rooms(), [
            self::opening('window', [1, 0], [2.5, 0]), self::opening('balcony', [4, 0], [5.6, 0]),
            self::opening('door', [3, 4], [3.8, 4]), self::opening('entrance', [8, 4.5], [8, 5.4]),
        ]))['units'][0];

        $this->assertSame([null, 15.4], array_column($unit['layout']['rooms'], 'area'));
        $this->assertSame([1, 1, 1, 1], array_column($unit['layout']['openings'], 'swing'));
        $this->assertSame([false, true], array_column(PlanGeometry::facadeOpenings($unit), 'balcony'));
        $this->assertNull(PlanGeometry::facadeOpenings(['layout' => null]));
        // Saved geometry goes through the same check again after every edit.
        $this->assertSame($unit, PlanGeometry::validate(['outline' => self::rect(0, 0, 20, 10), 'common' => [], 'units' => [$unit]])['units'][0]);
    }

    public static function brokenLayouts(): array
    {
        return [
            'no rooms' => [self::plan([])],
            'unknown room' => [self::plan([['kind' => 'cave', 'polygon' => self::rect(0, 0, 8, 6)]])],
            'room outside the unit' => [self::plan([['kind' => 'living', 'polygon' => self::rect(0, 0, 9, 6)]])],
            'rooms overlap' => [self::plan([['kind' => 'living', 'polygon' => self::rect(0, 0, 8, 4)], ['kind' => 'hall', 'polygon' => self::rect(0, 3, 8, 6)]])],
            'window inside' => [self::plan(self::rooms(), [self::opening('window', [1, 4], [2, 4])])],
            'window to a neighbour' => [self::plan(self::rooms(), [self::opening('window', [8, 1], [8, 2])])],
            'door to the street' => [self::plan(self::rooms(), [self::opening('door', [1, 0], [2, 0])])],
            'door in the air' => [self::plan(self::rooms(), [self::opening('door', [1, 2], [2, 2])])],
            'entrance inside' => [self::plan(self::rooms(), [self::opening('entrance', [1, 4], [2, 4])])],
            'too narrow' => [self::plan(self::rooms(), [self::opening('door', [1, 4], [1.1, 4])])],
        ];
    }

    #[DataProvider('brokenLayouts')]
    public function test_broken_layouts_are_rejected(array $plan): void
    {
        $this->expectException(ValidationException::class);
        PlanGeometry::validate($plan);
    }
}
