<?php

namespace App\Filament\Resources\Vehicles\Pages;

use App\Enums\VehicleStatus;
use App\Filament\Resources\Vehicles\VehicleResource;
use App\Models\Vehicle;
use App\Models\VehicleClass;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Filament\Support\Enums\Size;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Builder;

class ListVehicles extends ListRecords
{
    protected static string $resource = VehicleResource::class;

    protected static ?string $title = 'Fleet';

    public function getSubheading(): string
    {
        $count = Vehicle::count();

        return "All {$count} ".str('vehicle')->plural($count).'. Tap a car to see its bookings, service and photos.';
    }

    /** @return array<string, string> */
    public function getBreadcrumbs(): array
    {
        return [VehicleResource::getUrl() => 'Fleet'];
    }

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()->label('Add vehicle')->icon(Heroicon::OutlinedPlus)->size(Size::Large)
                ->extraAttributes(['class' => 'crr-btn crr-btn--primary']),
        ];
    }

    public function content(Schema $schema): Schema
    {
        // Figma: status strip, then chips + search, then the card grid.
        return $schema->components([
            View::make('filament.fleet.status-strip')->viewData(['counts' => $this->statusCounts()]),
            $this->getTabsContentComponent(),
            EmbeddedTable::make(),
        ]);
    }

    public function getTabs(): array
    {
        $counts = $this->statusCounts();

        $tabs = [
            'all' => Tab::make('All')->badge(array_sum($counts)),
            'ready' => Tab::make('Ready')->badge($counts['available'])
                ->modifyQueryUsing(fn (Builder $query) => $query->where('status', VehicleStatus::Available)),
            'rented' => Tab::make('Rented')->badge($counts['rented'])
                ->modifyQueryUsing(fn (Builder $query) => $query->where('status', VehicleStatus::Rented)),
            'shop' => Tab::make('Shop')->badge($counts['maintenance'])
                ->modifyQueryUsing(fn (Builder $query) => $query->where('status', VehicleStatus::Maintenance)),
        ];

        foreach (VehicleClass::where('is_active', true)->withCount('vehicles')->orderBy('sort')->get() as $class) {
            $tabs['class-'.$class->id] = Tab::make($class->name)->badge($class->vehicles_count)
                ->modifyQueryUsing(fn (Builder $query) => $query->where('vehicle_class_id', $class->id));
        }

        return $tabs;
    }

    /** @return array<string, int> */
    private function statusCounts(): array
    {
        $counts = Vehicle::toBase()->selectRaw('status, count(*) as n')->groupBy('status')->pluck('n', 'status');

        return collect(VehicleStatus::cases())->mapWithKeys(fn (VehicleStatus $s) => [$s->value => (int) ($counts[$s->value] ?? 0)])->all();
    }
}
