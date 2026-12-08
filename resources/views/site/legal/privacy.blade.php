@php
    $site = config('site');
    $sections = [
        ['who-we-are', 'Who we are', 'home'],
        ['what-we-collect', 'What we collect', 'file'],
        ['how-we-use-it', 'How we use it', 'key'],
        ['license-photos', 'License photos', 'id-card'],
        ['payments', 'Payments', 'card'],
        ['sharing', 'Who we share with', 'users'],
        ['cookies', 'Cookies', 'info'],
        ['keeping', 'How long we keep it', 'clock'],
        ['your-choices', 'Your choices', 'check-circle'],
        ['changes', 'Changes', 'refresh'],
    ];
    $contactLine = trim(($business['email'] ?: $site['contact_email']).' · '.($business['phone'] ?: $site['phone']), ' ·');
@endphp
<x-site.legal-page title="Privacy Policy" crumb="Privacy policy" eyebrow="Your details"
    intro="What we collect when you rent with us, why we need it, and how we keep it safe. We keep it short and plain."
    :sections="$sections" :meta="['Florida, USA', 'Needs client approval']"
    draft="Draft wording — needs client approval. Coastal Ride Rentals reviews this policy before it is final.">

    <x-site.legal-section id="who-we-are" title="Who we are" icon="home">
        <p><strong>{{ $site['name'] }}</strong> is operated by <strong>{{ $business['legal_name'] ?: 'the business named on your rental agreement' }}</strong>{{ $business['address'] ? ', '.$business['address'] : '' }}. We are a local car rental business in Florida and we are responsible for the details you give us.</p>
        <p>Contact us about your details at <strong>{{ $contactLine }}</strong>.</p>
    </x-site.legal-section>

    <x-site.legal-section id="what-we-collect" title="What we collect" icon="file">
        <ul class="grid gap-3 sm:grid-cols-2">
            @foreach ([
                ['user', 'Contact details', 'Name, email, phone, home address and date of birth of the renter.'],
                ['id-card', 'Driver details', 'License number, state, expiry and photos for every driver, so staff can check them by hand.'],
                ['shield', 'Insurance', 'Your insurance company, policy number and expiry date.'],
                ['card', 'Payment details', 'Card brand and last four digits. The full card number stays with Stripe.'],
                ['camera', 'Vehicle records', 'Inspection photos, mileage and fuel at pickup and return.'],
                ['file', 'Signatures', 'Your signature and initials on the agreement, with the time, device and IP address of signing.'],
            ] as [$icon, $label, $text])
                <li class="flex gap-3 rounded-2xl border border-ink-200 bg-ink-50 p-4">
                    <span class="grid size-10 shrink-0 place-items-center rounded-xl bg-aqua-100 text-teal-600"><x-site.icon :name="$icon" class="size-5" /></span>
                    <span><span class="block t-label text-navy-900">{{ $label }}</span><span class="t-small">{{ $text }}</span></span>
                </li>
            @endforeach
        </ul>
    </x-site.legal-section>

    <x-site.legal-section id="how-we-use-it" title="How we use it" icon="key">
        <p>Only to run your rental:</p>
        <ul class="flex list-disc flex-col gap-1.5 pl-5 t-small">
            <li>to hold your car, take payment and send your confirmation and receipts;</li>
            <li>to check that every driver is licensed and insured before pickup;</li>
            <li>to prepare and sign the rental agreement and record the car’s condition;</li>
            <li>to handle tolls, tickets, damage or insurance claims linked to your rental;</li>
            <li>to answer your messages and calls.</li>
        </ul>
        <p>We do not sell your personal information.</p>
    </x-site.legal-section>

    <x-site.legal-section id="license-photos" title="Driver’s license photos" icon="id-card">
        <p>License photos are kept in <strong>private, encrypted storage</strong> — never in a public folder. Only our staff can open them, and every view is logged.</p>
        <p class="flex flex-wrap items-center gap-2">
            @if ($retentionDays !== null)
                <span>They are deleted <strong>{{ $retentionDays }} days</strong> after your trip closes.</span>
            @else
                <span>They are deleted after a set period once your trip closes.</span>
            @endif
            <x-site.policy-label :status="$retentionStatus" />
        </p>
    </x-site.legal-section>

    <x-site.legal-section id="payments" title="Payments" icon="card">
        <p>Card payments and deposit holds are processed by <strong>Stripe</strong>. We never see or store your full card number; we keep only the card brand, the last four digits and the payment record.</p>
    </x-site.legal-section>

    <x-site.legal-section id="sharing" title="Who we share with" icon="users">
        <ul class="flex list-disc flex-col gap-1.5 pl-5 t-small">
            <li><strong>Stripe</strong>, to process payments and refunds.</li>
            <li>Our own business email, to send your confirmation, agreement and receipts.</li>
            <li>Insurers, toll agencies or law enforcement, only when needed for your rental or when the law requires it.</li>
        </ul>
    </x-site.legal-section>

    <x-site.legal-section id="cookies" title="Cookies" icon="info">
        <p>We use only the cookies the site needs to work: one that keeps your booking in progress and one that protects forms from misuse. Stripe’s payment form may set its own cookies to help prevent fraud.</p>
    </x-site.legal-section>

    <x-site.legal-section id="keeping" title="How long we keep it" icon="clock">
        <p>Signed agreements, receipts and payment records are kept for as long as Florida and federal law require. License photos follow the rule above. License photos from a checkout that was never finished are removed by our nightly clean-up.</p>
    </x-site.legal-section>

    <x-site.legal-section id="your-choices" title="Your choices" icon="check-circle">
        <p>You can ask for a copy of your details, ask us to correct them, or ask us to delete what we no longer need to keep. Call, text or email us; we confirm it’s you before we change anything.</p>
    </x-site.legal-section>

    <x-site.legal-section id="changes" title="Changes to this policy" icon="refresh">
        <p>If we change this policy we update this page. The version in force when you book applies to your rental.</p>
    </x-site.legal-section>
</x-site.legal-page>
