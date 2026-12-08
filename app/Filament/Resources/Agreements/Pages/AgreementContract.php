<?php

namespace App\Filament\Resources\Agreements\Pages;

use App\Domain\Customers\RenterInsurance;
use App\Domain\Settings\SettingStatus;
use App\Enums\DriverApprovalStatus;
use App\Enums\SignatureRole;
use App\Filament\Resources\Agreements\AgreementResource;
use App\Models\Driver;

/**
 * Figma "Agreements — Contract" (210:10999): the simple view staff use. Five parts, each
 * Done or Waiting; "Show every field" opens the full paper-form page.
 */
class AgreementContract extends AgreementPage
{
    protected string $view = 'filament.agreements.contract';

    public function getTitle(): string
    {
        return ($this->record->reservation->customer->first_name ?? 'Renter').'’s rental agreement';
    }

    public function getSubheading(): string
    {
        return 'Five parts. Green means done. Open a part only if something needs fixing.';
    }

    /** @return array<string, string> */
    public function getBreadcrumbs(): array
    {
        return [AgreementResource::getUrl() => 'Agreements', AgreementResource::getUrl('view', ['record' => $this->record]) => '#'.$this->record->reservation->number];
    }

    protected function getHeaderActions(): array
    {
        return [ViewAgreement::downloadAction('PDF')->record($this->record)];
    }

    /** @return list<array{key: string, title: string, line: string, done: bool, icon: string, label: ?SettingStatus}> */
    public function parts(): array
    {
        $a = $this->record;
        $r = $a->reservation;
        $d = $this->data();
        $renterDriver = $r->drivers->first(fn (Driver $x) => $x->getRelationValue('pivot')?->getAttribute('role') === 'primary');
        $licenseOk = $renterDriver?->approval_status === DriverApprovalStatus::Approved;
        $extra = count($d['drivers']);
        $card = $d['card'];
        $clerk = $a->signature(SignatureRole::Staff);
        $renter = $a->signature(SignatureRole::Renter);
        $car = $r->vehicle ? "{$r->vehicle->make} {$r->vehicle->model} {$r->vehicle->unit_number}" : "{$r->vehicleClass->name} · car not assigned yet";
        $templateStatus = $a->template->isApproved() ? null : SettingStatus::NeedsClientApproval;

        return [
            ['key' => 'renter', 'title' => '1. Renter', 'icon' => 'heroicon-o-users', 'done' => $licenseOk, 'label' => null,
                'line' => trim(($r->customer?->fullName() ?? '').' · '.($licenseOk ? 'license verified' : 'license waiting for approval').' · '.(RenterInsurance::complete($r->customer) ? 'insurance on file' : 'insurance missing').' · '.($extra === 0 ? 'no extra drivers' : $extra.' extra '.str('driver')->plural($extra)))],
            ['key' => 'trip', 'title' => '2. Car and trip', 'icon' => 'heroicon-o-truck', 'done' => $r->vehicle_id !== null, 'label' => null,
                'line' => $car.' · '.$r->pickup_at->format('M j g:i A').' → '.$r->return_at->format('M j g:i A').' · miles and fuel at pickup'],
            ['key' => 'money', 'title' => '3. Money', 'icon' => 'heroicon-o-currency-dollar', 'done' => $r->balance_cents <= 0 && $r->paid_cents > 0, 'label' => null,
                'line' => $d['charges']['paid'].' paid'.($card ? ' with '.$card['brand'].' '.$card['last4'] : '').' · balance due '.$d['charges']['balance']],
            ['key' => 'rules', 'title' => '4. Rules (10 terms)', 'icon' => 'heroicon-o-document-text', 'done' => true, 'label' => $templateStatus,
                'line' => 'Drivers, prohibited use, return, amounts due, insurance and more'],
            ['key' => 'signatures', 'title' => '5. Signatures', 'icon' => 'heroicon-o-pencil', 'done' => $renter !== null && $clerk !== null, 'label' => null,
                'line' => 'Renter: '.($renter ? 'signed '.$renter->signed_at->format('M j') : 'waiting').' · Clerk: '.($clerk->signer_name ?? (auth()->user()?->name.' (added when signed at the counter)'))],
        ];
    }
}
