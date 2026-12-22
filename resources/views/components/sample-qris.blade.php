{{-- A stand-in for stores without their own QRIS image. It holds plain text, so a payment app that scans it finds nothing to pay. --}}
<div class="position-relative align-self-start bg-white border rounded p-2">
    <img src="data:image/svg+xml;base64,{{ base64_encode(qr_svg('Contoh QRIS PO-Kita. Kode ini tidak bisa menerima uang.')) }}" alt="{{ __('Sample QRIS code that cannot be paid') }}" class="img-fluid opacity-50" width="240" height="240">
    <span class="position-absolute top-50 start-50 translate-middle badge text-bg-dark fw-bold fs-6" aria-hidden="true">{{ __('SAMPLE') }}</span>
</div>
