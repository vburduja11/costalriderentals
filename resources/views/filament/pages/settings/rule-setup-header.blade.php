{{-- Figma "Progress" row + "Bar" --}}
<header class="crr-setup-progress">
    <div class="crr-setup-progress__row">
        <p class="crr-setup-progress__crumbs"><a href="{{ $listUrl }}" wire:navigate>Settings</a> › Set up your rules</p>
        <p class="crr-setup-progress__count">Rule {{ $number }} of {{ $total }}</p>
    </div>
    <div class="crr-setup-progress__bar" role="progressbar" aria-label="Rule {{ $number }} of {{ $total }}" aria-valuemin="1" aria-valuemax="{{ $total }}" aria-valuenow="{{ $number }}">
        <span style="width: {{ round($number / $total * 100, 2) }}%"></span>
    </div>
</header>
