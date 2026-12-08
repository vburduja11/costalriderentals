<?php

namespace App\Filament\Resources\Inspections\Pages;

use App\Domain\Inspections\Actions\CompleteInspection;
use App\Domain\Inspections\Actions\RecordInspectionStep;
use App\Domain\Inspections\Actions\StartInspection;
use App\Domain\Inspections\InspectionChecklist;
use App\Domain\Inspections\InspectionPhotos;
use App\Enums\DamageType;
use App\Enums\InspectionStatus;
use App\Enums\InspectionType;
use App\Enums\PhotoAngle;
use App\Filament\Resources\Inspections\InspectionResource;
use App\Filament\Resources\Reservations\ReservationResource;
use App\Http\Controllers\Admin\DocumentController;
use App\Models\Inspection;
use App\Models\InspectionDamage;
use App\Models\InspectionItem;
use App\Models\InspectionPhoto;
use App\Models\User;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\Concerns\InteractsWithRecord;
use Filament\Resources\Pages\Page;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;

/**
 * The 5-step iPad inspection (Figma 208:10870 → 208:11143, return compare 210:10952).
 * One job per screen, big buttons; every step is saved so it can be resumed.
 *
 * @property Inspection $record
 */
class RunInspection extends Page
{
    use InteractsWithRecord, WithFileUploads;

    protected static string $resource = InspectionResource::class;

    /** No sidebar or top bar: one job on the screen. */
    protected static string $layout = 'filament-panels::components.layout.base';

    protected string $view = 'filament.inspections.run';

    public int $step = 1;

    public bool $finished = false;

    /** @var TemporaryUploadedFile|null */
    public $shot = null;

    public ?string $shotAngle = null;

    public ?string $odometer = null;

    public ?int $fuel = null;

    public ?bool $allGood = null;

    /** @var array<string, array{result?: string|null, remarks?: string|null, cost?: string|null}> */
    public array $issues = [];

    public bool $addingDamage = false;

    public ?float $damageX = null;

    public ?float $damageY = null;

    public string $damageType = 'scratch';

    public ?string $damageNote = null;

    /** @var TemporaryUploadedFile|null */
    public $damageShot = null;

    public int $compareIndex = 0;

    public string $signerName = '';

    public string $signature = '';

    public function mount(int|string $record): void
    {
        $inspection = $this->resolveRecord($record);
        assert($inspection instanceof Inspection);
        $this->record = $inspection;
        abort_unless(InspectionResource::canView($inspection), 403);

        if ($inspection->isCompleted()) {
            $this->redirect(InspectionResource::getUrl('view', ['record' => $inspection]));

            return;
        }
        if ($inspection->status !== InspectionStatus::InProgress) {
            try {
                $this->record = app(StartInspection::class)->run($inspection->reservation, $inspection->type, $this->staff());
            } catch (ValidationException $e) {
                $message = (string) collect($e->errors())->flatten()->first();
                Notification::make()->danger()->title($message)->send();
                $this->redirect($message === StartInspection::NO_PICKUP
                    ? ReservationResource::getUrl('view', ['record' => $inspection->reservation_id])
                    : InspectionResource::getUrl());

                return;
            }
        }

        $i = $this->record;
        $this->step = max(1, min(Inspection::STEPS, $i->current_step));
        $this->odometer = $i->odometer !== null ? (string) $i->odometer : null;
        $this->fuel = $i->fuel_eighths;
        $this->allGood = $i->all_good;
        $this->signerName = (string) $i->reservation->customer?->fullName();
        $this->compareIndex = $this->firstUncompared();
    }

    public function getTitle(): string
    {
        return $this->record->type->label().' inspection · '.$this->record->reservation->number;
    }

    // ── Step 1: photos ───────────────────────────────────────────

    public function updatedShot(): void
    {
        $this->resetErrorBag();
        $angle = PhotoAngle::tryFrom((string) $this->shotAngle) ?? $this->nextAngle();
        if ($angle === null || ! $this->shot instanceof TemporaryUploadedFile) {
            return;
        }
        $this->validate(['shot' => ['image', 'max:15360']], ['shot.image' => 'That was not a photo. Please take it again.']);
        app(RecordInspectionStep::class)->addPhoto($this->fresh(), $angle, (string) $this->shot->get());
        $this->shot = null;
        $this->shotAngle = null;
    }

    public function photosDone(): void
    {
        $this->resetErrorBag();
        app(RecordInspectionStep::class)->photosDone($this->fresh());
        $this->step = 2;
    }

    // ── Step 2: miles and fuel ───────────────────────────────────

    public function setFuel(int $eighths): void
    {
        $this->fuel = max(0, min(8, $eighths));
    }

    public function milesDone(): void
    {
        $this->resetErrorBag();
        app(RecordInspectionStep::class)->milesAndFuel($this->fresh(), str_replace([',', ' '], '', (string) $this->odometer), $this->fuel);
        $this->step = 3;
    }

    // ── Step 3: quick check ──────────────────────────────────────

    public function chooseAllGood(bool $good): void
    {
        $this->resetErrorBag();
        $this->allGood = $good;
    }

    public function setIssue(string $key, ?string $result): void
    {
        abort_unless(array_key_exists($key, InspectionChecklist::CHECKS + InspectionChecklist::CONDITIONS), 422);
        $this->issues[$key]['result'] = $result;
    }

    public function checksDone(): void
    {
        $this->resetErrorBag();
        if ($this->allGood === null) {
            throw ValidationException::withMessages(['checks' => 'Tap “Yes, all good” or “Something is wrong”.']);
        }
        $issues = collect($this->issues)->map(fn (array $i) => [
            'result' => $i['result'] ?? null,
            'remarks' => filled($i['remarks'] ?? null) ? (string) $i['remarks'] : null,
            'cost_cents' => is_numeric($i['cost'] ?? null) ? (int) round(((float) $i['cost']) * 100) : 0,
        ])->all();
        app(RecordInspectionStep::class)->checks($this->fresh(), $this->allGood, $issues);
        $this->step = 4;
    }

