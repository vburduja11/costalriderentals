<?php

namespace App\Filament\Resources\Payments\Pages;

use App\Domain\Deposits\DepositRules;
use App\Domain\Payments\PaymentRow;
use App\Enums\RefundStatus;
use App\Filament\Resources\Payments\PaymentResource;
use App\Models\Payment;
use App\Models\Refund;
use App\Support\Money;
use Filament\Actions\Action;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Filament\Support\Enums\Size;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Builder;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Figma "Payments & deposits" (173:8561). All card details stay with Stripe: only brand and last 4 are kept. */
class ListPayments extends ListRecords
{
    protected static string $resource = PaymentResource::class;

    protected static ?string $title = 'Payments & deposits';

    public function getSubheading(): string
    {
        return 'Money taken, deposits on hold and refunds to send. All card details stay with Stripe.';
    }

    /** @return array<string, string> */
    public function getBreadcrumbs(): array
    {
        return [PaymentResource::getUrl() => 'Payments & Deposits'];
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('export')
                ->label('Export')->icon(Heroicon::OutlinedArrowDownTray)->size(Size::Large)
                ->extraAttributes(['class' => 'crr-btn crr-btn--secondary'])
                ->action(fn () => $this->export()),
        ];
    }

    /** CSV for the bookkeeper: one line per payment, refund amounts included. */
    public function export(): StreamedResponse
    {
        return response()->streamDownload(function () {
            $out = fopen('php://output', 'w');
            assert($out !== false);
            fputcsv($out, ['Date', 'Receipt', 'Reservation', 'Renter', 'What', 'Card', 'Amount', 'Taken', 'Refunded', 'Status'], escape: '');
            PaymentResource::getEloquentQuery()->orderBy('payments.id')->chunk(200, function ($payments) use ($out) {
                foreach ($payments as $p) {
                    /** @var Payment $p */
                    $row = new PaymentRow($p);
                    fputcsv($out, [
                        ($p->paid_at ?? $p->created_at)?->format('Y-m-d H:i'), $p->receipt_number, $p->reservation->number,
                        $p->reservation->customer?->fullName(), $row->what()['title'], $p->cardLabel(),
                        Money::toInput($p->amount_cents), Money::toInput($p->captured_cents), Money::toInput($p->refunded_cents), $row->status()['label'],
                    ], escape: '');
                }
            });
            fclose($out);
        }, 'payments-'.now()->format('Y-m-d').'.csv', ['Content-Type' => 'text/csv']);
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            View::make('filament.agreements.stats')->viewData(['tiles' => $this->tiles()]),
            View::make('filament.payments.rules-note')->viewData(['missing' => $this->missingRules()]),
            $this->getTabsContentComponent(),
            EmbeddedTable::make(),
        ]);
    }

    /** @return list<array{value: int|string, title: string, sub: string, icon: string, tone: string}> */
    private function tiles(): array
    {
        $today = Payment::query()->whereBetween('paid_at', [now()->startOfDay(), now()->endOfDay()])->where('captured_cents', '>', 0);
        $failed = PaymentRow::listed(Payment::query())->whereNotNull('failure_code')->where('status', 'requires_payment_method')->where('purpose', '!=', 'deposit_hold');

        return [
            ['value' => Money::format((int) (clone $today)->sum('captured_cents'), short: true), 'title' => 'Taken today',
                'sub' => trans_choice(':count payment|:count payments', (clone $today)->count()), 'icon' => 'heroicon-o-currency-dollar', 'tone' => 'green'],
            ['value' => PaymentRow::onHold(Payment::query())->count(), 'title' => 'Deposits on hold', 'sub' => 'Released after return', 'icon' => 'heroicon-o-lock-closed', 'tone' => 'teal'],
            ['value' => Refund::query()->where('status', RefundStatus::Pending)->distinct()->count('payment_id'), 'title' => 'Refunds to send', 'sub' => 'From cancellations and goodwill', 'icon' => 'heroicon-o-arrow-uturn-left', 'tone' => 'gold'],
            ['value' => $failed->count(), 'title' => 'Failed payments', 'sub' => 'Card was declined', 'icon' => 'heroicon-o-exclamation-triangle', 'tone' => 'coral'],
        ];
    }

    /** @return list<string> */
    private function missingRules(): array
    {
        $names = [8 => 'deposit amount', 9 => 'when the hold is placed', 10 => 'what happens on long rentals', 11 => 'when it is released'];

        return array_map(fn (int $n) => $names[$n], app(DepositRules::class)->unapproved());
    }

    public function getTabs(): array
    {
        // Filament passes the query by parameter name: it must be called $query.
        $needs = fn (Builder $query) => PaymentRow::needsAction($query);
        $hold = fn (Builder $query) => PaymentRow::onHold($query);
        $paid = fn (Builder $query) => PaymentRow::paid($query);
        $refunds = fn (Builder $query) => PaymentRow::withRefunds($query);
        $count = fn (?callable $scope = null) => ($scope ? $scope(PaymentResource::getEloquentQuery()) : PaymentResource::getEloquentQuery())->count();

        return [
            'needs' => Tab::make('Needs action')->badge($count($needs))->modifyQueryUsing($needs),
            'hold' => Tab::make('Deposits on hold')->badge($count($hold))->modifyQueryUsing($hold),
            'paid' => Tab::make('Paid')->badge($count($paid))->modifyQueryUsing($paid),
            'refunds' => Tab::make('Refunds')->badge($count($refunds))->modifyQueryUsing($refunds),
            'all' => Tab::make('All')->badge($count()),
        ];
    }
}
