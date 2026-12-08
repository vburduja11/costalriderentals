<?php

/*
| Used only by tests/Concurrency: places one checkout hold from its own PHP
| process and prints HELD <id> or FULL.
*/

use App\Domain\Booking\Actions\PlaceHold;
use App\Domain\Booking\NotAvailable;
use App\Domain\Booking\TripWindow;
use App\Models\VehicleClass;
use Illuminate\Contracts\Console\Kernel;

require __DIR__.'/../../vendor/autoload.php';
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

[, $classId, $pickup, $return] = $argv;

try {
    $hold = app(PlaceHold::class)->run(VehicleClass::findOrFail($classId), TripWindow::fromLocal($pickup, $return));
    echo "HELD {$hold->id}";
} catch (NotAvailable) {
    echo 'FULL';
}
