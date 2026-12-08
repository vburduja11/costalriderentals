<?php

namespace App\Filament\Resources\Agreements\Pages;

use App\Domain\Agreements\AgreementView;
use App\Domain\Settings\Policy;
use App\Domain\Settings\SettingStatus;
use App\Filament\Resources\Agreements\AgreementResource;
use App\Models\Agreement;
use Filament\Resources\Pages\Concerns\InteractsWithRecord;
use Filament\Resources\Pages\Page;

/**
 * Shared by the agreement's contract screens.
 *
 * @property Agreement $record
 */
abstract class AgreementPage extends Page
{
    use InteractsWithRecord;

    protected static string $resource = AgreementResource::class;

    public function mount(int|string $record): void
    {
        $agreement = $this->resolveRecord($record);
        assert($agreement instanceof Agreement);
        $this->record = $agreement;
        abort_unless(AgreementResource::canView($this->record), 403);
    }

    /** @return array<string, mixed> */
    public function data(): array
    {
        return once(fn () => app(AgreementView::class)->data($this->record));
    }

    /** @return array<string, mixed> */
    public function terms(): array
    {
        return once(fn () => app(AgreementView::class)->terms($this->record));
    }

    public function ruleStatus(int $rule): SettingStatus
    {
        return app(Policy::class)->ruleStatus($rule);
    }

    /** VIN as the Figma shows it on screen: first five and last four. */
    public static function maskVin(?string $vin): ?string
    {
        return $vin === null ? null : substr($vin, 0, 5).str_repeat('•', max(0, strlen($vin) - 9)).substr($vin, -4);
    }
}
