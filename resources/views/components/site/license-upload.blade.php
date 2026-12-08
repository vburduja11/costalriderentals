@props(['who', 'uploaded' => [], 'needsBack' => true])
{{--
    Front/back license photo boxes for one driver (Figma 83:3108). Files upload straight into the
    encrypted private store; the preview is drawn in the browser only and never sent back to it.
--}}
<div class="grid gap-3 sm:grid-cols-2">
    @foreach (\App\Enums\LicenseSide::cases() as $side)
        @php
            $model = "photos.{$who}.{$side->value}";
            $done = $uploaded[$side->value] ?? null;
            $optional = $side === \App\Enums\LicenseSide::Back && ! $needsBack;
        @endphp
        <div x-data="{ preview: null, busy: false, progress: 0 }" wire:key="upload-{{ $who }}-{{ $side->value }}"
             x-on:livewire-upload-start="busy = true; progress = 0" x-on:livewire-upload-progress="progress = $event.detail.progress"
             x-on:livewire-upload-finish="busy = false" x-on:livewire-upload-error="busy = false; preview = null">
            <label for="upload-{{ $who }}-{{ $side->value }}" @class([
                    'group relative flex h-40 cursor-pointer flex-col items-center justify-center gap-2 overflow-hidden rounded-2xl border text-center transition focus-within:ring-2 focus-within:ring-teal-600/40',
                    'border-teal-600 bg-aqua-100/40' => $done,
                    'border-danger-700 border-dashed bg-[#fff6f5]' => ! $done && $errors->has($model),
                    'border-dashed border-ink-300 bg-ink-50 hover:border-teal-600 hover:bg-aqua-100/30' => ! $done && ! $errors->has($model),
                ]) data-test="upload-{{ $who }}-{{ $side->value }}">
                <input id="upload-{{ $who }}-{{ $side->value }}" type="file" wire:model="{{ $model }}" accept="image/jpeg,image/png,image/webp" class="sr-only"
                       x-on:change="const f = $event.target.files[0]; preview = f ? URL.createObjectURL(f) : null">

                <img x-show="preview" x-cloak :src="preview" alt="" class="absolute inset-0 size-full object-cover">
                <span x-show="preview" x-cloak class="absolute inset-0 bg-navy-900/45"></span>

                {{-- Uploading --}}
                <span x-show="busy" x-cloak class="relative flex w-3/4 flex-col items-center gap-2 text-white">
                    <span class="t-label">Uploading securely…</span>
                    <span class="h-1.5 w-full overflow-hidden rounded-full bg-white/30"><span class="block h-full rounded-full bg-aqua-400 transition-all" :style="`width: ${progress}%`"></span></span>
                </span>

                <span x-show="!busy" class="relative flex flex-col items-center gap-1.5" :class="preview ? 'text-white' : ''">
                    @if ($done)
                        <span class="grid size-10 place-items-center rounded-full bg-teal-600 text-white"><x-site.icon name="check" stroke="2.5" /></span>
                        <span class="t-label" :class="preview ? 'text-white' : 'text-navy-900'">{{ $side->label() }} uploaded</span>
                        <span class="t-caption" :class="preview ? 'text-white/85' : 'text-ink-500'">{{ $done }} · Tap to replace</span>
                    @else
                        <span class="grid size-10 place-items-center rounded-full bg-white text-teal-600 shadow-card"><x-site.icon name="camera" /></span>
                        <span class="t-label text-navy-900">{{ $side->label() }}@if ($optional)<span class="font-normal text-ink-500"> (optional)</span>@endif</span>
                        <span class="t-caption text-ink-500">Take a photo or choose a file · JPG or PNG</span>
                    @endif
                </span>
            </label>
            @error($model)<p class="field-error" data-test="upload-error">{{ $message }}</p>@enderror
        </div>
    @endforeach
</div>
