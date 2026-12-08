<?php

namespace App\Domain\Inspections;

use App\Models\InspectionItem;

/**
 * Paper page 3 lists (spec "4. Inspections"): 15 mechanical and safety checks and 14 condition
 * areas. Seeded once; staff can rename or switch items off in Settings later.
 */
final class InspectionChecklist
{
    /** @var array<string, string> */
    public const CHECKS = [
        'engine_oil' => 'Engine oil',
        'master_cylinder_fluid' => 'Master cylinder fluid',
        'transmission_fluid' => 'Transmission fluid',
        'air_filter' => 'Air filter',
        'rear_axle_fluid' => 'Rear axle fluid',
        'pollution_control' => 'Pollution control equipment',
        'front_brakes' => 'Front brakes',
        'spare_tire_jack' => 'Spare tire and jack',
        'rear_brakes' => 'Rear brakes',
        'tire_tread_pressure' => 'Tire tread and pressure',
        'antifreeze' => 'Antifreeze level',
        'headlights' => 'Headlights (high and low)',
        'turn_signals' => 'Turn signals',
        'brake_tail_lights' => 'Rear brake and tail lights',
        'seatbelts_interior' => 'Seatbelts and interior safety',
    ];

    /** @var array<string, string> */
    public const CONDITIONS = [
        'paint' => 'Paint',
        'body_fenders' => 'Body / fenders',
        'bumpers' => 'Bumpers',
        'upholstery_headliner' => 'Upholstery and headliner',
        'floor_mats' => 'Floor mats',
        'windshield' => 'Windshield',
        'other_glass' => 'Other glass',
        'tires' => 'Tires',
        'brakes' => 'Brakes',
        'mechanical' => 'Mechanical',
        'mechanical_accessories' => 'Mechanical accessories',
        'air_conditioning' => 'Air conditioning',
        'accident_damage' => 'Accident damage',
        'general_appearance' => 'General appearance',
    ];

    public const CHECK_RESULTS = ['ok', 'issue', 'na'];

    public const CONDITION_RESULTS = ['good', 'fair', 'poor'];

    public static function ensure(): void
    {
        if (InspectionItem::query()->exists()) {
            return;
        }
        foreach (['check' => self::CHECKS, 'condition' => self::CONDITIONS] as $group => $items) {
            $sort = 0;
            foreach ($items as $key => $label) {
                InspectionItem::create(['group' => $group, 'key' => $key, 'label' => $label, 'sort' => ++$sort]);
            }
        }
    }
}
