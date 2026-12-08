<?php

namespace App\Domain\Settings;

/**
 * One stored setting: its key, type and starting state. Values and approvals
 * live in the `settings` table; this describes what may go there.
 */
final readonly class SettingDefinition
{
    /**
     * @param  array<string, string>  $options  value => plain-words label (Choice / MultiChoice)
     * @param  array<int, string|null>  $suggestions  quick-pick number => caption, shown as big cards (Integer / Duration)
     * @param  array<string, mixed>  $requiredWhen  only needed for approval when another key has this value
     * @param  array<string, string>  $summaries  value => short text for the "Decided: …" label
     * @param  class-string<Managed\ManagedSetting>|null  $managedBy  for ManagedElsewhere: the screen that holds the values
     */
    public function __construct(
        public string $key,
        public RuleGroup $group,
        public string $label,
        public SettingType $type,
        public ?int $policyNumber = null,
        public array $options = [],
        public array $suggestions = [],
        public ?string $unit = null,
        public ?string $help = null,
        public mixed $initialValue = null,
        public SettingStatus $initialStatus = SettingStatus::NeedsClientApproval,
        public ?int $max = null,
        public bool $optional = false,
        public array $requiredWhen = [],
        public array $summaries = [],
        public ?string $managedBy = null,
    ) {}

    public function managed(): ?Managed\ManagedSetting
    {
        return $this->managedBy === null ? null : app($this->managedBy);
    }

    public function optionLabel(mixed $value): ?string
    {
        return is_string($value) ? ($this->options[$value] ?? null) : null;
    }

    /** Short plain words for a stored value, e.g. "21 years", "$12.50", "our staff". */
    public function summarise(mixed $value): string
    {
        if ($value === null) {
            return 'not set';
        }

        if ((is_string($value) || is_int($value)) && isset($this->summaries[(string) $value])) {
            return $this->summaries[(string) $value];
        }

        return match ($this->type) {
            SettingType::Money => '$'.number_format(((int) $value) / 100, 2),
            SettingType::Percent => $value.'%',
            SettingType::Integer, SettingType::Duration => trim($value.' '.($this->unit ?? '')),
            SettingType::Boolean => $value ? 'yes' : 'no',
            SettingType::Choice => mb_lcfirst($this->optionLabel($value) ?? (string) $value),
            SettingType::MultiChoice => implode(', ', array_map(fn ($v) => $this->options[$v] ?? $v, (array) $value)),
            SettingType::Text => 'set',
            SettingType::ManagedElsewhere => 'set elsewhere',
        };
    }
}
