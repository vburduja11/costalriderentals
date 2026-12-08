{{-- The email as sent, in a sandboxed frame: no scripts, links open in a new tab. --}}
@if ($email->html)
    <iframe title="{{ $email->subject }}" sandbox="allow-popups allow-popups-to-escape-sandbox" srcdoc="{{ str_replace('<head>', '<head><base target="_blank">', $email->html) }}"
            style="width: 100%; height: 70vh; border: 1px solid var(--color-line, #dce4ea); border-radius: 12px; background: #fff"></iframe>
@else
    <p class="crr-ws-muted">This email was sent before the system kept a copy of each email. Status: {{ $email->status === 'sent' ? 'Sent' : 'Failed' }}{{ $email->error ? ' · '.$email->error : '' }}.</p>
@endif
