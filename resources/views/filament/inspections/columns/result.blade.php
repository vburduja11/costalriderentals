@php $s = $getRecord()->result(); @endphp
<x-status-badge :tone="$s['tone']" :icon="$s['icon']">{{ $s['label'] }}</x-status-badge>
