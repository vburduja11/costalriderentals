<?php

namespace App\Domain\Settings;

/** One of the 27 business rules the owner must decide (admin page 9). */
final readonly class RuleDefinition
{
    /**
     * @param  list<SettingDefinition>  $settings
     */
    public function __construct(
        public int $number,
        public RuleGroup $group,
        public string $title,
        public string $hint,
        public string $question,
        public string $showsOn,
        public array $settings,
        public ?string $paperHint = null,
        public SettingStatus $initialStatus = SettingStatus::NeedsClientApproval,
        public ?string $managedOn = null,
    ) {}

    /** @return list<string> */
    public function keys(): array
    {
        return array_map(fn (SettingDefinition $s) => $s->key, $this->settings);
    }
}
