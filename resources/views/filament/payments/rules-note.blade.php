{{-- Figma 173:8561: violet note while deposit rules 8, 9 and 11 are not approved. --}}
@if ($missing !== [])
    <div class="crr-violet-note" data-test="deposit-rules-note">
        <x-filament::icon icon="heroicon-o-shield-check" class="crr-violet-note__icon" />
        <p>{{ \Illuminate\Support\Str::ucfirst(\Illuminate\Support\Arr::join($missing, ', ', ' and ')) }} {{ count($missing) === 1 ? 'is' : 'are' }} not set yet.</p>
        <x-policy-label :status="\App\Domain\Settings\SettingStatus::NeedsClientApproval" />
    </div>
@endif
