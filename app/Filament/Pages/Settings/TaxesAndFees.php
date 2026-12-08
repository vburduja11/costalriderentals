<?php

namespace App\Filament\Pages\Settings;

use App\Domain\Booking\LineKind;
use App\Domain\Settings\Actions\ApproveRule;
use App\Domain\Settings\Policy;
use App\Domain\Settings\PolicyCatalog;
use App\Enums\FeePer;
use App\Enums\StaffPermission;
use App\Filament\Forms\MoneyInput;
use App\Models\Fee;
use App\Models\TaxRate;
use App\Models\User;
use App\Support\Money;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Grid;
use Filament\Support\Enums\Size;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use UnitEnum;

/** Policy 13: Florida sales tax, county surtax and fixed surcharges. Starts empty. */
class TaxesAndFees extends Page
{
    protected string $view = 'filament.pages.settings.taxes-and-fees';

    protected static ?string $slug = 'settings/taxes';

    protected static ?string $title = 'Taxes and fees';

    protected static string|UnitEnum|null $navigationGroup = 'Finance & system';

    protected static ?string $navigationParentItem = 'Settings';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedReceiptPercent;

    protected static ?int $navigationSort = 94;

    public static function canAccess(): bool
    {
        return (bool) auth()->user()?->can(StaffPermission::ViewFleet->value);
    }

    public function getSubheading(): string
    {
        return 'Taxes and surcharges added to every booking, invoice and receipt. Confirm the rates with your accountant.';
    }

