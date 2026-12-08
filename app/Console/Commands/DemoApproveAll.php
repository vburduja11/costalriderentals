<?php

namespace App\Console\Commands;

use App\Domain\Agreements\DefaultTerms;
use App\Domain\Settings\Actions\ApproveRule;
use App\Domain\Settings\Policy;
use App\Domain\Settings\PolicyCatalog;
use App\Enums\StaffRole;
use App\Models\User;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Validation\ValidationException;

/**
 * For a demo to the owner: approves every business rule and the agreement terms as the owner,
 * so the whole site works end to end. It goes through the same check as the owner's Approve
 * button, so a rule without answers stays open and is listed. Never runs in production: there
 * the owner approves each rule in Settings.
 */
#[Signature('demo:approve-all {--owner= : Email of the owner login to approve as (default: the first owner)}')]
#[Description('Demo only: approve every business rule and the agreement terms as the owner')]
class DemoApproveAll extends Command
{
    public function handle(ApproveRule $approve): int
    {
        if (app()->isProduction()) {
            $this->error('demo:approve-all never runs in production. The owner approves each rule in Settings.');

            return self::FAILURE;
        }

        $email = $this->option('owner');
        $owner = User::role(StaffRole::Owner->value)
            ->when(is_string($email) && $email !== '', fn ($q) => $q->where('email', $email))
            ->orderBy('id')->first();
        if ($owner === null) {
            $this->error('No owner login found. Create one with: php artisan staff:create --role=owner');

            return self::FAILURE;
        }

        $open = [];
        foreach (PolicyCatalog::rules() as $number => $rule) {
            try {
                $approve->run($owner, $number);
            } catch (ValidationException $e) {
                $open[] = [$number, $rule->title, implode(' ', $e->validator->errors()->all())];
            }
        }
        Policy::flush();

        $template = DefaultTerms::ensureActive();
        if (! $template->isApproved()) {
            $template->forceFill(['approved_by' => $owner->id, 'approved_at' => now(), 'effective_from' => $template->effective_from ?? now()])->save();
        }

        $this->info(sprintf('Approved %d of %d business rules and agreement terms version %s as %s.',
            count(PolicyCatalog::rules()) - count($open), count(PolicyCatalog::rules()), $template->version, $owner->name));
        if ($open !== []) {
            $this->warn('Still open (no answer yet):');
            $this->table(['Rule', 'Title', 'Missing'], $open);
        }

        return self::SUCCESS;
    }
}
