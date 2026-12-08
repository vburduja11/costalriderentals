<?php

namespace App\Filament\Resources\Customers\Pages;

use App\Domain\Drivers\DriverQueue;
use App\Enums\ReservationStatus;
use App\Filament\Resources\Customers\CustomerResource;
use App\Models\Customer;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Builder;

/** Figma "Customers — List" (172:7594). */
class ListCustomers extends ListRecords
{
    protected static string $resource = CustomerResource::class;

    protected static ?string $title = 'Customers';

    public function getSubheading(): string
    {
        return 'Everyone who has booked. Approve new drivers before their pickup.';
    }

    /** @return array<string, string> */
    public function getBreadcrumbs(): array
    {
        return [CustomerResource::getUrl() => 'Customers'];
    }

    public function content(Schema $schema): Schema
    {
        $queue = app(DriverQueue::class);

        return $schema->components([
            View::make('filament.customers.approval-banner')->viewData([
                'count' => $queue->drivers()->count(),
                'next' => $queue->nextWaitingPickup(),
            ]),
            $this->getTabsContentComponent(),
            EmbeddedTable::make(),
        ]);
    }

    public function getTabs(): array
    {
        // Filament passes the query by parameter name: it must be called $query.
        $needs = fn (Builder $query) => DriverQueue::scopeCustomers($query);
        $renting = fn (Builder $query) => $query->whereHas('reservations', fn (Builder $r) => $r->where('status', ReservationStatus::CheckedOut));
        $repeat = fn (Builder $query) => $query->has('reservations', '>=', 2);
        $blocked = fn (Builder $query) => $query->where('is_blocked', true);
        $count = fn (?callable $scope = null) => $scope === null ? Customer::count() : $scope(Customer::query())->count();

        return [
            'all' => Tab::make('All')->badge($count()),
            'approval' => Tab::make('Needs approval')->badge($count($needs))->modifyQueryUsing($needs),
            'renting' => Tab::make('Renting now')->badge($count($renting))->modifyQueryUsing($renting),
            'repeat' => Tab::make('Repeat renters')->badge($count($repeat))->modifyQueryUsing($repeat),
            'blocked' => Tab::make('Blocked')->badge($count($blocked))->modifyQueryUsing($blocked),
        ];
    }
}
