<?php

namespace App\Mail;

use App\Domain\Settings\Policy;
use App\Domain\Settings\PolicyCatalog;
use App\Domain\Settings\RuleGroup;
use App\Filament\Pages\Settings\BusinessRules;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/** "Send list to owner": every business rule with where it stands. */
class BusinessRulesList extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    public function envelope(): Envelope
    {
        $policy = app(Policy::class);

        return new Envelope(
            subject: sprintf('Business rules: %d of %d set', $policy->approvedRuleCount(), count(PolicyCatalog::rules())),
        );
    }

    public function content(): Content
    {
        $policy = app(Policy::class);

        return new Content(
            markdown: 'mail.business-rules-list',
            with: [
                'groups' => collect(RuleGroup::ruleGroups())->map(fn (RuleGroup $group) => [
                    'label' => $group->label(),
                    'rules' => collect(PolicyCatalog::rules())
                        ->filter(fn ($r) => $r->group === $group)
                        ->map(fn ($r) => [
                            'number' => $r->number,
                            'title' => $r->title,
                            'question' => $r->question,
                            'status' => $policy->ruleStatus($r->number)->label(),
                        ])->values(),
                ]),
                'url' => BusinessRules::getUrl(panel: 'admin'),
            ],
        );
    }
}
