<span @class(['grid size-9 shrink-0 place-items-center rounded-lg', 'bg-danger-100 text-danger-700' => $a['tone'] === 'red', 'bg-aqua-100 text-teal-600' => $a['tone'] !== 'red'])><x-site.icon :name="$a['icon']" class="size-5" /></span>
<span class="flex-1"><span @class(['block t-label', 'text-danger-700' => $a['tone'] === 'red'])>{{ $a['title'] }}</span><span class="block t-caption text-ink-500">{{ $a['sub'] }}</span></span>
<x-site.icon name="chevron-right" class="size-4 text-ink-500" />