    /** @return array<string, string> */
    public function getBreadcrumbs(): array
    {
        return [BusinessRules::getUrl() => 'Settings', '' => 'Taxes and fees'];
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('approve')
                ->label('Approve taxes and fees')
                ->icon(Heroicon::OutlinedCheckBadge)
                ->size(Size::Large)
                ->extraAttributes(['class' => 'crr-btn crr-btn--secondary'])
                ->visible(fn () => $this->user()->can(StaffPermission::ApproveBusinessRules->value))
                ->requiresConfirmation()
                ->modalHeading('Approve taxes and fees?')
                ->modalDescription('Policy 13. Every new quote, invoice and receipt uses these rates.')
                ->action(function () {
                    try {
                        app(ApproveRule::class)->run($this->user(), 13);
                    } catch (ValidationException $e) {
                        Notification::make()->title('Not ready to approve')->body(implode(' ', $e->validator->errors()->all()))->danger()->send();

                        return;
                    }
                    Notification::make()->title('Taxes and fees approved.')->success()->send();
                }),
        ];
    }

    public function createTaxAction(): Action
    {
        return Action::make('createTax')
            ->label('Add tax')->icon(Heroicon::OutlinedPlus)->link()
            ->visible(fn () => $this->canEdit())
            ->modalHeading('Add a tax')
            ->schema($this->taxSchema())
            ->action(function (array $data) {
                TaxRate::create($this->taxAttributes($data));
                Notification::make()->title('Tax added. The owner will be asked to approve it.')->success()->send();
            });
    }

    public function editTaxAction(): Action
    {
        return Action::make('editTax')
            ->label('Edit')->icon(Heroicon::OutlinedPencil)->iconButton()
            ->visible(fn () => $this->canEdit())
            ->modalHeading('Edit tax')
            ->fillForm(function (array $arguments) {
                $tax = $this->tax($arguments['tax']);

                return ['name' => $tax->name, 'percent' => $tax->rate_bps / 100, 'applies_to' => $tax->applies_to ?? [], 'is_active' => $tax->is_active];
            })
            ->schema($this->taxSchema())
            ->action(function (array $data, array $arguments) {
                $this->tax($arguments['tax'])->update($this->taxAttributes($data));
                Notification::make()->title('Tax saved.')->success()->send();
            });
    }

    public function createFeeAction(): Action
    {
        return Action::make('createFee')
            ->label('Add fee')->icon(Heroicon::OutlinedPlus)->link()
            ->visible(fn () => $this->canEdit())
            ->modalHeading('Add a fee')
            ->schema($this->feeSchema())
            ->action(function (array $data) {
                Fee::create([...$data, 'key' => $this->uniqueKey((string) $data['label'])]);
                Notification::make()->title('Fee added. The owner will be asked to approve it.')->success()->send();
            });
    }

    public function editFeeAction(): Action
    {
        return Action::make('editFee')
            ->label('Edit')->icon(Heroicon::OutlinedPencil)->iconButton()
            ->visible(fn () => $this->canEdit())
            ->modalHeading('Edit fee')
            ->fillForm(fn (array $arguments) => $this->fee($arguments['fee'])->only(['label', 'amount_cents', 'per', 'taxable', 'is_active']))
            ->schema($this->feeSchema())
            ->action(function (array $data, array $arguments) {
                $this->fee($arguments['fee'])->update($data);
                Notification::make()->title('Fee saved.')->success()->send();
            });
    }

    /** @return array<string, mixed> */
    protected function getViewData(): array
    {
        $policy = app(Policy::class);

        return [
            'taxes' => TaxRate::orderBy('sort')->orderBy('id')->get(),
            'fees' => Fee::orderBy('sort')->orderBy('id')->get(),
            'status' => $policy->ruleStatus(13),
            'approved' => $policy->isRuleApproved(13),
            'paper' => PolicyCatalog::rule(13)->paperHint,
            'kinds' => LineKind::taxableOptions(),
            'money' => fn (int $cents) => Money::format($cents),
        ];
    }

    /** @return list<Component> */
    private function taxSchema(): array
    {
        return [Grid::make(2)->schema([
            TextInput::make('name')->required()->maxLength(80)->placeholder('Florida sales tax')->columnSpanFull(),
            TextInput::make('percent')->label('Rate')->numeric()->required()->minValue(0)->maxValue(30)->step(0.001)->suffix('%'),
            Toggle::make('is_active')->label('Active')->default(true)->inline(false),
            CheckboxList::make('applies_to')->label('Charged on')->options(LineKind::taxableOptions())->columns(2)
                ->helperText('Leave all unticked to tax every taxable line.')->columnSpanFull(),
        ])];
    }

    /** @return list<Component> */
    private function feeSchema(): array
    {
        return [Grid::make(2)->schema([
            TextInput::make('label')->label('Name on the bill')->required()->maxLength(80)->placeholder('Rental surcharge')->columnSpanFull(),
            MoneyInput::make('amount_cents')->label('Amount')->required(),
            Select::make('per')->label('Charged')->options(FeePer::options())->required()->native(false),
            Toggle::make('taxable')->label('Taxed'),
            Toggle::make('is_active')->label('Active')->default(true),
        ])];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function taxAttributes(array $data): array
    {
        $kinds = array_values(array_filter((array) ($data['applies_to'] ?? [])));

        return [
            'name' => $data['name'],
            'rate_bps' => (int) round(((float) $data['percent']) * 100),
            'applies_to' => $kinds === [] ? null : $kinds,
            'is_active' => (bool) ($data['is_active'] ?? true),
        ];
    }

    private function uniqueKey(string $label): string
    {
        $base = Str::slug($label, '_') ?: 'fee';
        $key = $base;
        for ($n = 2; Fee::where('key', $key)->exists(); $n++) {
            $key = "{$base}_{$n}";
        }

        return $key;
    }

    private function tax(mixed $id): TaxRate
    {
        return TaxRate::query()->whereKey($id)->firstOrFail();
    }

    private function fee(mixed $id): Fee
    {
        return Fee::query()->whereKey($id)->firstOrFail();
    }

    private function canEdit(): bool
    {
        return $this->user()->can(StaffPermission::EditBusinessRules->value);
    }

    private function user(): User
    {
        /** @var User */
        return auth()->user();
    }
}
