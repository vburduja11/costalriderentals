@php
    $sections = [['at-a-glance', 'At a glance', 'sparkles']];
    foreach ($terms as $term) {
        $sections[] = ['term-'.$term['number'], $term['title'], 'file', $term['number']];
    }
    $sections[] = ['florida', 'Florida insurance note', 'shield'];
    $meta = array_filter([
        $version ? 'Agreement version '.$version : null,
        $effective ? 'Effective '.$effective->format('F j, Y') : null,
        $business['legal_name'] ? 'Rentor: '.$business['legal_name'] : null,
    ]);
@endphp
<x-site.legal-page title="Rental Terms" crumb="Rental terms" eyebrow="Before you drive"
    intro="The rules for every Coastal Ride rental, in plain words first and then the full terms of the agreement you sign at pickup."
    :sections="$sections" :meta="$meta"
    :draft="$approved ? null : 'These terms are being finalised by Coastal Ride Rentals. Items marked “Confirm” may still change. The agreement you sign at pickup is the binding document.'">

    <x-site.legal-section id="at-a-glance" title="At a glance" icon="sparkles">
        <p>The key rules that apply to every booking. The exact amounts for your trip are shown before you pay and printed on your agreement.</p>
        <ul class="mt-2 grid gap-3 sm:grid-cols-2">
            @foreach ($rules as $rule)
                <li class="flex gap-3 rounded-2xl border border-ink-200 bg-ink-50 p-4" data-reveal style="--reveal-delay: {{ $loop->index * 60 }}ms">
                    <span class="grid size-10 shrink-0 place-items-center rounded-xl bg-aqua-100 text-teal-600"><x-site.icon :name="$rule['icon']" class="size-5" /></span>
                    <span class="min-w-0">
                        <span class="flex flex-wrap items-center gap-2 t-label text-navy-900">{{ $rule['title'] }} <x-site.policy-label :status="$rule['status']" /></span>
                        <span class="mt-0.5 block t-small text-ink-500">{{ $rule['text'] }}</span>
                    </span>
                </li>
            @endforeach
        </ul>
    </x-site.legal-section>

    @foreach ($terms as $term)
        @php $parts = \App\Domain\Agreements\AgreementPdf::termParts($term['body']); @endphp
        <x-site.legal-section :id="'term-'.$term['number']" :title="$term['title']" icon="file" :number="$term['number']">
            @if (! empty($term['summary']))
                <p class="flex gap-2.5 rounded-xl bg-aqua-100 px-4 py-3 t-small font-medium text-navy-900">
                    <x-site.icon name="info" class="mt-0.5 size-[18px] shrink-0 text-teal-600" /><span><span class="font-semibold">In short:</span> {{ $term['summary'] }}</span>
                </p>
            @endif
            @if ($parts['intro'] !== '')<p class="t-small">{{ $parts['intro'] }}</p>@endif
            @if ($parts['items'] !== [])
                <ol class="flex flex-col gap-2">
                    @foreach ($parts['items'] as [$marker, $text])
                        <li class="flex gap-3 t-small"><span class="grid size-6 shrink-0 place-items-center rounded-full bg-ink-50 t-caption font-semibold text-teal-600 ring-1 ring-ink-200">{{ $marker }}</span><span class="pt-0.5">{{ $text }}</span></li>
                    @endforeach
                </ol>
            @endif
            @if ($parts['outro'] !== '')<p class="t-small">{{ $parts['outro'] }}</p>@endif
            @if (! empty($term['pending']))<p><x-site.policy-label :status="\App\Domain\Settings\SettingStatus::PolicyPending" label="Wording to confirm" /></p>@endif
        </x-site.legal-section>
    @endforeach

    <x-site.legal-section id="florida" title="Florida insurance note" icon="shield">
        <p class="t-small">{{ $floridaNote }}</p>
        <p class="t-small">Coastal Ride Rentals rents in Florida only. Read the cancellation rules on our <a href="{{ route('legal.cancellation') }}" class="font-semibold text-teal-600 underline-offset-4 hover:underline">cancellation policy</a> page and how we handle your details in our <a href="{{ route('legal.privacy') }}" class="font-semibold text-teal-600 underline-offset-4 hover:underline">privacy policy</a>.</p>
    </x-site.legal-section>
</x-site.legal-page>
