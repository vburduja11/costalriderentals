<?php

namespace App\Domain\Inspections\Actions;

use App\Domain\Inspections\InspectionChecklist;
use App\Domain\Inspections\InspectionPhotos;
use App\Enums\DamageType;
use App\Enums\InspectionType;
use App\Enums\PhotoAngle;
use App\Models\Inspection;
use App\Models\InspectionDamage;
use App\Models\InspectionItem;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Saves each iPad step as it is finished (spec I4: "saves after every step so it can resume").
 * 1 Photos · 2 Miles & fuel · 3 Quick check · 4 Damage (return: compare with pickup) · 5 Sign.
 */
final class RecordInspectionStep
{
    public const VIEWS = ['left', 'right', 'front', 'rear', 'top'];

    public function __construct(private InspectionPhotos $photos) {}

    public function addPhoto(Inspection $inspection, PhotoAngle $angle, string $bytes): void
    {
        $this->photos->store($inspection, $angle, $bytes);
    }

    /** Step 1: all 8 walk-around photos. */
    public function photosDone(Inspection $inspection): void
    {
        $this->open($inspection);
        $missing = array_filter(PhotoAngle::required(), fn (PhotoAngle $a) => $inspection->photoFor($a) === null);
        if ($missing !== []) {
            throw ValidationException::withMessages(['photos' => 'Take the '.strtolower(reset($missing)->label()).' photo next ('.(8 - count($missing)).' of 8 done).']);
        }
        $this->advance($inspection, 2);
    }

