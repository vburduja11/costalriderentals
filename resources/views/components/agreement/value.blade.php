@props(['v' => null, 'pdf' => false, 'empty' => '—'])
@php
    // A plain value, or a "policy field" from AgreementSnapshot: ['value', 'policy', 'status'].
    $isField = is_array($v) && array_key_exists('policy', $v);
    $status = $isField ? \App\Domain\Settings\SettingStatus::from($v['status']) : null;
    $text = $isField ? $v['value'] : $v;
@endphp
@if ($isField && ! $status->isApproved())
    @if ($pdf)<span class="tag">{{ $status->label() }}</span>@else<x-policy-label :status="$status" />@endif
@else{{ ($text === null || $text === '') ? $empty : $text }}@endif
