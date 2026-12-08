<?php

namespace App\Filament\Pages\Settings;

use App\Domain\Settings\Managed\OpeningHours;
use App\Domain\Settings\Policy;
use App\Enums\StaffPermission;
use App\Models\BusinessHour;
use App\Models\Closure as ClosureDay;
use BackedEnum;
use Closure;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Enums\Size;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\DB;
use UnitEnum;

/**
 * Pickup and return hours (Policy 20) and closure days. Starts empty: nothing is invented.
 *
 * @property-read Schema $form
 */
class BusinessHours extends Page
{
    protected string $view = 'filament.pages.settings.business-hours';

    protected static ?string $slug = 'settings/hours';

    protected static ?string $title = 'Business hours';

    protected static string|UnitEnum|null $navigationGroup = 'Finance & system';

    protected static ?string $navigationParentItem = 'Settings';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedClock;

    protected static ?int $navigationSort = 93;

    /** @var array<string, mixed> */
    public ?array $data = [];

    /** Monday first, the way people read a week. */
    private const ORDER = [1, 2, 3, 4, 5, 6, 0];

    public static function canAccess(): bool
    {
        return (bool) auth()->user()?->can(StaffPermission::EditBusinessRules->value);
    }

    public function getSubheading(): string
    {
        return 'When customers can pick up and return cars. Shown on the booking site and the agreement.';
    }

    /** @return array<string, string> */
    public function getBreadcrumbs(): array
    {
        return [BusinessRules::getUrl() => 'Settings', '' => 'Business hours'];
    }

    public function mount(): void
    {
        $hours = BusinessHour::all()->keyBy('weekday');
        $days = [];
        foreach (self::ORDER as $d) {
            $h = $hours->get($d);
            $days[$d] = ['is_closed' => $h !== null && $h->is_closed, 'opens_at' => $h?->opens_at, 'closes_at' => $h?->closes_at];
        }
        $this->form->fill(['days' => $days]);
    }

    public function form(Schema $schema): Schema
    {
        $time = fn (string $name, string $label) => TextInput::make($name)->label($label)->type('time')
            ->rule('nullable')->rule('date_format:H:i')
            ->requiredIf(fn (Get $get) => ! $get('is_closed'), true)
            ->hidden(fn (Get $get) => (bool) $get('is_closed'));

        $rows = [];
        foreach (self::ORDER as $d) {
            $rows[] = Grid::make(4)->statePath((string) $d)->schema([
                Text::make(OpeningHours::DAYS[$d])->extraAttributes(['class' => 'crr-day-label']),
                Toggle::make('is_closed')->label('Closed all day')->live()->inline(false),
                $time('opens_at', 'Opens'),
                $time('closes_at', 'Closes')->rule(fn (Get $get): Closure => function (string $attribute, mixed $value, Closure $fail) use ($get) {
                    if ($value && $get('opens_at') && $value <= $get('opens_at')) {
                        $fail('Closing time must be after opening time.');
                    }
                }),
            ]);
        }

        return $schema->statePath('data')->components([Grid::make(1)->statePath('days')->schema($rows)]);
    }

    public function saveAction(): Action
    {
        return Action::make('save')
            ->label('Save hours')
            ->size(Size::Large)
            ->extraAttributes(['class' => 'crr-btn crr-btn--primary'])
            ->action(fn () => $this->save());
    }

    public function save(): void
    {
        $days = $this->form->getState()['days'];

        DB::transaction(function () use ($days) {
            foreach ($days as $weekday => $day) {
                $closed = (bool) ($day['is_closed'] ?? false);
                BusinessHour::updateOrCreate(['weekday' => (int) $weekday], [
                    'is_closed' => $closed,
                    'opens_at' => $closed ? null : ($day['opens_at'] ?? null),
                    'closes_at' => $closed ? null : ($day['closes_at'] ?? null),
                ]);
            }
        });

        Notification::make()->title('Hours saved. The owner will be asked to approve them.')->success()->send();
    }

    public function addClosureAction(): Action
    {
        return Action::make('addClosure')
            ->label('Add closed day')
            ->icon(Heroicon::OutlinedPlus)
            ->link()
            ->schema([
                DatePicker::make('date')->required()->native(false)->minDate(today())->unique(ClosureDay::class, 'date'),
                TextInput::make('reason')->required()->maxLength(80)->placeholder('Christmas Day'),
            ])
            ->action(function (array $data) {
                ClosureDay::create($data);
                Notification::make()->title('Closed day added.')->success()->send();
            });
    }

    public function removeClosureAction(): Action
    {
        return Action::make('removeClosure')
            ->label('Remove')
            ->icon(Heroicon::OutlinedTrash)
            ->iconButton()
            ->color('danger')
            ->requiresConfirmation()
            ->action(fn (array $arguments) => ClosureDay::whereKey($arguments['closure'])->delete());
    }

    protected function getHeaderActions(): array
    {
        return [$this->saveAction()];
    }

    /** @return array<string, mixed> */
    protected function getViewData(): array
    {
        $policy = app(Policy::class);

        return [
            'status' => $policy->ruleStatus(20),
            'afterHours' => $policy->value('trip.after_hours_returns'),
            'closures' => ClosureDay::where('date', '>=', today()->subMonth())->orderBy('date')->get(),
            'ruleUrl' => RuleSetup::getUrl(['rule' => 20]),
        ];
    }
}
