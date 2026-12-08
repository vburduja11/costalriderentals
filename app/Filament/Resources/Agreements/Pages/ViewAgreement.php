<?php

namespace App\Filament\Resources\Agreements\Pages;

use App\Domain\Agreements\Actions\CountersignAgreement;
use App\Domain\Agreements\Actions\VoidAgreement;
use App\Domain\Agreements\AgreementPdf;
use App\Domain\Agreements\AgreementView;
use App\Domain\Documents\DocumentNotReady;
use App\Domain\Documents\DocumentStore;
use App\Domain\Settings\Policy;
use App\Domain\Settings\SettingStatus;
use App\Enums\SignatureRole;
use App\Enums\StaffPermission;
use App\Filament\Resources\Agreements\AgreementResource;
use App\Filament\Resources\Reservations\ReservationResource;
use App\Mail\AgreementCopy;
use App\Models\Agreement;
use App\Models\User;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Filament\Support\Enums\Size;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\Mail;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Figma "Agreements — Agreement detail" (170:7047): the document preview on the left,
 * where it stands and its history on the right.
 *
 * @property Agreement $record
 */
class ViewAgreement extends ViewRecord
{
    protected static string $resource = AgreementResource::class;

    protected string $view = 'filament.agreements.view-agreement';

    public function getTitle(): string
    {
        return 'Agreement · '.$this->record->reservation->customer?->fullName();
    }

    public function getSubheading(): string
    {
        return match (true) {
            $this->record->isSigned() => 'Signed '.$this->record->signed_at?->format('M j \a\t g:i A').'. The signed copy can not change.',
            default => 'Check the details with the renter, then have them sign on the iPad.',
        };
    }

