<?php

namespace Tests\Unit;

use App\Support\PlanGeometry;
use Illuminate\Validation\ValidationException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class PlanGeometryTest extends TestCase
{
    private static function rect(float $x1, float $y1, float $x2, float $y2): array
    {
        return [[$x1, $y1], [$x2, $y1], [$x2, $y2], [$x1, $y2]];
    }

    private static function plan(array $first, array $second, string $code = '2'): array
    {
        return ['outline' => self::rect(0, 0, 20, 10), 'common' => [], 'units' => [
            ['code' => '1', 'type' => 'apartment', 'polygon' => $first],
            ['code' => $code, 'type' => 'apartment', 'polygon' => $second],
        ]];
    }

    public function test_shared_walls_are_accepted_and_area_is_measured(): void
    {
        $plan = PlanGeometry::validate(self::plan(self::rect(0, 0, 10, 10), [[10, 0], [20, 0], [20, 10], [15, 10], [15, 5], [10, 5]]));

        $this->assertSame(100.0, PlanGeometry::area($plan['units'][0]['polygon']));
        $this->assertSame(75.0, PlanGeometry::area($plan['units'][1]['polygon']));
    }

    public static function brokenPlans(): array
    {
        return [
            'overlap' => [self::plan(self::rect(0, 0, 10, 10), self::rect(9, 0, 20, 10))],
            'identical shapes' => [self::plan(self::rect(0, 0, 10, 10), self::rect(0, 0, 10, 10))],
            'one inside another' => [self::plan(self::rect(0, 0, 10, 10), self::rect(3, 3, 6, 6))],
            'crossing bars' => [self::plan(self::rect(0, 4, 20, 6), self::rect(9, 0, 11, 10))],
            'outside the outline' => [self::plan(self::rect(0, 0, 10, 10), self::rect(10, 0, 21, 10))],
            'self-intersecting' => [self::plan(self::rect(0, 0, 10, 10), [[10, 0], [20, 10], [20, 0], [10, 8]])],
            'duplicate code' => [self::plan(self::rect(0, 0, 10, 10), self::rect(10, 0, 20, 10), '1')],
            'two points' => [self::plan(self::rect(0, 0, 10, 10), [[10, 0], [20, 0]])],
        ];
    }

    #[DataProvider('brokenPlans')]
    public function test_broken_plans_are_rejected(array $plan): void
    {
        $this->expectException(ValidationException::class);
        PlanGeometry::validate($plan);
    }
}
