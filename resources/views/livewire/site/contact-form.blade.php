<div>
    @if ($sent)
        <div class="flex flex-col items-center gap-4 py-10 text-center" data-test="contact-sent" role="status">
            <span class="grid size-16 place-items-center rounded-full bg-teal-600 text-white"><x-site.icon name="check" class="size-8" stroke="2.5" /></span>
            <h3 class="t-h3">Thanks — your message is on its way</h3>
            <p class="max-w-[420px] t-body text-ink-500">Our team will reply by email. For anything urgent about a booking today, call or text {{ config('site.phone') }}.</p>
            <button type="button" wire:click="$set('sent', false)" class="btn-link">Send another message</button>
        </div>
    @else
        <form wire:submit="send" class="grid gap-5 sm:grid-cols-2" novalidate>
            @foreach ([['name', 'Your name', 'text', 'name', true], ['email', 'Email', 'email', 'email', true], ['phone', 'Phone (optional)', 'tel', 'tel', false]] as [$model, $label, $type, $auto, $required])
                <div @class(['sm:col-span-2' => $model === 'name'])>
                    <label for="contact-{{ $model }}" class="field-label">{{ $label }}</label>
                    <input id="contact-{{ $model }}" wire:model="{{ $model }}" type="{{ $type }}" autocomplete="{{ $auto }}" @if($required) required @endif
                           @class(['field', 'border-danger-700!' => $errors->has($model)]) data-test="contact-{{ $model }}">
                    @error($model)<p class="field-error">{{ $message }}</p>@enderror
                </div>
            @endforeach
            <div>
                <label for="contact-topic" class="field-label">What is it about?</label>
                <select id="contact-topic" wire:model.live="topic" class="field" data-test="contact-topic">
                    @foreach ($topics as $value => $label)<option value="{{ $value }}">{{ $label }}</option>@endforeach
                </select>
            </div>
            @if ($topic === 'existing')
                <div class="sm:col-span-2">
                    <label for="contact-reservation" class="field-label">Reservation number (optional)</label>
                    <input id="contact-reservation" wire:model="reservation" type="text" placeholder="CR-10001" class="field">
                    @error('reservation')<p class="field-error">{{ $message }}</p>@enderror
                </div>
            @endif
            <div class="sm:col-span-2">
                <label for="contact-message" class="field-label">Message</label>
                <textarea id="contact-message" wire:model="message" rows="5" required placeholder="How can we help?"
                          @class(['field h-auto py-3', 'border-danger-700!' => $errors->has('message')]) data-test="contact-message"></textarea>
                @error('message')<p class="field-error">{{ $message }}</p>@enderror
            </div>
            <div class="hidden" aria-hidden="true"><label>Website <input type="text" wire:model="website" tabindex="-1" autocomplete="off"></label></div>
            <div class="flex flex-col gap-3 sm:col-span-2 sm:flex-row sm:items-center sm:justify-between">
                <p class="t-caption text-ink-500">Please don’t send card numbers or license photos here.</p>
                <button type="submit" class="btn-primary" wire:loading.attr="disabled" data-test="contact-send">
                    <span wire:loading.remove wire:target="send">Send message</span><span wire:loading wire:target="send">Sending…</span>
                    <x-site.icon name="arrow-right" />
                </button>
            </div>
        </form>
    @endif
</div>
