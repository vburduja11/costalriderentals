<?php

namespace App\Http\Controllers\Site;

use App\Domain\Booking\RentalRequirements;
use App\Http\Controllers\Controller;
use App\Models\VehicleClass;
use Illuminate\Contracts\View\View;

final class FleetController extends Controller
{
    public function index(): View
    {
        return view('site.cars.index', [
            'classes' => VehicleClass::query()->bookable()->with('showcase.photos')->get(),
        ]);
    }

    public function show(string $slug, RentalRequirements $requirements): View
    {
        $class = VehicleClass::query()->bookable()->where('slug', $slug)->with('showcase.photos')->firstOrFail();

        return view('site.cars.show', [
            'class' => $class,
            'others' => VehicleClass::query()->bookable()->whereKeyNot($class->id)->with('showcase.photos')->limit(3)->get(),
            'age' => $requirements->find('age', $class),
            'deposit' => $requirements->find('deposit', $class),
            'fuel' => $requirements->find('fuel', $class),
        ]);
    }
}