    // ── Step 4: damage (pickup) / compare with pickup (return) ──

    public function placeDamage(float $x, float $y): void
    {
        $this->damageX = round(max(0, min(100, $x)), 2);
        $this->damageY = round(max(0, min(100, $y)), 2);
        $this->addingDamage = true;
    }

    public function saveDamage(): void
    {
        $this->resetErrorBag();
        if ($this->damageX === null || $this->damageY === null) {
            throw ValidationException::withMessages(['damage' => 'Tap the car where the damage is.']);
        }
        $bytes = null;
        if ($this->damageShot instanceof TemporaryUploadedFile) {
            $this->validate(['damageShot' => ['image', 'max:15360']]);
            $bytes = (string) $this->damageShot->get();
        }
        app(RecordInspectionStep::class)->addDamage($this->fresh(), self::viewFor($this->damageX, $this->damageY), $this->damageX, $this->damageY, $this->damageType, $this->damageNote, $bytes);
        $this->reset('addingDamage', 'damageX', 'damageY', 'damageNote', 'damageShot');
        $this->damageType = 'scratch';
    }

    public function cancelDamage(): void
    {
        $this->reset('addingDamage', 'damageX', 'damageY', 'damageNote', 'damageShot');
    }

    public function removeDamage(int $id): void
    {
        $damage = InspectionDamage::query()->findOrFail($id);
        app(RecordInspectionStep::class)->removeDamage($this->fresh(), $damage);
    }

    public function compare(string $result): void
    {
        $this->resetErrorBag();
        $angle = PhotoAngle::required()[$this->compareIndex] ?? null;
        abort_if($angle === null, 422);
        app(RecordInspectionStep::class)->compare($this->fresh(), $angle, $result);
        if ($result === 'same') {
            $this->nextPhoto();
        } else {
            $this->addingDamage = true;
        }
    }

    public function nextPhoto(): void
    {
        $this->compareIndex = min(count(PhotoAngle::required()) - 1, $this->compareIndex + 1);
    }

    public function previousPhoto(): void
    {
        $this->compareIndex = max(0, $this->compareIndex - 1);
    }

    public function damageDone(bool $noNewDamage = true): void
    {
        $this->resetErrorBag();
        app(RecordInspectionStep::class)->damageDone($this->fresh(), $noNewDamage);
        $this->step = 5;
    }

    // ── Step 5: sign ─────────────────────────────────────────────

    public function finish(): void
    {
        $this->resetErrorBag();
        app(CompleteInspection::class)->run($this->fresh(), $this->signerName, $this->signature, $this->staff(), request()->ip(), request()->userAgent());
        $this->finished = true;
    }

    public function back(): void
    {
        $this->resetErrorBag();
        $this->addingDamage = false;
        if ($this->step === 4 && $this->record->isReturn() && $this->compareIndex > 0) {
            $this->previousPhoto();

            return;
        }
        $this->step = max(1, $this->step - 1);
    }

    // ── View data ────────────────────────────────────────────────

    public function fresh(): Inspection
    {
        return $this->record = $this->record->refresh()->load(['reservation.customer', 'vehicle', 'photos', 'damages.photos', 'results']);
    }

    public function nextAngle(): ?PhotoAngle
    {
        foreach (PhotoAngle::required() as $angle) {
            if ($this->record->photoFor($angle) === null) {
                return $angle;
            }
        }

        return null;
    }

    public function photoUrl(?InspectionPhoto $photo): ?string
    {
        return $photo ? app(InspectionPhotos::class)->url($photo) : null;
    }

    public function pickup(): ?Inspection
    {
        return $this->record->isReturn() ? $this->record->reservation->inspection(InspectionType::Pickup)?->load('photos') : null;
    }

    /**
     * Damage already on record for this car (earlier inspections): "Already noted".
     *
     * @return Collection<int, InspectionDamage>
     */
    public function knownDamage(): Collection
    {
        if ($this->record->vehicle_id === null) {
            return collect();
        }

        return InspectionDamage::query()
            ->whereHas('inspection', fn ($q) => $q->where('vehicle_id', $this->record->vehicle_id)->where('status', InspectionStatus::Completed)->where('id', '!=', $this->record->id))
            ->with('inspection')->latest('id')->limit(12)->get();
    }

    /** @return Collection<int, InspectionItem> */
    public function items(string $group): Collection
    {
        InspectionChecklist::ensure();

        return InspectionItem::query()->where('group', $group)->where('is_active', true)->orderBy('sort')->get();
    }

    /** @return array<string, string> */
    public function damageTypes(): array
    {
        return DamageType::options();
    }

    public function reportUrl(): ?string
    {
        $document = $this->record->refresh()->document;

        return $document ? DocumentController::url($document) : null;
    }

    /** Where on the top-down diagram: front and rear ends, driver (left) and passenger (right) sides. */
    public static function viewFor(float $x, float $y): string
    {
        return match (true) {
            $x >= 82 => 'front',
            $x <= 18 => 'rear',
            $y <= 34 => 'left',
            $y >= 66 => 'right',
            default => 'top',
        };
    }

    private function firstUncompared(): int
    {
        foreach (PhotoAngle::required() as $i => $angle) {
            if ($this->record->photoFor($angle)?->compare_result === null) {
                return $i;
            }
        }

        return count(PhotoAngle::required()) - 1;
    }

    private function staff(): User
    {
        $user = auth()->user();
        assert($user instanceof User);

        return $user;
    }
}
