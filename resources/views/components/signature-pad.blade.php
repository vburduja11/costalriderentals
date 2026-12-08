@props(['model' => 'signature', 'hint' => 'Sign here', 'sub' => null])
{{-- In-house signature pad (no paid library): draws with pointer events, sends a PNG data URL to Livewire. --}}
<div class="crr-sign__pad" wire:ignore x-data="{
        ctx: null, drawing: false, has: false,
        init() {
            const c = this.$refs.canvas, ratio = Math.max(window.devicePixelRatio || 1, 1);
            c.width = c.offsetWidth * ratio; c.height = c.offsetHeight * ratio;
            this.ctx = c.getContext('2d'); this.ctx.scale(ratio, ratio);
            this.ctx.lineWidth = 2.6; this.ctx.lineCap = 'round'; this.ctx.lineJoin = 'round'; this.ctx.strokeStyle = '#0b1b33';
        },
        point(e) { const b = this.$refs.canvas.getBoundingClientRect(); return [e.clientX - b.left, e.clientY - b.top]; },
        down(e) { this.drawing = true; this.$refs.canvas.setPointerCapture(e.pointerId); const [x, y] = this.point(e); this.ctx.beginPath(); this.ctx.moveTo(x, y); },
        move(e) { if (! this.drawing) return; const [x, y] = this.point(e); this.ctx.lineTo(x, y); this.ctx.stroke(); this.has = true; },
        up() { if (! this.drawing) return; this.drawing = false; if (this.has) $wire.set('{{ $model }}', this.$refs.canvas.toDataURL('image/png'), false); },
        clear() { this.ctx.clearRect(0, 0, this.$refs.canvas.width, this.$refs.canvas.height); this.has = false; $wire.set('{{ $model }}', '', false); },
    }" {{ $attributes }}>
    <canvas x-ref="canvas" class="crr-sign__canvas" aria-label="Signature pad: sign with your finger or mouse" role="img" data-test="signature-pad"
        x-on:pointerdown.prevent="down($event)" x-on:pointermove.prevent="move($event)" x-on:pointerup="up()" x-on:pointerleave="up()"></canvas>
    <div class="crr-sign__pad-hint" x-show="! has">
        <span>{{ $hint }}</span>
        @if ($sub)<small>{{ $sub }}</small>@endif
    </div>
    <button type="button" class="crr-sign__clear" x-show="has" x-on:click="clear()">Clear</button>
</div>