    /** @return array<string, string> */
    public function getBreadcrumbs(): array
    {
        return [AgreementResource::getUrl() => 'Agreements', ReservationResource::getUrl('view', ['record' => $this->record->reservation]) => '#'.$this->record->reservation->number, '' => $this->record->number];
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('contract')
                ->label('Contract')->icon(Heroicon::OutlinedDocumentText)->size(Size::Large)
                ->extraAttributes(['class' => 'crr-btn crr-btn--secondary'])
                ->url(fn () => AgreementResource::getUrl('contract', ['record' => $this->record])),
            self::downloadAction(),
            Action::make('sign')
                ->label('Sign on iPad')->icon(Heroicon::OutlinedDeviceTablet)->size(Size::Large)
                ->extraAttributes(['class' => 'crr-btn crr-btn--primary'])
                ->visible(fn () => $this->record->isOpen())
                ->url(fn () => AgreementResource::getUrl('sign', ['record' => $this->record])),
            ActionGroup::make([
                Action::make('countersign')
                    ->label('Add my clerk signature')->icon(Heroicon::OutlinedPencilSquare)
                    ->visible(fn () => $this->record->isSigned() && $this->record->signature(SignatureRole::Staff) === null)
                    ->requiresConfirmation()
                    ->modalDescription('You sign as the rental clerk. Your name and the time are added to the agreement.')
                    ->action(function () {
                        app(CountersignAgreement::class)->run($this->record, $this->user(), request()->ip(), request()->userAgent());
                        Notification::make()->success()->title('Clerk signature added')->send();
                    }),
                Action::make('emailCopy')
                    ->label('Email copy to renter')->icon(Heroicon::OutlinedEnvelope)
                    ->visible(fn () => $this->record->document_id !== null && $this->record->reservation->customer?->email)
                    ->requiresConfirmation()
                    ->action(function () {
                        Mail::to((string) $this->record->reservation->customer?->email)->queue(new AgreementCopy($this->record->id));
                        activity()->performedOn($this->record)->causedBy($this->user())->log('emailed copy');
                        Notification::make()->success()->title('Copy sent to '.$this->record->reservation->customer?->email)->send();
                    }),
                Action::make('void')
                    ->label('Void and reissue')->icon(Heroicon::OutlinedNoSymbol)->color('danger')
                    ->visible(fn () => $this->user()->can(StaffPermission::VoidAgreements->value))
                    ->modalHeading('Void this agreement and make a new one?')
                    ->modalDescription('The signed copy and its signatures are kept for the record. The renter signs the new version.')
                    ->schema([Textarea::make('reason')->label('Why?')->required()->minLength(5)->rows(3)])
                    ->modalSubmitActionLabel('Void and reissue')
                    ->action(function (array $data) {
                        $next = app(VoidAgreement::class)->run($this->record, $this->user(), $data['reason']);
                        Notification::make()->success()->title("Voided. {$next->number} is ready to sign.")->send();
                        $this->redirect(AgreementResource::getUrl('view', ['record' => $next]));
                    }),
            ])->label('More')->icon(Heroicon::OutlinedEllipsisHorizontal)->button()->size(Size::Large)
                ->extraAttributes(['class' => 'crr-btn crr-btn--secondary']),
        ];
    }

    /** The "Send / Resend link by email" button in Where it stands. */
    public function resendLinkAction(): Action
    {
        return AgreementResource::sendAction('resendLink', 'Send link')->record($this->record)
            ->after(fn () => $this->record->refresh());
    }

    /** Signed: the stored PDF. Not signed yet: a draft built now. */
    public static function downloadAction(string $label = 'Download PDF'): Action
    {
        return Action::make('download')
            ->label($label)->icon(Heroicon::OutlinedArrowDownTray)->size(Size::Large)
            ->extraAttributes(['class' => 'crr-btn crr-btn--secondary'])
            ->action(function (Agreement $record): ?StreamedResponse {
                try {
                    $bytes = $record->document
                        ? app(DocumentStore::class)->read($record->document)
                        : app(AgreementPdf::class)->render($record);
                } catch (DocumentNotReady $e) {
                    Notification::make()->warning()->title('Not ready to print')->body($e->getMessage())->send();

                    return null;
                }

                return response()->streamDownload(fn () => print ($bytes), $record->number.($record->isSigned() ? '' : '-draft').'.pdf', ['Content-Type' => 'application/pdf']);
            });
    }

    /** @return array<string, mixed> */
    public function data(): array
    {
        return app(AgreementView::class)->data($this->record);
    }

    public function signingRuleStatus(): SettingStatus
    {
        return app(Policy::class)->ruleStatus(24);
    }

    public function ruleStatus(int $rule): SettingStatus
    {
        return app(Policy::class)->ruleStatus($rule);
    }

    /** @return list<array{icon: string, title: string, when: string}> newest first */
    public function history(): array
    {
        $a = $this->record;
        $first = $a->reservation->customer->first_name ?? 'the renter';
        $events = [['icon' => 'heroicon-o-document-text', 'title' => 'Agreement created', 'at' => $a->created_at, 'by' => $a->creator->name ?? ($a->version > 1 ? 'reissued' : 'from booking')]];
        if ($a->sent_at) {
            $events[] = ['icon' => 'heroicon-o-envelope', 'title' => 'Sent by email', 'at' => $a->sent_at, 'by' => $a->sender?->name];
        }
        if ($a->opened_at && ! ($a->isSigned() && $a->signed_at !== null && $a->opened_at->eq($a->signed_at))) {
            $events[] = ['icon' => 'heroicon-o-eye', 'title' => "Opened by {$first}", 'at' => $a->opened_at, 'by' => null];
        }
        foreach ($a->signatures->where('kind', 'full') as $s) {
            $events[] = ['icon' => 'heroicon-o-pencil-square', 'title' => $s->role === SignatureRole::Staff ? "Clerk signed · {$s->signer_name}" : "Signed by {$s->signer_name}", 'at' => $s->signed_at, 'by' => $s->channel->label()];
        }
        if ($a->voided_at) {
            $events[] = ['icon' => 'heroicon-o-no-symbol', 'title' => 'Voided', 'at' => $a->voided_at, 'by' => $a->void_reason];
        }
        usort($events, fn ($x, $y) => $y['at'] <=> $x['at']);

        return array_map(fn ($e) => [
            'icon' => $e['icon'], 'title' => $e['title'],
            'when' => $e['at']->tz((string) config('app.timezone'))->format('D, M j · g:i A').($e['by'] ? ' · '.$e['by'] : ''),
        ], $events);
    }

    private function user(): User
    {
        /** @var User */
        return auth()->user();
    }
}
