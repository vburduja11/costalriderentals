@php $i = $getRecord(); $return = $i->isReturn(); @endphp
<span @class(['crr-insp-type', 'crr-insp-type--return' => $return])>
    <span class="crr-insp-type__icon"><x-filament::icon :icon="$return ? 'heroicon-o-arrow-right-start-on-rectangle' : 'heroicon-o-arrow-right-end-on-rectangle'" /></span>
    <span class="crr-person__name crr-person__name--plain">{{ $i->type->label() }}</span>
</span>