    /** Step 2: miles typed from the dashboard (the photo is the proof), fuel in eighths. */
    public function milesAndFuel(Inspection $inspection, mixed $odometer, mixed $fuelEighths): void
    {
        $this->open($inspection);
        $errors = [];
        $miles = filter_var($odometer, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0, 'max_range' => 2_000_000]]);
        if ($miles === false) {
            $errors['odometer'] = 'Type the miles shown on the dashboard.';
        } else {
            $floor = $inspection->isReturn()
                ? (int) $inspection->reservation->inspection(InspectionType::Pickup)?->odometer
                : (int) $inspection->vehicle?->odometer;
            if ($miles < $floor) {
                $errors['odometer'] = 'That is lower than the last reading ('.number_format($floor).' miles). Please check the dashboard.';
            }
        }
        $fuel = filter_var($fuelEighths, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0, 'max_range' => 8]]);
        if ($fuel === false) {
            $errors['fuel'] = 'Tap the fuel level.';
        }
        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }
        $inspection->update(['odometer' => $miles, 'fuel_eighths' => $fuel]);
        $this->advance($inspection, 3);
    }

    /**
     * Step 3: "Yes, all good" marks the 15 checks OK and the 14 areas Good. Otherwise only the
     * items that need fixing are given, keyed by item key: result, remarks, cost to fix (cents).
     *
     * @param  array<string, array{result?: string|null, remarks?: string|null, cost_cents?: int|null}>  $issues
     */
    public function checks(Inspection $inspection, bool $allGood, array $issues = []): void
    {
        $this->open($inspection);
        $issues = array_filter($issues, fn ($i) => ($i['result'] ?? null) !== null && ! in_array($i['result'], ['ok', 'good'], true));
        if (! $allGood && $issues === []) {
            throw ValidationException::withMessages(['checks' => 'Pick what needs fixing, or tap “Yes, all good”.']);
        }

        InspectionChecklist::ensure();
        DB::transaction(function () use ($inspection, $allGood, $issues) {
            $total = 0;
            foreach (InspectionItem::query()->where('is_active', true)->get() as $item) {
                $allowed = $item->group === 'check' ? InspectionChecklist::CHECK_RESULTS : InspectionChecklist::CONDITION_RESULTS;
                $issue = $allGood ? null : ($issues[$item->key] ?? null);
                $result = $issue['result'] ?? ($item->group === 'check' ? 'ok' : 'good');
                if (! in_array($result, $allowed, true)) {
                    throw ValidationException::withMessages(['checks' => "“{$item->label}” can only be ".implode(', ', $allowed).'.']);
                }
                $cost = max(0, (int) ($issue['cost_cents'] ?? 0));
                $total += $cost;
                $inspection->results()->updateOrCreate(['inspection_item_id' => $item->id], [
                    'result' => $result, 'remarks' => $issue['remarks'] ?? null, 'recondition_cents' => $cost,
                ]);
            }
            $inspection->update(['all_good' => $allGood, 'reconditioning_cents' => $total]);
        });
        $this->advance($inspection, 4);
    }

    /** Step 4: a mark on the diagram, with an optional close-up photo. Return marks are new damage. */
    public function addDamage(Inspection $inspection, string $view, float $x, float $y, string $type, ?string $note = null, ?string $photoBytes = null): InspectionDamage
    {
        $this->open($inspection);
        if (! in_array($view, self::VIEWS, true) || DamageType::tryFrom($type) === null) {
            throw ValidationException::withMessages(['damage' => 'Tap the car where the damage is, then pick what it is.']);
        }
        $damage = $inspection->damages()->create([
            'view' => $view, 'x_pct' => max(0, min(100, $x)), 'y_pct' => max(0, min(100, $y)),
            'type' => $type, 'note' => $note !== null ? mb_substr(trim($note), 0, 190) : null, 'is_new' => $inspection->isReturn(),
        ]);
        if ($photoBytes !== null) {
            $this->photos->store($inspection, PhotoAngle::Damage, $photoBytes, $damage);
        }
        $inspection->update(['no_new_damage' => false]);
        $inspection->unsetRelation('damages');

        return $damage;
    }

    public function removeDamage(Inspection $inspection, InspectionDamage $damage): void
    {
        $this->open($inspection);
        abort_unless($damage->inspection_id === $inspection->id, 404);
        $damage->photos->each(fn ($p) => $this->photos->delete($p));
        $damage->delete();
        $inspection->unsetRelation('damages');
    }

    /** Return only: is this angle the same as at pickup? */
    public function compare(Inspection $inspection, PhotoAngle $angle, string $result): void
    {
        $this->open($inspection);
        abort_unless($inspection->isReturn() && in_array($result, ['same', 'new_damage'], true), 422);
        $photo = $inspection->photoFor($angle) ?? throw ValidationException::withMessages(['compare' => 'Take the '.strtolower($angle->label()).' photo first.']);
        $photo->update(['compare_result' => $result]);
        $inspection->unsetRelation('photos');
    }

    /** Step 4 done: "No new damage", or the marks made. A return needs every angle compared. */
    public function damageDone(Inspection $inspection, bool $noNewDamage): void
    {
        $this->open($inspection);
        $inspection->load(['damages', 'photos']);
        if ($inspection->isReturn()) {
            $unchecked = array_filter(PhotoAngle::required(), fn (PhotoAngle $a) => $inspection->photoFor($a)?->compare_result === null);
            if ($unchecked !== []) {
                throw ValidationException::withMessages(['compare' => 'Compare the '.strtolower(reset($unchecked)->label()).' photo with pickup first.']);
            }
            $flagged = $inspection->photos->where('compare_result', 'new_damage')->isNotEmpty();
            if ($flagged && $inspection->newDamages()->isEmpty()) {
                throw ValidationException::withMessages(['damage' => 'You marked new damage: tap the car where it is so it goes on the report.']);
            }
            $noNewDamage = $inspection->newDamages()->isEmpty();
        } elseif ($noNewDamage && $inspection->damages->isNotEmpty()) {
            $noNewDamage = false;
        }
        $inspection->update(['no_new_damage' => $noNewDamage]);
        $this->advance($inspection, 5);
    }

    public function back(Inspection $inspection, int $step): void
    {
        $this->open($inspection);
        $inspection->update(['current_step' => max(1, min($step, $inspection->current_step))]);
    }

    private function open(Inspection $inspection): void
    {
        if ($inspection->isCompleted()) {
            throw ValidationException::withMessages(['inspection' => 'This inspection is finished and can not change.']);
        }
    }

    private function advance(Inspection $inspection, int $step): void
    {
        $inspection->update(['current_step' => max($inspection->current_step, $step)]);
    }
}
