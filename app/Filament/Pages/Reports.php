<?php

namespace App\Filament\Pages;

use App\Domain\Reports\ReportData;
use App\Enums\StaffPermission;
use App\Support\Money;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Livewire\Attributes\Url;
use Symfony\Component\HttpFoundation\StreamedResponse;
use UnitEnum;

/** Figma "14 — Reports" (174:9384 overview, 180:9915 every car). */
class Reports extends Page
{
    protected string $view = 'filament.pages.reports';

    protected static ?string $slug = 'reports';

    protected static ?string $title = 'Reports';

    protected static string|UnitEnum|null $navigationGroup = 'Finance & system';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedChartBar;

    protected static ?int $navigationSort = 2;

    #[Url]
    public string $mode = 'month';

    #[Url]
    public string $tab = 'overview';

    public static function canAccess(): bool
    {
        return (bool) auth()->user()?->can(StaffPermission::ViewReports->value);
    }

    public function getTitle(): string
    {
        return $this->tab === 'cars' ? 'How every car is doing' : 'Reports';
    }

    public function getSubheading(): string
    {
        return $this->tab === 'cars'
            ? 'Money each car brought in, how often it was rented, and what it cost to keep running.'
            : 'How the business is doing. Pick a time range, then download if you need it.';
    }

    /** @return array<string, string> */
    public function getBreadcrumbs(): array
    {
        return $this->tab === 'cars' ? [self::getUrl() => 'Reports', '' => 'Every car'] : ['' => 'Reports'];
    }

    public function mount(): void
    {
        $this->mode = in_array($this->mode, ['day', 'week', 'month'], true) ? $this->mode : 'month';
        $this->tab = in_array($this->tab, ['overview', 'cars'], true) ? $this->tab : 'overview';
    }

    public function data(): ReportData
    {
        return new ReportData(in_array($this->mode, ['day', 'week', 'month'], true) ? $this->mode : 'month');
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('download')->label('Download')->icon('heroicon-o-arrow-down-tray')->color('gray')
                ->action(fn () => $this->download()),
        ];
    }

    public function download(): StreamedResponse
    {
        $report = $this->data();
        $name = 'report-'.$report->mode.'-'.$report->from->format('Y-m-d').'.csv';

        return response()->streamDownload(function () use ($report) {
            $out = fopen('php://output', 'w');
            if ($out === false) {
                return;
            }
            fputcsv($out, ['Period', $report->label()]);
            fputcsv($out, ['Money in', Money::format($report->moneyIn())]);
            fputcsv($out, ['Rentals', $report->rentals()]);
            fputcsv($out, ['Cars rented out (% of days)', $report->utilization()]);
            fputcsv($out, ['Average rental (days)', $report->averageDays() ?? '']);
            foreach ($report->bySource() as $source => $n) {
                fputcsv($out, ['Bookings · '.str_replace('_', '-', $source), $n]);
            }
            fputcsv($out, []);
            fputcsv($out, ['Car', 'Unit', 'Type', 'Days rented', 'Of days', 'Money in', 'Service costs', 'Left after costs', 'Per rented day']);
            foreach ($report->cars() as $row) {
                fputcsv($out, [$row['vehicle']->title(), $row['vehicle']->unit_number, $row['vehicle']->vehicleClass->name, $row['days'], $report->days(),
                    Money::format($row['cents']), Money::format($row['costs']), Money::format($row['net']), $row['perDay'] === null ? '' : Money::format($row['perDay'])]);
            }
            fclose($out);
        }, $name, ['Content-Type' => 'text/csv']);
    }
}
