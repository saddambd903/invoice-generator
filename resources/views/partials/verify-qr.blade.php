{{-- QR code + link to the public verify page. Printed on the document. Needs $url and $what ("invoice" / "receipt"). --}}
<div class="verify-qr">
    <div class="qr" data-qr="{{ $url }}" aria-hidden="true"></div>
    <div class="verify-qr-text">
        <div class="lbl">Scan to verify</div>
        <div>Scan this code, or open the link, to check this {{ $what }} is genuine and see its current figures.</div>
        <div class="verify-url">{{ $url }}</div>
    </div>
</div>
@once
    @push('scripts')
        <script src="{{ asset('js/vendor/qrcode.js') }}?v={{ filemtime(public_path('js/vendor/qrcode.js')) }}" defer></script>
        <script src="{{ asset('js/qr.js') }}?v={{ filemtime(public_path('js/qr.js')) }}" defer></script>
    @endpush
@endonce
