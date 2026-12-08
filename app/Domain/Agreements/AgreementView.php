<?php

namespace App\Domain\Agreements;

use App\Domain\Settings\SettingStatus;
use App\Models\Agreement;

/**
 * What an agreement shows: the frozen snapshot once signed, otherwise today's data,
 * built fresh each time so staff see changes before the renter signs.
 */
final class AgreementView
{
    public function __construct(private AgreementSnapshot $snapshot) {}

    /** @return array<string, mixed> */
    public function data(Agreement $agreement): array
    {
        return $agreement->isSigned() || $agreement->data_snapshot !== null
            ? (array) $agreement->data_snapshot
            : $this->snapshot->build($agreement->reservation, $agreement->version);
    }

    /** @return array{terms: list<array{number: int, title: string, summary: string, body: string, pending: bool}>, acknowledgements: list<array{key: string, text: string}>, florida_note: string, law_enforcement_notice: string, estimate_note: string, consent_text: string} */
    public function terms(Agreement $agreement): array
    {
        return $agreement->terms_snapshot !== null
            ? json_decode($agreement->terms_snapshot, true, flags: JSON_THROW_ON_ERROR)
            : $agreement->template->body;
    }

    /**
     * Rules this agreement prints that the owner has not approved yet (by number).
     *
     * @param  array<string, mixed>  $data
     * @return list<int>
     */
    public static function pendingRules(array $data): array
    {
        $rules = [];
        $walk = function (mixed $node) use (&$walk, &$rules): void {
            if (! is_array($node)) {
                return;
            }
            if (isset($node['policy'], $node['status']) && ! SettingStatus::from($node['status'])->isApproved()) {
                $rules[] = (int) $node['policy'];
            }
            foreach ($node as $child) {
                $walk($child);
            }
        };
        $walk($data);
        $rules = array_values(array_unique($rules));
        sort($rules);

        return $rules;
    }
}
