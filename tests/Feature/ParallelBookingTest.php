<?php

namespace Tests\Feature;

use App\Enums\UnitStatus;
use App\Models\Client;
use App\Models\Reservation;
use App\Models\Unit;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Component\Process\Process;
use Tests\TestCase;

/**
 * Row locks cannot be checked on SQLite, so this test needs MySQL or MariaDB:
 * TEST_MYSQL_DATABASE=buildings_test php artisan test --group=mysql
 * The database is wiped, therefore its name must end with "_test".
 */
#[Group('mysql')]
class ParallelBookingTest extends TestCase
{
    public function test_only_one_of_parallel_buyers_gets_the_unit(): void
    {
        $database = getenv('TEST_MYSQL_DATABASE');
        if (! $database) {
            $this->markTestSkipped('TEST_MYSQL_DATABASE is not set');
        }
        $this->assertStringEndsWith('_test', $database);
        config(['database.default' => 'mysql', 'database.connections.mysql.database' => $database, 'database.connections.mysql.url' => null]);
        DB::purge();
        $this->artisan('migrate:fresh', ['--seed' => true, '--force' => true])->assertSuccessful();

        $clients = Client::query()->limit(4)->pluck('id');
        $units = Unit::query()->where('status', UnitStatus::Free)->limit(4)->pluck('id');
        foreach ($units as $unit) {
            $startAt = microtime(true) + 2.5;
            $buyers = $clients->map(function (int $client) use ($unit, $startAt, $database): Process {
                $process = new Process([PHP_BINARY, base_path('tests/Support/reserve_once.php'), $unit, $client, $startAt], base_path(), [
                    'APP_ENV' => 'testing', 'DB_CONNECTION' => 'mysql', 'DB_DATABASE' => $database, 'DB_URL' => '', 'CACHE_STORE' => 'array',
                ]);
                $process->start();

                return $process;
            });
            $results = $buyers->map(function (Process $process): string {
                $process->wait();
                $this->assertSame(0, $process->getExitCode(), $process->getErrorOutput().$process->getOutput());

                return $process->getOutput();
            })->sort()->values()->all();

            $this->assertSame(['booked', 'refused', 'refused', 'refused'], $results);
            $this->assertSame(1, Reservation::query()->where('unit_id', $unit)->count());
        }
    }
}
