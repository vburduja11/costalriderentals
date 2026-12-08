<?php

namespace App\Filament\Pages\Settings;

use App\Domain\Settings\Actions\ApproveRule;
use App\Domain\Settings\Actions\UpdateRule;
use App\Domain\Settings\Policy;
use App\Domain\Settings\PolicyCatalog;
use App\Domain\Settings\RuleDefinition;
use App\Domain\Settings\RuleGroup;
use App\Domain\Settings\SettingDefinition;
use App\Domain\Settings\SettingType;
use App\Enums\StaffPermission;
use App\Models\User;
use Filament\Actions\Action;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\Field;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\ViewField;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Schema;
use Filament\Support\Enums\Size;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\View\View;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Url;

/**
 * Figma "Settings — Rule setup, one at a time": one big question per screen,
 * Skip for now / Save and next. The owner can also approve.
 *
 * @property-read Schema $form
 */
class RuleSetup extends Page
{
    protected string $view = 'filament.pages.settings.rule-setup';

    protected static ?string $slug = 'settings/setup';

    protected static ?string $title = 'Set up your rules';

    protected static bool $shouldRegisterNavigation = false;

    #[Url]
    public int $rule = 1;

    /** @var array<string, mixed> */
    public ?array $data = [];

    public static function canAccess(): bool
    {
        return (bool) auth()->user()?->can(StaffPermission::EditBusinessRules->value);
    }

    public function mount(): void
    {
        $this->rule = max(1, min($this->rule, count(PolicyCatalog::rules())));
        $this->fillForRule();
    }

    public function getHeader(): ?View
    {
        return view('filament.pages.settings.rule-setup-header', [
            'number' => $this->rule,
            'total' => count(PolicyCatalog::rules()),
            'listUrl' => BusinessRules::getUrl(),
        ]);
    }

    public function form(Schema $schema): Schema
    {
        $rule = $this->definition();
        $single = count($rule->settings) === 1;

        return $schema
            ->statePath('data')
            ->components(array_values(array_filter(array_map(
                fn (SettingDefinition $d) => $this->field($d, hideLabel: $single),
                $rule->settings,
            ))));
    }

    public function saveAndNextAction(): Action
    {
        return Action::make('saveAndNext')
            ->label(fn () => $this->hasEditableSettings() ? 'Save and next' : 'Next')
            ->icon(Heroicon::OutlinedArrowRight)
            ->size(Size::Large)
            ->extraAttributes(['class' => 'crr-btn crr-btn--primary crr-btn--wide'])
            ->action(function () {
                if ($this->hasEditableSettings()) {
                    $this->save();
                    Notification::make()->title('Saved. The owner will be asked to approve it.')->success()->send();
                }
                $this->goToNext();
            });
    }

    public function approveAction(): Action
    {
        return Action::make('approve')
            ->label('Save and approve')
            ->icon(Heroicon::OutlinedCheck)
            ->size(Size::Large)
            ->extraAttributes(['class' => 'crr-btn crr-btn--approve'])
            ->visible(fn () => $this->user()->can(StaffPermission::ApproveBusinessRules->value))
            ->action(function () {
                if ($this->hasEditableSettings()) {
                    $this->save();
                }
                $this->withFormErrors(fn () => app(ApproveRule::class)->run($this->user(), $this->rule));
                Notification::make()->title('Rule approved.')->success()->send();
                $this->goToNext();
            });
    }

    public function skipAction(): Action
    {
        return Action::make('skip')
            ->label('Skip for now')
            ->link()
            ->size(Size::Large)
            ->extraAttributes(['class' => 'crr-btn--link'])
            ->action(fn () => $this->goToNext());
    }

    public function goToRule(int $number): void
    {
        $this->rule = max(1, min($number, count(PolicyCatalog::rules())));
        $this->fillForRule();
    }

    /** @return array<string, mixed> */
    protected function getViewData(): array
    {
        $policy = app(Policy::class);
        $rule = $this->definition();

        return [
            'definition' => $rule,
            'managed' => collect($rule->settings)->map(fn (SettingDefinition $d) => $d->managed())->filter()
                ->map(fn ($m) => ['screen' => $m->screen(), 'url' => $m->url(), 'summary' => $m->summary(), 'missing' => $m->missing()])->values(),
            'hasForm' => $this->hasEditableSettings(),
            'status' => $policy->ruleStatus($rule->number),
            'groups' => collect(RuleGroup::ruleGroups())->map(function (RuleGroup $group) use ($policy) {
                $rules = collect(PolicyCatalog::rules())->filter(fn (RuleDefinition $r) => $r->group === $group);

                return [
                    'group' => $group,
                    'set' => $policy->approvedRuleCount($group),
                    'count' => $rules->count(),
                    'first' => $rules->keys()->first(),
                ];
            }),
        ];
    }

