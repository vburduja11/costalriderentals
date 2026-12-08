{{-- Figma "Status strip" (171:7289) --}}
<div class="crr-status-strip">
    <div class="crr-status-tile crr-status-tile--success"><span>{{ $counts['available'] }}</span> Ready to rent</div>
    <div class="crr-status-tile crr-status-tile--info"><span>{{ $counts['rented'] }}</span> Out with renters</div>
    <div class="crr-status-tile crr-status-tile--warning"><span>{{ $counts['maintenance'] }}</span> In the shop</div>
    <div class="crr-status-tile crr-status-tile--danger"><span>{{ $counts['out_of_service'] }}</span> Out of service</div>
</div>
