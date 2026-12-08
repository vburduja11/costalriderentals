<div>
    @include('agreements.signing', [
        'agreement' => $this->record,
        'online' => false,
        'closeUrl' => $this->closeUrl(),
        'pdfUrl' => $step === 4 ? $this->pdfUrl() : null,
    ])
    @if ($step === 4)
        <p class="crr-sign__back-link"><a href="{{ $this->closeUrl() }}">Back to the agreement</a></p>
    @endif
</div>
