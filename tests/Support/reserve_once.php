<?php

/** One buyer in the parallel booking test: php reserve_once.php <unit id> <client id> <start time>. */

use App\Models\Client;
use App\Models\User;
use App\Services\Sales\DealService;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

require __DIR__.'/../../vendor/autoload.php';
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

if (! str_ends_with(DB::connection()->getDatabaseName(), '_test')) {
    fwrite(STDERR, 'Refusing to run outside a test database');
    exit(2);
}

[, $unitId, $clientId, $startAt] = $argv;
$client = Client::query()->findOrFail($clientId);
$user = User::query()->findOrFail($client->manager_id);
$user->load('roles');
while (microtime(true) < (float) $startAt) {
    usleep(200);
}

try {
    app(DealService::class)->open($user, $client, [(int) $unitId], now()->addDay());
    echo 'booked';
} catch (ValidationException) {
    echo 'refused';
}
