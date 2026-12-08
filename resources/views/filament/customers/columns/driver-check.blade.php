@php
    use App\Enums\DriverApprovalStatus as S;
    $drivers = $getRecord()->reservations->flatMap->drivers;
    $status = match (true) {
        $drivers->contains(fn ($d) => $d->approval_status === S::Rejected) => S::Rejected,
        $drivers->contains(fn ($d) => in_array($d->approval_status, [S::Pending, S::NeedsNewPhoto], true)) => S::Pending,
        $drivers->isNotEmpty() => S::Approved,
        default => null,
    };
@endphp
@if ($status)
    <x-status-badge :tone="$status->tone()" :icon="$status->icon()">{{ $status->label() }}</x-status-badge>
@else
    <span class="crr-person__sub">No upcoming trip</span>
@endif
