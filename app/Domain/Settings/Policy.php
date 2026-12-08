<?php

namespace App\Domain\Settings;

use App\Models\Setting;
use Illuminate\Support\Facades\Cache;
use InvalidArgumentException;

/**
 * The one way code reads business settings (spec I3). Cached; the cache is
 * cleared whenever a setting is saved.
 *
 * value() returns the stored value even when it is not approved yet, so the
 * app keeps working during setup; screens show the purple label from status().
 */
class Policy
{
    private const CACHE_KEY = 'settings.snapshot';

    public function value(string $key): mixed
    {
        return $this->row($key)['value'];
    }

    public function status(string $key): SettingStatus
    {
        return SettingStatus::from($this->row($key)['status']);
    }

    public function isApproved(string $key): bool
    {
        return $this->status($key)->isApproved();
    }

    /** The approved value, or null while the owner has not approved it. */
    public function approvedValue(string $key): mixed
    {
        return $this->isApproved($key) ? $this->value($key) : null;
    }

    /** A rule is approved only when every one of its settings is. */
    public function ruleStatus(int $number): SettingStatus
    {
        foreach (PolicyCatalog::rule($number)->keys() as $key) {
            $status = $this->status($key);
            if (! $status->isApproved()) {
                return $status;
            }
        }

        return SettingStatus::Approved;
    }

    public function isRuleApproved(int $number): bool
    {
        return $this->ruleStatus($number)->isApproved();
    }

    public function approvedRuleCount(?RuleGroup $group = null): int
    {
        return collect(PolicyCatalog::rules())
            ->filter(fn (RuleDefinition $rule) => $group === null || $rule->group === $group)
            ->filter(fn (RuleDefinition $rule) => $this->isRuleApproved($rule->number))
            ->count();
    }

    public static function flush(): void
    {
        Cache::forget(self::CACHE_KEY);
    }

    /** @return array{value: mixed, status: string} */
    private function row(string $key): array
    {
        $snapshot = $this->snapshot();

        if (array_key_exists($key, $snapshot)) {
            return $snapshot[$key];
        }

        // Known but not seeded yet: use its starting value and label. Unknown keys are a bug.
        try {
            $definition = PolicyCatalog::setting($key);
        } catch (InvalidArgumentException) {
            throw new InvalidArgumentException("Unknown setting [{$key}]. Add it to PolicyCatalog first.");
        }

        return ['value' => $definition->initialValue, 'status' => $definition->initialStatus->value];
    }

    /** @return array<string, array{value: mixed, status: string}> */
    private function snapshot(): array
    {
        /** @var array<string, array{value: mixed, status: string}> */
        return Cache::rememberForever(self::CACHE_KEY, fn () => Setting::query()
            ->get(['key', 'value', 'status'])
            ->mapWithKeys(fn (Setting $s) => [$s->key => ['value' => $s->value, 'status' => $s->status->value]])
            ->all());
    }
}
