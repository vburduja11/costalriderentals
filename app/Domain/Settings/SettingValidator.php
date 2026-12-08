<?php

namespace App\Domain\Settings;

use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Checks and normalises setting values by their type. */
final class SettingValidator
{
    /**
     * @param  array<string, mixed>  $values  setting key => value
     * @param  list<string>  $allowedKeys
     * @return array<string, mixed> normalised values
     *
     * @throws ValidationException
     */
    public function validate(array $values, array $allowedKeys): array
    {
        $unknown = array_values(array_diff(array_keys($values), $allowedKeys));
        if ($unknown !== []) {
            throw ValidationException::withMessages(
                array_fill_keys($unknown, 'This setting does not belong here.'),
            );
        }

        $rules = [];
        $attributes = [];
        foreach (array_keys($values) as $key) {
            $definition = PolicyCatalog::setting($key);
            $attributes[$key] = strtolower($definition->label);
            foreach ($this->rulesFor($definition) as $ruleKey => $rule) {
                $rules[$key.$ruleKey] = $rule;
            }
        }

        $validator = Validator::make(Arr::undot($values), $rules, [], $attributes);

        if ($validator->fails()) {
            // Report item errors (e.g. "money.payment_options.1") under the setting's own key.
            $messages = [];
            foreach ($validator->errors()->messages() as $field => $fieldMessages) {
                $key = collect(array_keys($values))->first(fn (string $k) => $field === $k || str_starts_with($field, $k.'.')) ?? $field;
                $messages[$key] = array_merge($messages[$key] ?? [], $fieldMessages);
            }

            throw ValidationException::withMessages($messages);
        }

        return collect($values)
            ->map(fn (mixed $value, string $key) => $this->normalise(PolicyCatalog::setting($key), $value))
            ->all();
    }

    /** @return array<string, list<mixed>> suffix => rules */
    private function rulesFor(SettingDefinition $d): array
    {
        $max = $d->max !== null ? ["max:{$d->max}"] : [];

        return match ($d->type) {
            SettingType::Integer, SettingType::Duration => ['' => ['nullable', 'integer', 'min:0', ...$max]],
            SettingType::Money => ['' => ['nullable', 'integer', 'min:0', 'max:100000000']],
            SettingType::Percent => ['' => ['nullable', 'integer', 'between:0,100']],
            SettingType::Boolean => ['' => ['nullable', 'boolean']],
            SettingType::Choice => ['' => ['nullable', 'string', Rule::in(array_keys($d->options))]],
            SettingType::MultiChoice => [
                '' => ['nullable', 'array'],
                '.*' => ['string', Rule::in(array_keys($d->options))],
            ],
            SettingType::Text => ['' => ['nullable', 'string', 'max:5000']],
            SettingType::ManagedElsewhere => ['' => ['prohibited']],
        };
    }

    private function normalise(SettingDefinition $d, mixed $value): mixed
    {
        if ($value === null || $value === '' || $value === []) {
            return null;
        }

        return match ($d->type) {
            SettingType::Integer, SettingType::Duration, SettingType::Money, SettingType::Percent => (int) $value,
            SettingType::Boolean => filter_var($value, FILTER_VALIDATE_BOOLEAN),
            SettingType::MultiChoice => array_values(array_unique((array) $value)),
            SettingType::Text => trim((string) $value),
            default => $value,
        };
    }
}
