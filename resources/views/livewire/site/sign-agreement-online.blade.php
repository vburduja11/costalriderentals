<div id="main" class="crr-sign-online">
    @include('agreements.signing', ['agreement' => $agreement, 'online' => true, 'closeUrl' => null, 'pdfUrl' => $pdfUrl])
</div>
