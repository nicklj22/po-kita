{{-- A stand-in for stores without their own QRIS image. It holds plain text, so a payment app that scans it finds nothing to pay. --}}
<div class="relative w-full max-w-64 rounded-md border border-zinc-200 bg-white p-2 dark:border-zinc-700">
    <img src="data:image/svg+xml;base64,{{ base64_encode(qr_svg('Contoh QRIS PO-Kita. Kode ini tidak bisa menerima uang.')) }}" alt="{{ __('Sample QRIS code that cannot be paid') }}" class="w-full opacity-40">
    <span class="absolute top-1/2 left-1/2 -translate-x-1/2 -translate-y-1/2 rounded-md bg-zinc-800 px-3 py-1 text-sm font-bold text-white" aria-hidden="true">{{ __('SAMPLE') }}</span>
</div>