    private function hasEditableSettings(): bool
    {
        foreach ($this->definition()->settings as $d) {
            if ($d->type->isEditableHere()) {
                return true;
            }
        }

        return false;
    }

    private function definition(): RuleDefinition
    {
        return PolicyCatalog::rule($this->rule);
    }

    private function user(): User
    {
        /** @var User */
        return auth()->user();
    }

    private function field(SettingDefinition $d, bool $hideLabel): ?Field
    {
        $field = match ($d->type) {
            SettingType::ManagedElsewhere => null,
            SettingType::Integer, SettingType::Duration => $d->suggestions !== []
                ? ViewField::make($d->key)->view('filament.forms.choice-cards')->viewData([
                    'cards' => collect($d->suggestions)->map(fn (?string $caption, int $value) => ['value' => $value, 'label' => (string) $value, 'caption' => $caption])->values()->all(),
                    'other' => true,
                    'unit' => $d->unit,
                ])
                : TextInput::make($d->key)->integer()->minValue(0)->maxValue($d->max)->suffix($d->unit),
            SettingType::Money => TextInput::make($d->key)
                ->prefix('$')
                ->inputMode('decimal')
                ->rule('regex:/^\d+(\.\d{1,2})?$/')
                ->validationMessages(['regex' => 'Enter an amount like 12 or 12.50.']),
            SettingType::Percent => TextInput::make($d->key)->integer()->minValue(0)->maxValue(100)->suffix('%'),
            SettingType::Boolean => ViewField::make($d->key)->view('filament.forms.choice-cards')->viewData([
                'cards' => [['value' => true, 'label' => 'Yes', 'caption' => null], ['value' => false, 'label' => 'No', 'caption' => null]],
                'other' => false,
                'unit' => null,
            ]),
            SettingType::Choice => ViewField::make($d->key)->view('filament.forms.choice-cards')->viewData([
                'cards' => collect($d->options)->map(fn (string $label, string $value) => ['value' => $value, 'label' => $label, 'caption' => null])->values()->all(),
                'other' => false,
                'unit' => null,
                'small' => true,
            ]),
            SettingType::MultiChoice => CheckboxList::make($d->key)->options($d->options)->columns(2)->bulkToggleable(),
            SettingType::Text => Textarea::make($d->key)->rows(4)->maxLength(5000),
        };

        return $field?->label($d->label)->hiddenLabel($hideLabel);
    }

    private function fillForRule(): void
    {
        $policy = app(Policy::class);
        $state = [];

        foreach ($this->definition()->settings as $d) {
            if (! $d->type->isEditableHere()) {
                continue;
            }
            $value = $policy->value($d->key);
            data_set($state, $d->key, $d->type === SettingType::Money && $value !== null
                ? number_format($value / 100, 2, '.', '')
                : $value);
        }

        $this->form->fill($state);
    }

    private function save(): void
    {
        $state = $this->form->getState();
        $values = [];

        foreach ($this->definition()->settings as $d) {
            if (! $d->type->isEditableHere()) {
                continue;
            }
            $value = data_get($state, $d->key);
            if ($d->type === SettingType::Money && $value !== null && $value !== '') {
                $value = (int) round(((float) $value) * 100);
            }
            $values[$d->key] = $value === '' ? null : $value;
        }

        $this->withFormErrors(fn () => app(UpdateRule::class)->run($this->user(), $this->rule, $values));
    }

    /** Show domain validation errors on the matching form fields. */
    private function withFormErrors(callable $callback): void
    {
        try {
            $callback();
        } catch (ValidationException $e) {
            throw ValidationException::withMessages(
                collect($e->errors())->mapWithKeys(fn (array $messages, string $key) => ["data.{$key}" => $messages])->all(),
            );
        }
    }

    private function goToNext(): void
    {
        if ($this->rule >= count(PolicyCatalog::rules())) {
            $this->redirect(BusinessRules::getUrl(), navigate: true);

            return;
        }

        $this->goToRule($this->rule + 1);
    }
}
