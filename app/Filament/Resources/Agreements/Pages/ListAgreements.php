<?php

namespace App\Filament\Resources\Agreements\Pages;

use App\Domain\Agreements\Actions\PrepareAgreement;
use App\Domain\Agreements\Actions\SendAgreementForSignature;
use App\Enums\AgreementStatus;
use App\Enums\ReservationStatus;
use App\Enums\SignatureChannel;
use App\Filament\Resources\Agreements\AgreementResource;
use App\Models\Agreement;
use App\Models\Reservation;
use App\Models\User;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Filament\Support\Enums\Size;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Builder;

/** Figma "Agreements — List" (170:6582). */
class ListAgreements extends ListRecords
{
    protected static string $resource = AgreementResource::class;

    protected static ?string $title = 'Rental agreements';

    public function getSubheading(): string
    {
        return 'Every renter signs before they get the keys. See who still needs to sign.';
    }

    /** @return array<string, string> */
    public function getBreadcrumbs(): array
    {
        return [AgreementResource::getUrl() => 'Agreements'];
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('sendForSignature')
                ->label('Send for signature')
                ->icon(Heroicon::OutlinedPaperAirplane)
                ->size(Size::Large)
                ->extraAttributes(['class' => 'crr-btn crr-btn--primary'])
                ->visible(fn () => AgreementResource::onlineAllowed())
                ->modalHeading('Send an agreement to sign online')
                ->modalDescription('The renter gets an email with a secure link. They read each section, initial it and sign.')
                ->schema([
                    Select::make('reservation')
                        ->label('Booking')
                        ->required()
                        ->searchable()
                        ->options(fn () => Reservation::query()
                            ->where('status', ReservationStatus::Confirmed)
                            ->whereDoesntHave('agreements', fn (Builder $q) => $q->whereIn('status', [AgreementStatus::Signed]))
                            ->with('customer')->orderBy('pickup_at')->limit(100)->get()
                            ->mapWithKeys(fn (Reservation $r) => [$r->id => "#{$r->number} · {$r->customer?->fullName()} · pickup {$r->pickup_at->format('M j g:i A')}"])),
                ])
                ->modalSubmitActionLabel('Send link')
                ->action(function (array $data) {
                    /** @var User $user */
                    $user = auth()->user();
                    $agreement = app(PrepareAgreement::class)->run(Reservation::query()->findOrFail((int) $data['reservation']), $user);
                    try {
                        app(SendAgreementForSignature::class)->run($agreement, $user);
                        Notification::make()->success()->title('Link sent to '.$agreement->reservation->customer?->email)->send();
                    } catch (\LogicException $e) {
                        Notification::make()->danger()->title($e->getMessage())->send();
                    }
                }),
        ];
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            View::make('filament.agreements.stats')->viewData(['tiles' => $this->tiles()]),
            $this->getTabsContentComponent(),
            EmbeddedTable::make(),
        ]);
    }

    /** @return list<array{value: int, title: string, sub: string, icon: string, tone: string}> */
    private function tiles(): array
    {
        $waiting = Agreement::query()->where('status', AgreementStatus::ReadyToSign)
            ->whereHas('reservation', fn (Builder $r) => $r->where('status', ReservationStatus::Confirmed)
                ->whereBetween('pickup_at', [now()->startOfDay(), now()->addDay()->endOfDay()]))->count();
        $week = Agreement::query()->where('status', AgreementStatus::Signed)->where('signed_at', '>=', now()->startOfWeek());

        return [
            ['value' => $waiting, 'title' => 'Waiting for signature', 'sub' => 'Pickups today and tomorrow', 'icon' => 'heroicon-o-pencil', 'tone' => 'gold'],
            ['value' => (clone $week)->count(), 'title' => 'Signed this week', 'sub' => 'All stored as PDF', 'icon' => 'heroicon-o-check-circle', 'tone' => 'green'],
            ['value' => (clone $week)->where('signed_channel', SignatureChannel::IpadCounter)->count(), 'title' => 'Signed at the counter', 'sub' => 'On the iPad this week', 'icon' => 'heroicon-o-device-tablet', 'tone' => 'teal'],
        ];
    }

    public function getTabs(): array
    {
        // Filament passes the query by parameter name: it must be called $query.
        $needs = fn (Builder $query) => $query->where('status', AgreementStatus::ReadyToSign);
        $signed = fn (Builder $query) => $query->where('status', AgreementStatus::Signed);
        $unopened = fn (Builder $query) => $query->where('status', AgreementStatus::ReadyToSign)->whereNotNull('sent_at')->whereNull('opened_at');
        $count = fn (?callable $scope = null) => ($scope ? $scope(AgreementResource::getEloquentQuery()) : AgreementResource::getEloquentQuery())->count();

        return [
            'needs' => Tab::make('Needs signature')->badge($count($needs))->modifyQueryUsing($needs),
            'signed' => Tab::make('Signed')->badge($count($signed))->modifyQueryUsing($signed),
            'unopened' => Tab::make('Sent, not opened')->badge($count($unopened))->modifyQueryUsing($unopened),
            'all' => Tab::make('All')->badge($count()),
        ];
    }
}
