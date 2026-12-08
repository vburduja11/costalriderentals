<?php

namespace App\Filament\Pages\Settings;

use App\Domain\Settings\Actions\UpdateSetting;
use App\Domain\Settings\Policy;
use App\Domain\Settings\PolicyCatalog;
use App\Domain\Settings\SettingDefinition;
use App\Domain\Settings\SettingType;
use App\Enums\StaffPermission;
use App\Mail\TestEmail;
use App\Models\User;
use Filament\Actions\Action;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Enums\Size;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * The business name, address and contact details printed on agreements and receipts,
 * plus system switches that need the owner's approval.
 *
 * @property-read Schema $form
 */
class BusinessDetails extends Page
{
    protected string $view = 'filament.pages.settings.business-details';

    protected static ?string $slug = 'settings/business-details';

    protected static ?string $title = 'Business details';

    protected static bool $shouldRegisterNavigation = false;

    /** @var array<string, mixed> */
    public ?array $data = [];

    public static function canAccess(): bool
    {
        return (bool) auth()->user()?->can(StaffPermission::EditBusinessRules->value);
    }

    public function getSubheading(): string
    {
        return 'Printed on agreements, receipts and emails.';
    }

    /** @return array<string, string> */
    public function getBreadcrumbs(): array
    {
        return [BusinessRules::getUrl() => 'Settings', '' => 'Business details'];
    }

    public function mount(): void
    {
        $policy = app(Policy::class);
        $state = [];

        foreach ($this->definitions() as $d) {
            data_set($state, $d->key, $policy->value($d->key));
        }

        $this->form->fill($state);
    }

    public function form(Schema $schema): Schema
    {
        $policy = app(Policy::class);
        $field = fn (string $key) => TextInput::make($key)->label(PolicyCatalog::setting($key)->label);
        $system = PolicyCatalog::setting('system.counter_staff_can_refund');

        return $schema->statePath('data')->components([
            Section::make('On documents')
                ->description('The legal name and address appear on the rental agreement.')
                ->columns(2)
                ->schema([
                    $field('business.trading_name')->required()->maxLength(120),
                    $field('business.legal_name')->required()->maxLength(120),
                    $field('business.address_line')->required()->maxLength(160)->columnSpanFull(),
                    $field('business.city')->required()->maxLength(80),
                    $field('business.state')->required()->length(2),
                    $field('business.postal_code')->required()->regex('/^\d{5}(-\d{4})?$/')
                        ->validationAttribute('ZIP code')->validationMessages(['regex' => 'Enter a 5-digit ZIP code, like 32548.']),
                    $field('business.phone')->required()->tel()->maxLength(30),
                    $field('business.email')->email()->maxLength(160),
                    $field('business.seller_tax_id')->maxLength(40),
                ]),
            Section::make('Emails')
                ->description('Sent from your own mail server (MAIL_* settings in .env). Use "Send a test email" after changing them.')
                ->schema([
                    TextInput::make('system.pickup_reminder_hours')->label(PolicyCatalog::setting('system.pickup_reminder_hours')->label)
                        ->numeric()->minValue(1)->maxValue(168)->suffix('hours'),
                ]),
            Section::make('Staff permissions')
                ->description('Changing this asks the owner to approve it again.')
                ->schema([
                    Toggle::make($system->key)
                        ->label($system->label)
                        ->helperText('Status: '.$policy->status($system->key)->label()),
                ]),
        ]);
    }

    public function saveAction(): Action
    {
        return Action::make('save')
            ->label('Save details')
            ->size(Size::Large)
            ->extraAttributes(['class' => 'crr-btn crr-btn--primary'])
            ->action(fn () => $this->save());
    }

    /** Spec I7: "A test-send button in Settings › Email". Sent now (not queued) so a bad mail setting shows here. */
    public function testEmailAction(): Action
    {
        return Action::make('testEmail')
            ->label('Send a test email')
            ->icon('heroicon-o-paper-airplane')
            ->color('gray')
            ->schema([TextInput::make('to')->label('Send to')->email()->required()->default(fn () => auth()->user()?->email)])
            ->action(function (array $data, Action $action) {
                try {
                    Mail::to($data['to'])->send(new TestEmail);
                } catch (Throwable $e) {
                    Notification::make()->title('The mail server did not accept the email')->body(mb_substr($e->getMessage(), 0, 300))->danger()->send();
                    $action->halt();

                    return;
                }
                Notification::make()->title('Test email sent to '.$data['to'])->body('Check the inbox (and spam folder).')->success()->send();
            });
    }

    public function save(): void
    {
        $state = $this->form->getState();
        /** @var User $user */
        $user = auth()->user();
        $policy = app(Policy::class);

        try {
            foreach ($this->definitions() as $d) {
                $value = data_get($state, $d->key);
                $value = $value === '' ? null : $value;

                if ($value !== $policy->value($d->key) || ($d->type === SettingType::Boolean && $policy->value($d->key) === null && $value === false)) {
                    app(UpdateSetting::class)->run($user, $d->key, $value);
                }
            }
        } catch (ValidationException $e) {
            throw ValidationException::withMessages(
                collect($e->errors())->mapWithKeys(fn (array $m, string $k) => ["data.{$k}" => $m])->all(),
            );
        }

        Notification::make()->title('Business details saved.')->success()->send();
    }

    /** @return list<SettingDefinition> */
    private function definitions(): array
    {
        return [...PolicyCatalog::businessSettings(), ...PolicyCatalog::systemSettings()];
    }
}
